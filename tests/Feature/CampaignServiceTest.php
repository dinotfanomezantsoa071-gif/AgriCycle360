<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\RotationBlockedException;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\RotationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignServiceTest extends TestCase
{
    use RefreshDatabase;

    private CampaignService $service;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private ProductionUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CampaignService(new RotationService);
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member($this->farm, 'manager');
        $this->agent = $this->member($this->farm, 'agent');
        $this->unit = $this->makeUnit($this->farm);
    }

    private function member(Farm $farm, string $role): User
    {
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    private function makeUnit(Farm $farm): ProductionUnit
    {
        return ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);
    }

    // Campagne passée : 01/01/2026 -> 30/04/2026 (la suivante démarre le 01/09/2026, soit 124 jours après)
    private function makePastCampaign(?ProductionUnit $unit = null, string $family = 'Solanacées', string $status = 'completed'): Campaign
    {
        $unit ??= $this->unit;

        return Campaign::create([
            'farm_id' => $unit->farm_id, 'production_unit_id' => $unit->id,
            'name' => 'Tomate 2026', 'production_name' => 'Tomate', 'crop_family' => $family,
            'start_date' => '2026-01-01', 'expected_end_date' => '2026-04-30', 'end_date' => '2026-04-30',
            'status' => $status, 'created_by' => $this->manager->id,
        ]);
    }

    private function makeRule(array $overrides = []): CropRotationRule
    {
        return CropRotationRule::create(array_merge([
            'farm_id' => $this->farm->id, 'previous_family' => 'Solanacées', 'next_family' => 'Solanacées',
            'minimum_interval_days' => 365, 'severity' => 'high', 'is_blocking' => true, 'is_active' => true,
        ], $overrides));
    }

    private function createCampaign(?User $user = null, ?ProductionUnit $unit = null, ?string $family = 'Solanacées', ?string $override = null): Campaign
    {
        return $this->service->create(
            $this->farm, $user ?? $this->manager, $unit ?? $this->unit,
            'Tomate 2026-2', 'Tomate', $family, '2026-09-01', '2026-12-15', $override,
        );
    }

    public function test_manager_creates_a_campaign(): void
    {
        $campaign = $this->createCampaign();

        $this->assertSame(CampaignStatus::Planned, $campaign->status);
        $this->assertSame($this->farm->id, $campaign->farm_id);
        $this->assertDatabaseHas('campaigns', ['name' => 'Tomate 2026-2']);
    }

    public function test_agent_cannot_create_a_campaign(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->createCampaign($this->agent);
    }

    // RM10
    public function test_unit_from_another_farm_is_refused(): void
    {
        $otherUnit = $this->makeUnit(Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']));

        $this->expectException(BusinessRuleException::class);
        $this->createCampaign(unit: $otherUnit);
    }

    public function test_end_date_before_start_date_is_refused(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->service->create($this->farm, $this->manager, $this->unit, 'Test', 'Tomate', 'Solanacées', '2026-09-01', '2026-08-01');
    }

    // RM07 : règle bloquante
    public function test_blocking_rotation_rule_refuses_the_campaign(): void
    {
        $this->makePastCampaign();
        $this->makeRule();

        try {
            $this->createCampaign();
            $this->fail('RotationBlockedException attendue.');
        } catch (RotationBlockedException $e) {
            $this->assertCount(1, $e->violations);
            $this->assertSame(124, $e->violations[0]['gap_days']);
        }

        $this->assertDatabaseCount('campaigns', 1); // seulement la campagne passée
    }

    public function test_manager_can_override_a_blocking_rule_with_a_reason_and_it_is_audited(): void
    {
        $this->makePastCampaign();
        $this->makeRule();

        $campaign = $this->createCampaign(override: 'Sol traité et analysé');

        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id]);
        $this->assertDatabaseHas('audit_logs', [
            'farm_id' => $this->farm->id,
            'actor_user_id' => $this->manager->id,
            'action' => 'campaign.rotation_override',
            'entity_id' => (string) $campaign->id,
        ]);
    }

    public function test_blank_override_reason_does_not_unlock_a_blocking_rule(): void
    {
        $this->makePastCampaign();
        $this->makeRule();

        $this->expectException(RotationBlockedException::class);
        $this->createCampaign(override: '   ');
    }

    public function test_non_blocking_rule_creates_the_campaign_but_reports_a_warning(): void
    {
        $this->makePastCampaign();
        $this->makeRule(['is_blocking' => false, 'severity' => 'medium']);

        $campaign = $this->createCampaign();
        $warnings = $this->service->rotationCheck($this->farm, $this->unit, 'Solanacées', '2026-09-01');

        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id]);
        $this->assertCount(1, $warnings);
        $this->assertFalse($warnings[0]['blocking']);
        $this->assertDatabaseCount('audit_logs', 0); // pas de dérogation : rien à tracer
    }

    public function test_enough_interval_gives_no_violation(): void
    {
        $this->makePastCampaign();
        $this->makeRule(['minimum_interval_days' => 90]); // 124 jours >= 90

        $this->createCampaign();

        $this->assertSame([], $this->service->rotationCheck($this->farm, $this->unit, 'Solanacées', '2026-09-01'));
    }

    public function test_inactive_rule_is_ignored(): void
    {
        $this->makePastCampaign();
        $this->makeRule(['is_active' => false]);

        $this->assertInstanceOf(Campaign::class, $this->createCampaign());
    }

    public function test_rule_of_another_farm_is_ignored(): void
    {
        $this->makePastCampaign();
        $otherFarm = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $this->makeRule(['farm_id' => $otherFarm->id]);

        $this->assertInstanceOf(Campaign::class, $this->createCampaign());
    }

    public function test_cancelled_previous_campaign_is_ignored(): void
    {
        $this->makePastCampaign(status: 'cancelled');
        $this->makeRule();

        $this->assertInstanceOf(Campaign::class, $this->createCampaign());
    }

    public function test_campaign_on_another_unit_is_not_considered(): void
    {
        $this->makePastCampaign($this->makeUnit($this->farm));
        $this->makeRule();

        $this->assertInstanceOf(Campaign::class, $this->createCampaign());
    }

    public function test_campaign_without_crop_family_skips_the_rotation_check(): void
    {
        $this->makePastCampaign();
        $this->makeRule();

        $this->assertInstanceOf(Campaign::class, $this->createCampaign(family: null));
    }

    public function test_different_families_do_not_trigger_the_rule(): void
    {
        $this->makePastCampaign();
        $this->makeRule();

        $this->assertInstanceOf(Campaign::class, $this->createCampaign(family: 'Brassicacées'));
    }

    public function test_family_names_are_compared_without_case_sensitivity(): void
    {
        $this->makePastCampaign(family: 'SOLANACÉES');
        $this->makeRule();

        $this->expectException(RotationBlockedException::class);
        $this->createCampaign();
    }
}
