<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ActivityService
{
    /**
     * Enregistre une activité sur une campagne.
     * - RM10 : la campagne doit appartenir à l'exploitation ; une campagne annulée refuse la saisie
     * - la date ne peut être ni dans le futur, ni avant le début de la campagne
     * - RM09 : un coût supérieur à zéro est réservé au responsable
     */
    public function record(
        Farm $farm,
        User $user,
        Campaign $campaign,
        string $type,
        CarbonInterface|string $date,
        ?string $description = null,
        string $cost = '0',
    ): Activity {
        Gate::forUser($user)->authorize('record', [Activity::class, $farm]);

        $type = trim($type);
        if ($type === '') {
            throw new BusinessRuleException("Le type d'activité est obligatoire.");
        }
        if ($campaign->farm_id != $farm->id) {
            throw new BusinessRuleException("La campagne n'appartient pas à cette exploitation.");
        }
        if ($campaign->status === CampaignStatus::Cancelled) {
            throw new BusinessRuleException("Impossible d'enregistrer une activité sur une campagne annulée.");
        }
        if (! is_numeric($cost) || bccomp($cost, '0', 2) < 0) {
            throw new BusinessRuleException('Le coût doit être un nombre positif ou nul.');
        }
        if (bccomp($cost, '0', 2) > 0) {
            Gate::forUser($user)->authorize('setCost', [Activity::class, $farm]);
        }

        $when = Carbon::parse($date);
        if ($when->gt(now())) {
            throw new BusinessRuleException("La date d'une activité ne peut pas être dans le futur.");
        }
        if ($when->lt($campaign->start_date->copy()->startOfDay())) {
            throw new BusinessRuleException(
                'Une activité ne peut pas précéder le début de la campagne ('.$campaign->start_date->format('d/m/Y').').'
            );
        }

        return Activity::create([
            'farm_id' => $farm->id,
            'campaign_id' => $campaign->id,
            'performed_by' => $user->id,
            'activity_type' => $type,
            'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
            'activity_date' => $when,
            'cost' => bcadd($cost, '0', 2),
        ]);
    }

    /**
     * Annulation d'une saisie : elle reste dans l'historique (jamais supprimée), avec son motif,
     * mais ne compte plus dans les totaux. Responsable uniquement, tracé dans audit_logs.
     */
    public function annul(Activity $activity, User $user, string $reason): Activity
    {
        Gate::forUser($user)->authorize('annul', $activity);

        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Un motif est obligatoire pour annuler une activité.');
        }

        return DB::transaction(function () use ($activity, $user, $reason) {
            // Verrou : deux annulations simultanées ne peuvent pas passer toutes les deux
            $locked = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();

            if ($locked->annulled_at !== null) {
                throw new BusinessRuleException('Cette activité est déjà annulée.');
            }

            $locked->update([
                'annulled_at' => now(),
                'annulled_by' => $user->id,
                'annul_reason' => $reason,
            ]);

            AuditLog::create([
                'farm_id' => $locked->farm_id,
                'actor_user_id' => $user->id,
                'action' => 'activity.annulled',
                'entity_type' => 'activity',
                'entity_id' => (string) $locked->id,
                'old_values' => [
                    'activity_type' => $locked->activity_type,
                    'activity_date' => $locked->activity_date->toIso8601String(),
                    'cost' => $locked->cost,
                ],
                'new_values' => ['reason' => $reason],
                'ip_address' => request()?->ip(),
                'occurred_at' => now(),
            ]);

            return $locked;
        });
    }

    /**
     * Données de l'écran : liste paginée (annulées incluses, barrées) et indicateurs (annulées exclues).
     * Filtres : from, to, campaign_id, type. Le coût total n'est calculé que pour le responsable.
     */
    public function listing(Farm $farm, User $user, array $filters = [], int $perPage = 12): array
    {
        Gate::forUser($user)->authorize('viewAny', [Activity::class, $farm]);

        $base = Activity::forFarm($farm)
            ->when(! empty($filters['campaign_id']), fn ($q) => $q->where('campaign_id', (int) $filters['campaign_id']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('activity_type', $filters['type']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('activity_date', '>=', Carbon::parse($filters['from'])->toDateString()))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('activity_date', '<=', Carbon::parse($filters['to'])->toDateString()));

        $valid = (clone $base)->whereNull('annulled_at');
        $validCount = (clone $valid)->count();
        $annulledCount = (clone $base)->whereNotNull('annulled_at')->count();

        $canSeeCost = Gate::forUser($user)->allows('viewCost', [Activity::class, $farm]);

        $totalCost = null;
        if ($canSeeCost) {
            $row = (clone $valid)->selectRaw('COALESCE(SUM(cost), 0) AS total')->first();
            $totalCost = bcadd((string) $row->total, '0', 2);
        }

        $latest = (clone $valid)->max('activity_date');

        $activities = (clone $base)
            ->with(['campaign', 'performer', 'annuller'])
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'activities' => $activities,
            'validCount' => $validCount,
            'annulledCount' => $annulledCount,
            'totalCost' => $totalCost,
            'latest' => $latest ? Carbon::parse($latest) : null,
            'canSeeCost' => $canSeeCost,
        ];
    }
}
