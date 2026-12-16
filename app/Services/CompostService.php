<?php

namespace App\Services;

use App\Enums\CheckResult;
use App\Enums\CompostStatus;
use App\Enums\MovementType;
use App\Enums\StockCategory;
use App\Events\CompostBatchApproved;
use App\Events\CompostBatchReachedMaturity;
use App\Exceptions\BusinessRuleException;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\CompostCheck;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CompostService
{
    public function __construct(private StockService $stock) {}

    /**
     * Crée un lot (statut "maturing"), son article de stock (quantité 0 jusqu'à la validation)
     * et ses composants. Les matières prises dans le stock sont consommées.
     * $components : [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg', 'stock_item_id' => null], ...]
     */
    public function create(
        Farm $farm,
        User $user,
        string $code,
        CarbonInterface|string $startDate,
        CarbonInterface|string $maturityDate,
        string $producedQuantity,
        array $components = [],
    ): CompostBatch {
        Gate::forUser($user)->authorize('create', [CompostBatch::class, $farm]);

        if (! is_numeric($producedQuantity) || bccomp($producedQuantity, '0', 3) <= 0) {
            throw new BusinessRuleException('La quantité produite doit être supérieure à zéro.');
        }
        if (Carbon::parse($maturityDate)->lt(Carbon::parse($startDate))) {
            throw new BusinessRuleException('La date de maturation ne peut pas précéder la date de début.');
        }

        $sku = 'COMPOST-'.$code;
        $exists = CompostBatch::where('farm_id', $farm->id)->where('code', $code)->exists()
            || StockItem::where('farm_id', $farm->id)->where('sku', $sku)->exists();
        if ($exists) {
            throw new BusinessRuleException("Le code de lot « {$code} » existe déjà dans cette exploitation.");
        }

        return DB::transaction(function () use ($farm, $user, $code, $sku, $startDate, $maturityDate, $producedQuantity, $components) {
            $item = StockItem::create([
                'farm_id' => $farm->id,
                'sku' => $sku,
                'name' => "Compost {$code}",
                'category' => StockCategory::Compost->value,
                'unit' => 'kg',
                'current_quantity' => '0',
                'minimum_threshold' => '0',
                'status' => 'active',
            ]);

            $batch = CompostBatch::create([
                'farm_id' => $farm->id,
                'stock_item_id' => $item->id,
                'code' => $code,
                'created_by' => $user->id,
                'start_date' => $startDate,
                'expected_maturity_date' => $maturityDate,
                'produced_quantity' => $producedQuantity,
                'status' => CompostStatus::Maturing->value,
            ]);

            foreach ($components as $c) {
                $material = null;
                if (! empty($c['stock_item_id'])) {
                    $material = StockItem::findOrFail($c['stock_item_id']);
                    if ($material->farm_id != $farm->id) {
                        throw new BusinessRuleException("Une matière n'appartient pas à cette exploitation.");
                    }
                }

                $batch->components()->create([
                    'farm_id' => $farm->id,
                    'stock_item_id' => $material?->id,
                    'material_name' => $c['material_name'],
                    'quantity' => $c['quantity'],
                    'unit' => $c['unit'],
                ]);

                // Matière suivie en stock : on enregistre sa consommation (RM04, RM05)
                if ($material) {
                    $this->stock->record($material, MovementType::Consumption, (string) $c['quantity'], $user,
                        batch: $batch, notes: "Matière du lot {$code}");
                }
            }

            return $batch;
        });
    }

    /**
     * Maturation atteinte : "maturing" devient "to_check".
     * Renvoie false (sans erreur) si ce n'est pas le moment : pratique pour le Job planifié.
     */
    public function markAsToCheck(CompostBatch $batch): bool
    {
        $changed = DB::transaction(function () use ($batch) {
            $locked = CompostBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CompostStatus::Maturing || ! $locked->isMature()) {
                return false;
            }

            $locked->update(['status' => CompostStatus::ToCheck->value]);

            return true;
        });

        // L'événement part APRÈS la transaction, quand le changement est bien enregistré
        if ($changed) {
            $batch->refresh();
            CompostBatchReachedMaturity::dispatch($batch);
        }

        return $changed;
    }

    // Les mesures (température, humidité, pH) alimenteront plus tard le Machine Learning
    public function recordCheck(CompostBatch $batch, User $user, array $data): CompostCheck
    {
        Gate::forUser($user)->authorize('recordCheck', $batch);

        if (in_array($batch->status, [CompostStatus::Approved, CompostStatus::Depleted], true)) {
            throw new BusinessRuleException('Ce lot est déjà validé : il ne peut plus être contrôlé.');
        }

        return $batch->checks()->create([
            'farm_id' => $batch->farm_id,
            'checked_by' => $user->id,
            'checked_at' => $data['checked_at'] ?? now(),
            'temperature_c' => $data['temperature_c'] ?? null,
            'humidity_pct' => $data['humidity_pct'] ?? null,
            'ph' => $data['ph'] ?? null,
            'result' => CheckResult::from($data['result'])->value,
            'observation' => $data['observation'] ?? null,
        ]);
    }

    /**
     * RM02 + RM03 : validation par le responsable, seulement si le lot est "to_check" et a été contrôlé.
     * La quantité produite entre alors en stock.
     */
    public function approve(CompostBatch $batch, User $manager): CompostBatch
    {
        Gate::forUser($manager)->authorize('approve', $batch);

        $result = DB::transaction(function () use ($batch, $manager) {
            $locked = CompostBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CompostStatus::ToCheck) {
                throw new BusinessRuleException('Le lot ne peut être validé que lorsque sa maturation est atteinte (statut « à contrôler »).');
            }
            if (! $locked->checks()->exists()) {
                throw new BusinessRuleException('Un contrôle doit être enregistré avant la validation.');
            }

            $locked->update([
                'status' => CompostStatus::Approved->value,
                'approved_by' => $manager->id,
                'approved_at' => now(),
            ]);

            $this->stock->record($locked->stockItem, MovementType::Entry, (string) $locked->produced_quantity,
                $manager, batch: $locked, notes: 'Entrée en stock après validation du lot');

            $batch->refresh();

            return $batch;
        });

        // Événement APRÈS la transaction : audit_logs (et plus tard signature numérique)
        CompostBatchApproved::dispatch($result);

        return $result;
    }

    /**
     * Refus. Avec une nouvelle date : le lot continue sa maturation. Sans date : refus définitif.
     */
    public function reject(CompostBatch $batch, User $manager, ?CarbonInterface $newMaturityDate = null): CompostBatch
    {
        Gate::forUser($manager)->authorize('reject', $batch);

        return DB::transaction(function () use ($batch, $newMaturityDate) {
            $locked = CompostBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CompostStatus::ToCheck) {
                throw new BusinessRuleException('Seul un lot « à contrôler » peut être refusé.');
            }

            if ($newMaturityDate) {
                if ($newMaturityDate->lte(today())) {
                    throw new BusinessRuleException('La nouvelle date de maturation doit être dans le futur.');
                }
                $locked->update([
                    'status' => CompostStatus::Maturing->value,
                    'expected_maturity_date' => $newMaturityDate,
                ]);
            } else {
                $locked->update(['status' => CompostStatus::Rejected->value]);
            }

            $batch->refresh();

            return $batch;
        });
    }

    /**
     * RM02, RM04, RM06 : utilisation du compost sur une campagne.
     * Mouvement de stock + baisse de quantité dans UNE transaction.
     */
    public function useCompost(CompostBatch $batch, Campaign $campaign, string $quantity, User $user, ?string $notes = null): StockMovement
    {
        Gate::forUser($user)->authorize('useCompost', $batch);

        if ($campaign->farm_id != $batch->farm_id) {
            throw new BusinessRuleException("La campagne n'appartient pas à l'exploitation de ce lot.");
        }

        return DB::transaction(function () use ($batch, $campaign, $quantity, $user, $notes) {
            // Ordre des verrous : lot d'abord, puis stock (le même partout, pour éviter les blocages croisés)
            $locked = CompostBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CompostStatus::Depleted) {
                throw new BusinessRuleException('Ce lot est épuisé.');
            }
            if ($locked->status !== CompostStatus::Approved) {
                throw new BusinessRuleException("Ce lot n'a pas été validé par le responsable.");
            }
            if (! $locked->isMature()) {
                throw new BusinessRuleException("La date de maturation de ce lot n'est pas encore atteinte.");
            }

            $item = $locked->stockItem;

            $movement = $this->stock->record($item, MovementType::Consumption, $quantity, $user,
                batch: $locked, campaign: $campaign, notes: $notes);

            if (bccomp($item->current_quantity, '0', 3) === 0) {
                $locked->update(['status' => CompostStatus::Depleted->value]);
            }

            return $movement;
        });
    }
}
