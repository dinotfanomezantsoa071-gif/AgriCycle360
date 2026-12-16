<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class HarvestService
{
    /**
     * Enregistre une récolte ou une production.
     * $quantity est une chaîne décimale positive (ex. "150.500") : pas de float.
     */
    public function record(
        Farm $farm,
        User $user,
        Campaign $campaign,
        string $product,
        string $quantity,
        string $unit,
        CarbonInterface|string $date,
    ): ProductionOutput {
        Gate::forUser($user)->authorize('record', [ProductionOutput::class, $farm]);

        $product = trim($product);
        $unit = trim($unit);
        if ($product === '' || $unit === '') {
            throw new BusinessRuleException('Le produit et l\'unité sont obligatoires.');
        }
        if (! is_numeric($quantity) || bccomp($quantity, '0', 3) <= 0) {
            throw new BusinessRuleException('La quantité doit être strictement supérieure à zéro.');
        }
        // RM10
        if ($campaign->farm_id != $farm->id) {
            throw new BusinessRuleException("La campagne n'appartient pas à cette exploitation.");
        }
        if ($campaign->status === CampaignStatus::Cancelled) {
            throw new BusinessRuleException("Impossible d'enregistrer une récolte sur une campagne annulée.");
        }

        $day = Carbon::parse($date)->startOfDay();
        if ($day->gt(today())) {
            throw new BusinessRuleException('La date de récolte ne peut pas être dans le futur.');
        }
        if ($day->lt($campaign->start_date->copy()->startOfDay())) {
            throw new BusinessRuleException(
                'Une récolte ne peut pas précéder le début de la campagne ('.$campaign->start_date->format('d/m/Y').').'
            );
        }

        return ProductionOutput::create([
            'farm_id' => $farm->id,
            'campaign_id' => $campaign->id,
            'recorded_by' => $user->id,
            'product_name' => $product,
            'quantity' => bcadd($quantity, '0', 3),
            'unit' => $unit,
            'produced_at' => $day->toDateString(),
        ]);
    }

    /**
     * Annulation d'une saisie : elle reste dans l'historique (jamais supprimée), avec son motif,
     * mais ne compte plus dans les totaux. Responsable uniquement, tracé dans audit_logs.
     */
    public function annul(ProductionOutput $output, User $user, string $reason): ProductionOutput
    {
        Gate::forUser($user)->authorize('annul', $output);

        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Un motif est obligatoire pour annuler une récolte.');
        }

        return DB::transaction(function () use ($output, $user, $reason) {
            $locked = ProductionOutput::whereKey($output->id)->lockForUpdate()->firstOrFail();

            if ($locked->annulled_at !== null) {
                throw new BusinessRuleException('Cette récolte est déjà annulée.');
            }

            $locked->update([
                'annulled_at' => now(),
                'annulled_by' => $user->id,
                'annul_reason' => $reason,
            ]);

            AuditLog::create([
                'farm_id' => $locked->farm_id,
                'actor_user_id' => $user->id,
                'action' => 'harvest.annulled',
                'entity_type' => 'production_output',
                'entity_id' => (string) $locked->id,
                'old_values' => [
                    'product_name' => $locked->product_name,
                    'quantity' => $locked->quantity,
                    'unit' => $locked->unit,
                    'produced_at' => $locked->produced_at->toDateString(),
                ],
                'new_values' => ['reason' => $reason],
                'ip_address' => request()?->ip(),
                'occurred_at' => now(),
            ]);

            return $locked;
        });
    }

    /**
     * Données de l'écran : liste paginée (annulées incluses, barrées) et totaux par produit ET par unité
     * (annulées exclues). Filtres : from, to, campaign_id, product.
     */
    public function listing(Farm $farm, User $user, array $filters = [], int $perPage = 12): array
    {
        Gate::forUser($user)->authorize('viewAny', [ProductionOutput::class, $farm]);

        $base = ProductionOutput::forFarm($farm)
            ->when(! empty($filters['campaign_id']), fn ($q) => $q->where('campaign_id', (int) $filters['campaign_id']))
            ->when(! empty($filters['product']), fn ($q) => $q->where('product_name', $filters['product']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('produced_at', '>=', Carbon::parse($filters['from'])->toDateString()))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('produced_at', '<=', Carbon::parse($filters['to'])->toDateString()));

        $valid = (clone $base)->whereNull('annulled_at');
        $validCount = (clone $valid)->count();
        $annulledCount = (clone $base)->whereNotNull('annulled_at')->count();

        // Totaux calculés par SQL (DECIMAL exact) : 150 kg et 3 caisses ne s'additionnent jamais
        $totals = (clone $valid)
            ->selectRaw('product_name, unit, COALESCE(SUM(quantity), 0) AS total, COUNT(*) AS entries')
            ->groupBy('product_name', 'unit')
            ->orderBy('product_name')
            ->orderBy('unit')
            ->get()
            ->map(fn ($row) => [
                'product' => $row->product_name,
                'unit' => $row->unit,
                'total' => bcadd((string) $row->total, '0', 3),
                'entries' => (int) $row->entries,
            ]);

        $latest = (clone $valid)->max('produced_at');

        $outputs = (clone $base)
            ->with(['campaign', 'recorder', 'annuller'])
            ->orderByDesc('produced_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'outputs' => $outputs,
            'validCount' => $validCount,
            'annulledCount' => $annulledCount,
            'totals' => $totals,
            'latest' => $latest ? Carbon::parse($latest) : null,
        ];
    }
}
