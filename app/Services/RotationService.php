<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use App\Models\ProductionUnit;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class RotationService
{
    /**
     * Compare une future campagne à l'historique de la parcelle (RM07).
     * Renvoie la liste des violations (tableau vide si tout va bien).
     */
    public function check(Farm|int $farm, ProductionUnit $unit, ?string $cropFamily, CarbonInterface|string $startDate): array
    {
        $cropFamily = $cropFamily !== null ? trim($cropFamily) : null;
        if ($cropFamily === null || $cropFamily === '') {
            return []; // production animale : pas de rotation
        }

        $farmId = $farm instanceof Farm ? $farm->id : $farm;
        $start = Carbon::parse($startDate)->startOfDay();
        $next = mb_strtolower($cropFamily);

        // Règles actives de CETTE exploitation qui visent la nouvelle famille
        $rules = CropRotationRule::where('farm_id', $farmId)
            ->where('is_active', true)
            ->get()
            ->filter(fn ($rule) => mb_strtolower($rule->next_family) === $next);

        if ($rules->isEmpty()) {
            return [];
        }

        // Campagnes précédentes de la MÊME parcelle (hors annulées)
        $previous = Campaign::where('farm_id', $farmId)
            ->where('production_unit_id', $unit->id)
            ->whereNotNull('crop_family')
            ->where('status', '!=', CampaignStatus::Cancelled->value)
            ->whereDate('start_date', '<', $start->toDateString())
            ->orderByDesc('start_date')
            ->get();

        $violations = [];

        foreach ($previous as $campaign) {
            $end = ($campaign->end_date ?? $campaign->expected_end_date)->copy()->startOfDay();
            $gapDays = (int) round($end->diffInDays($start, false)); // négatif = chevauchement

            foreach ($rules as $rule) {
                if (mb_strtolower($rule->previous_family) !== mb_strtolower($campaign->crop_family)) {
                    continue;
                }
                if ($gapDays >= $rule->minimum_interval_days) {
                    continue;
                }

                $violations[] = [
                    'rule_id' => $rule->id,
                    'previous_campaign_id' => $campaign->id,
                    'previous_family' => $rule->previous_family,
                    'next_family' => $rule->next_family,
                    'minimum_interval_days' => $rule->minimum_interval_days,
                    'gap_days' => $gapDays,
                    'severity' => $rule->severity,
                    'blocking' => (bool) $rule->is_blocking,
                    'message' => "« {$rule->previous_family} » suivie de « {$rule->next_family} » demande "
                        ."{$rule->minimum_interval_days} jours d'intervalle sur cette parcelle ; "
                        ."seulement {$gapDays} jours depuis la campagne « {$campaign->name} ».",
                ];
            }
        }

        return $violations;
    }
}
