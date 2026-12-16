<?php

namespace App\Services;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\StockCategory;
use App\Events\StockBelowThreshold;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StockService
{
    /**
     * Crée un article de stock. Un stock initial éventuel est enregistré comme un mouvement tracé,
     * dans la même transaction (la quantité de l'article ne change jamais sans mouvement : RM05).
     */
    public function createItem(
        Farm $farm,
        User $user,
        string $sku,
        string $name,
        StockCategory $category,
        string $unit,
        string $minimumThreshold = '0',
        string $initialQuantity = '0',
    ): StockItem {
        Gate::forUser($user)->authorize('create', [StockItem::class, $farm]);

        if ($category === StockCategory::Compost) {
            throw new BusinessRuleException('Les articles de compost sont créés avec leur lot, pas à la main.');
        }
        if (! is_numeric($minimumThreshold) || bccomp($minimumThreshold, '0', 3) < 0
            || ! is_numeric($initialQuantity) || bccomp($initialQuantity, '0', 3) < 0) {
            throw new BusinessRuleException('Le seuil et le stock initial doivent être des nombres positifs ou nuls.');
        }
        if (StockItem::where('farm_id', $farm->id)->where('sku', $sku)->exists()) {
            throw new BusinessRuleException("Le code « {$sku} » existe déjà dans cette exploitation.");
        }

        return DB::transaction(function () use ($farm, $user, $sku, $name, $category, $unit, $minimumThreshold, $initialQuantity) {
            $item = StockItem::create([
                'farm_id' => $farm->id,
                'sku' => $sku,
                'name' => $name,
                'category' => $category->value,
                'unit' => $unit,
                'current_quantity' => '0',
                'minimum_threshold' => bcadd($minimumThreshold, '0', 3),
                'status' => 'active',
            ]);

            if (bccomp($initialQuantity, '0', 3) > 0) {
                $this->record($item, MovementType::Initial, $initialQuantity, $user, notes: 'Stock initial');
            }

            return $item->fresh();
        });
    }

    /**
     * Mouvement saisi à la main depuis l'écran des stocks.
     * - entrée, sortie, utilisation : tout membre ; ajustement : responsable, avec motif obligatoire.
     * - le stock de compost est exclu : il ne bouge que par la validation et l'utilisation du lot (RM02, RM03).
     */
    public function manualMovement(
        StockItem $item,
        User $user,
        MovementType $type,
        string $quantity,
        ?MovementDirection $direction = null,
        ?string $notes = null,
    ): StockMovement {
        Gate::forUser($user)->authorize($type === MovementType::Adjustment ? 'adjust' : 'move', $item);

        if ($type === MovementType::Initial) {
            throw new BusinessRuleException("Le stock initial n'est enregistré qu'à la création de l'article.");
        }
        if ($item->category === StockCategory::Compost) {
            throw new BusinessRuleException(
                'Le stock de compost se gère depuis la fiche du lot : validation, puis utilisation sur une campagne.'
            );
        }

        $notes = $notes !== null ? trim($notes) : null;
        if ($type === MovementType::Adjustment && ($notes === null || $notes === '')) {
            throw new BusinessRuleException('Un motif est obligatoire pour un ajustement.');
        }

        return $this->record($item, $type, $quantity, $user, $direction, notes: $notes ?: null);
    }

    /**
     * Enregistre un mouvement de stock ET met à jour la quantité, en une seule transaction.
     * $quantity est une chaîne décimale positive (ex. "20.500") pour éviter les floats.
     */
    public function record(
        StockItem $item,
        MovementType $type,
        string $quantity,
        User $user,
        ?MovementDirection $direction = null,
        ?CompostBatch $batch = null,
        ?Campaign $campaign = null,
        ?string $notes = null,
    ): StockMovement {
        // 1. Validations qui ne demandent pas la base
        if (! is_numeric($quantity) || bccomp($quantity, '0', 3) <= 0) {
            throw new BusinessRuleException('La quantité doit être strictement supérieure à zéro.');
        }

        $direction = $this->resolveDirection($type, $direction);

        // RM10 : tout doit appartenir à la même exploitation
        if ($batch && $batch->farm_id != $item->farm_id) {
            throw new BusinessRuleException("Le lot de compost n'appartient pas à cette exploitation.");
        }
        if ($campaign && $campaign->farm_id != $item->farm_id) {
            throw new BusinessRuleException("La campagne n'appartient pas à cette exploitation.");
        }

        $crossedThreshold = false;

        // 2. Transaction : tout réussit ou tout est annulé
        $movement = DB::transaction(function () use ($item, $type, $quantity, $user, $direction, $batch, $campaign, $notes, &$crossedThreshold) {
            // Verrou : un autre utilisateur qui touche à ce stock attend la fin de cette transaction
            $locked = StockItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($direction === MovementDirection::Out) {
                // RM04 : on lit la quantité APRÈS le verrou, donc elle est à jour
                if (bccomp($locked->current_quantity, $quantity, 3) < 0) {
                    throw new InsufficientStockException(
                        "Stock insuffisant : {$locked->current_quantity} {$locked->unit} disponibles, {$quantity} demandés."
                    );
                }
                $newQuantity = bcsub($locked->current_quantity, $quantity, 3);

                // Alerte seulement quand on FRANCHIT le seuil (pas à chaque sortie)
                $crossedThreshold = bccomp($locked->current_quantity, $locked->minimum_threshold, 3) >= 0
                    && bccomp($newQuantity, $locked->minimum_threshold, 3) < 0;
            } else {
                $newQuantity = bcadd($locked->current_quantity, $quantity, 3);
            }

            // RM05 : trace du mouvement
            $movement = StockMovement::create([
                'farm_id' => $locked->farm_id,
                'stock_item_id' => $locked->id,
                'compost_batch_id' => $batch?->id,
                'campaign_id' => $campaign?->id,
                'performed_by' => $user->id,
                'movement_type' => $type->value,
                'direction' => $direction->value,
                'quantity' => $quantity,
                'movement_date' => now(),
                'notes' => $notes,
            ]);

            $locked->update(['current_quantity' => $newQuantity]);

            return $movement;
        });

        $item->refresh();

        if ($crossedThreshold) {
            StockBelowThreshold::dispatch($item);
        }

        return $movement;
    }

    private function resolveDirection(MovementType $type, ?MovementDirection $direction): MovementDirection
    {
        return match ($type) {
            MovementType::Initial, MovementType::Entry => MovementDirection::In,
            MovementType::Exit, MovementType::Consumption => MovementDirection::Out,
            MovementType::Adjustment => $direction
                ?? throw new BusinessRuleException("Un ajustement doit préciser s'il ajoute ou retire du stock."),
        };
    }
}
