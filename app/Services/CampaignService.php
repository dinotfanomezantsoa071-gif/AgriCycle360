<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\RotationBlockedException;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CampaignService
{
    public function __construct(private RotationService $rotation) {}

    // Aperçu pour l'interface : avertissements à afficher avant de valider le formulaire
    public function rotationCheck(Farm $farm, ProductionUnit $unit, ?string $cropFamily, CarbonInterface|string $startDate): array
    {
        return $this->rotation->check($farm, $unit, $cropFamily, $startDate);
    }

    /**
     * RM07 + RM10 : crée une campagne après vérification de la rotation.
     * - règle non bloquante : la campagne est créée (l'interface affiche l'avertissement)
     * - règle bloquante : refus, sauf dérogation motivée ($overrideReason), tracée dans audit_logs
     */
    public function create(
        Farm $farm,
        User $user,
        ProductionUnit $unit,
        string $name,
        string $productionName,
        ?string $cropFamily,
        CarbonInterface|string $startDate,
        CarbonInterface|string $expectedEndDate,
        ?string $overrideReason = null,
    ): Campaign {
        Gate::forUser($user)->authorize('create', [Campaign::class, $farm]);

        // RM10 : la parcelle doit appartenir à la même exploitation
        if ($unit->farm_id != $farm->id) {
            throw new BusinessRuleException("Cette unité de production n'appartient pas à l'exploitation.");
        }

        $start = Carbon::parse($startDate);
        $end = Carbon::parse($expectedEndDate);
        if ($end->lt($start)) {
            throw new BusinessRuleException('La date de fin prévue ne peut pas précéder la date de début.');
        }

        $violations = $this->rotation->check($farm, $unit, $cropFamily, $start);
        $blocking = array_values(array_filter($violations, fn ($v) => $v['blocking']));
        $reason = $overrideReason !== null ? trim($overrideReason) : '';

        if ($blocking && $reason === '') {
            throw new RotationBlockedException($blocking);
        }

        return DB::transaction(function () use ($farm, $user, $unit, $name, $productionName, $cropFamily, $start, $end, $blocking, $reason) {
            $campaign = Campaign::create([
                'farm_id' => $farm->id,
                'production_unit_id' => $unit->id,
                'name' => $name,
                'production_name' => $productionName,
                'crop_family' => $cropFamily,
                'start_date' => $start,
                'expected_end_date' => $end,
                'status' => CampaignStatus::Planned->value,
                'created_by' => $user->id,
            ]);

            // Dérogation : on garde une trace de qui a passé outre, pourquoi et quelle règle
            if ($blocking) {
                AuditLog::create([
                    'farm_id' => $farm->id,
                    'actor_user_id' => $user->id,
                    'action' => 'campaign.rotation_override',
                    'entity_type' => 'campaign',
                    'entity_id' => (string) $campaign->id,
                    'old_values' => null,
                    'new_values' => ['reason' => $reason, 'violations' => $blocking],
                    'ip_address' => request()?->ip(),
                    'occurred_at' => now(),
                ]);
            }

            return $campaign;
        });
    }

    /**
     * Changement de statut : planned -> in_progress | cancelled ; in_progress -> completed | cancelled.
     * Une campagne terminée ou annulée ne bouge plus.
     */
    public function transition(Campaign $campaign, User $user, CampaignStatus $to): Campaign
    {
        Gate::forUser($user)->authorize('update', $campaign);

        return DB::transaction(function () use ($campaign, $to) {
            // Verrou : deux changements simultanés ne peuvent pas se croiser
            $locked = Campaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            $allowed = match ($locked->status) {
                CampaignStatus::Planned => [CampaignStatus::InProgress, CampaignStatus::Cancelled],
                CampaignStatus::InProgress => [CampaignStatus::Completed, CampaignStatus::Cancelled],
                default => [],
            };

            if (! in_array($to, $allowed, true)) {
                throw new BusinessRuleException(
                    "Impossible de passer une campagne « {$locked->status->label()} » à « {$to->label()} »."
                );
            }

            $data = ['status' => $to->value];
            if ($to === CampaignStatus::Completed) {
                // La contrainte SQL impose end_date >= start_date
                $data['end_date'] = today()->lt($locked->start_date) ? $locked->start_date : today();
            }
            $locked->update($data);

            $campaign->refresh();

            return $campaign;
        });
    }
}
