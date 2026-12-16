<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FinanceService
{
    public const CORRECTION_CATEGORY = 'Correction';

    public function __construct(private CryptoService $crypto) {}

    /**
     * Enregistre une recette ou une dépense.
     * $amount est une chaîne décimale positive (ex. "500000.00") : pas de float pour l'argent.
     */
    public function record(
        Farm $farm,
        User $user,
        TransactionType $type,
        string $category,
        string $amount,
        CarbonInterface|string $date,
        ?Campaign $campaign = null,
        ?string $description = null,
    ): FinancialTransaction {
        Gate::forUser($user)->authorize('record', [FinancialTransaction::class, $farm]);

        $category = trim($category);
        if ($category === '') {
            throw new BusinessRuleException('La catégorie est obligatoire.');
        }
        if (! is_numeric($amount) || bccomp($amount, '0', 2) <= 0) {
            throw new BusinessRuleException('Le montant doit être strictement supérieur à zéro.');
        }
        // RM10 : la campagne doit appartenir à la même exploitation
        if ($campaign && $campaign->farm_id != $farm->id) {
            throw new BusinessRuleException("La campagne n'appartient pas à cette exploitation.");
        }

        return DB::transaction(function () use ($farm, $user, $type, $category, $amount, $date, $campaign, $description) {
            $transaction = FinancialTransaction::create([
                'farm_id' => $farm->id,
                'campaign_id' => $campaign?->id,
                'created_by' => $user->id,
                'transaction_type' => $type->value,
                'category' => $category,
                'amount' => bcadd($amount, '0', 2),
                'currency' => 'MGA',
                'description' => null,
                'transaction_date' => Carbon::parse($date)->toDateString(),
            ]);

            if ($description !== null && trim($description) !== '') {
                $aad = "financial_transaction:{$transaction->id}:description";
                $encrypted = $this->crypto->encrypt($description, $aad);

                $transaction->update([
                    'description' => null,
                    'description_ciphertext' => $encrypted['ciphertext'],
                    'description_nonce' => $encrypted['nonce'],
                    'description_key_version' => $encrypted['key_version'],
                    'description_algorithm' => $encrypted['algorithm'],
                    'description_aad' => $aad,
                    'description_sha256' => $this->crypto->sha256($description),
                ]);
            }

            return $transaction->fresh();
        });
    }

    /**
     * Annulation = nouvelle écriture de type inverse (on ne supprime ni ne modifie l'historique).
     * Un motif est obligatoire, et l'opération est tracée dans audit_logs.
     */
    public function reverse(FinancialTransaction $transaction, User $user, string $reason): FinancialTransaction
    {
        Gate::forUser($user)->authorize('reverse', $transaction);

        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Un motif est obligatoire pour annuler une transaction.');
        }

        return DB::transaction(function () use ($transaction, $user, $reason) {
            // Verrou sur l'original : deux annulations simultanées ne peuvent pas passer toutes les deux
            $original = FinancialTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($original->category === self::CORRECTION_CATEGORY) {
                throw new BusinessRuleException('Une écriture de correction ne peut pas être annulée.');
            }

            $alreadyReversed = AuditLog::where('action', 'finance.reversed')
                ->where('entity_type', 'financial_transaction')
                ->where('entity_id', (string) $original->id)
                ->exists();
            if ($alreadyReversed) {
                throw new BusinessRuleException('Cette transaction a déjà été annulée.');
            }

            $opposite = $original->transaction_type === TransactionType::Income
                ? TransactionType::Expense
                : TransactionType::Income;

            $reversal = FinancialTransaction::create([
                'farm_id' => $original->farm_id,
                'campaign_id' => $original->campaign_id,
                'created_by' => $user->id,
                'transaction_type' => $opposite->value,
                'category' => self::CORRECTION_CATEGORY,
                'amount' => $original->amount,
                'currency' => $original->currency,
                'description' => "Annulation de la transaction #{$original->id} : {$reason}",
                'transaction_date' => today()->toDateString(),
            ]);

            AuditLog::create([
                'farm_id' => $original->farm_id,
                'actor_user_id' => $user->id,
                'action' => 'finance.reversed',
                'entity_type' => 'financial_transaction',
                'entity_id' => (string) $original->id,
                'old_values' => null,
                'new_values' => ['reason' => $reason, 'reversal_id' => $reversal->id, 'amount' => $original->amount],
                'ip_address' => request()?->ip(),
                'occurred_at' => now(),
            ]);

            return $reversal;
        });
    }

    /**
     * RM08 : marge = recettes - dépenses (calcul décimal exact avec bcmath).
     * Filtres facultatifs : une campagne, une période.
     */
    public function summary(
        Farm $farm,
        User $user,
        ?Campaign $campaign = null,
        CarbonInterface|string|null $from = null,
        CarbonInterface|string|null $to = null,
    ): array {
        Gate::forUser($user)->authorize('viewSummary', [FinancialTransaction::class, $farm]);

        if ($campaign && $campaign->farm_id != $farm->id) {
            throw new BusinessRuleException("La campagne n'appartient pas à cette exploitation.");
        }

        $query = FinancialTransaction::where('farm_id', $farm->id);

        if ($campaign) {
            $query->where('campaign_id', $campaign->id);
        }
        if ($from) {
            $query->whereDate('transaction_date', '>=', Carbon::parse($from)->toDateString());
        }
        if ($to) {
            $query->whereDate('transaction_date', '<=', Carbon::parse($to)->toDateString());
        }

        $income = '0.00';
        $expense = '0.00';

        foreach ($query->cursor() as $t) {
            if ($t->transaction_type === TransactionType::Income) {
                $income = bcadd($income, $t->amount, 2);
            } else {
                $expense = bcadd($expense, $t->amount, 2);
            }
        }

        return [
            'income' => $income,
            'expense' => $expense,
            'margin' => bcsub($income, $expense, 2),
            'currency' => 'MGA',
        ];
    }

    /**
     * Données de l'écran Finances : liste paginée, totaux des filtres et marge par campagne.
     * Filtres : from, to (dates), campaign_id (entier ou "none"), type (income|expense), q (texte).
     * Tout est cherché DANS l'exploitation (RM01) et réservé au responsable (RM09).
     */
    public function listing(Farm $farm, User $user, array $filters = [], int $perPage = 15): array
    {
        Gate::forUser($user)->authorize('viewSummary', [FinancialTransaction::class, $farm]);

        $base = FinancialTransaction::where('farm_id', $farm->id);

        if (! empty($filters['from'])) {
            $base->whereDate('transaction_date', '>=', Carbon::parse($filters['from'])->toDateString());
        }
        if (! empty($filters['to'])) {
            $base->whereDate('transaction_date', '<=', Carbon::parse($filters['to'])->toDateString());
        }
        if (($filters['campaign_id'] ?? null) === 'none') {
            $base->whereNull('campaign_id');
        } elseif (! empty($filters['campaign_id'])) {
            $base->where('campaign_id', (int) $filters['campaign_id']);
        }
        if (! empty($filters['type'])) {
            $base->where('transaction_type', $filters['type']);
        }
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $base->where(fn ($w) => $w->where('category', 'like', $term)->orWhere('description', 'like', $term));
        }

        // Totaux calculés par SQL (DECIMAL exact), identiques à summary() pour les mêmes filtres
        $totals = (clone $base)
            ->selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'income' THEN amount ELSE 0 END), 0) AS income")
            ->selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'expense' THEN amount ELSE 0 END), 0) AS expense")
            ->first();

        $income = bcadd((string) $totals->income, '0', 2);
        $expense = bcadd((string) $totals->expense, '0', 2);

        /** @var LengthAwarePaginator $transactions */
        $transactions = (clone $base)
            ->with(['campaign', 'creator'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Quelles écritures de la page ont été annulées, et par quelle écriture de correction ?
        $ids = $transactions->pluck('id')->map(fn ($id) => (string) $id)->all();
        $reversals = AuditLog::where('farm_id', $farm->id)
            ->where('action', 'finance.reversed')
            ->where('entity_type', 'financial_transaction')
            ->whereIn('entity_id', $ids)
            ->get()
            ->keyBy(fn ($log) => (int) $log->entity_id)
            ->map(fn ($log) => [
                'reversal_id' => $log->new_values['reversal_id'] ?? null,
                'reason' => $log->new_values['reason'] ?? null,
                'at' => $log->occurred_at,
            ]);

        // Marge par campagne, sur la même période (les autres filtres n'ont pas de sens ici)
        $perCampaign = FinancialTransaction::where('financial_transactions.farm_id', $farm->id)
            ->whereNotNull('campaign_id')
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('transaction_date', '>=', Carbon::parse($filters['from'])->toDateString()))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('transaction_date', '<=', Carbon::parse($filters['to'])->toDateString()))
            ->join('campaigns', 'campaigns.id', '=', 'financial_transactions.campaign_id')
            ->groupBy('campaigns.id', 'campaigns.name')
            ->selectRaw('campaigns.id AS id, campaigns.name AS name')
            ->selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'income' THEN amount ELSE 0 END), 0) AS income")
            ->selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'expense' THEN amount ELSE 0 END), 0) AS expense")
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'income' => bcadd((string) $row->income, '0', 2),
                'expense' => bcadd((string) $row->expense, '0', 2),
                'margin' => bcsub((string) $row->income, (string) $row->expense, 2),
            ])
            ->sortByDesc(fn ($row) => (float) $row['margin'])
            ->values();

        return [
            'transactions' => $transactions,
            'reversals' => $reversals,
            'summary' => [
                'income' => $income,
                'expense' => $expense,
                'margin' => bcsub($income, $expense, 2),
                'currency' => 'MGA',
            ],
            'perCampaign' => $perCampaign,
        ];
    }
}
