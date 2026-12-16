<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignModuleTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private ProductionUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member('manager');
        $this->agent = $this->member('agent');
        $this->unit = $this->makeUnit($this->farm);
    }

    private function member(string $role, ?Farm $farm = null): User
    {
        $user = User::factory()->create();
        ($farm ?? $this->farm)->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    private function makeUnit(Farm $farm): ProductionUnit
    {
        return ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);
    }

    private function makeCampaign(string $status = 'planned', ?Farm $farm = null, string $family = 'Solanacées'): Campaign
    {
        $farm ??= $this->farm;
        $unit = $farm->id === $this->farm->id ? $this->unit : $this->makeUnit($farm);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => 'Tomate '.uniqid(),
            'production_name' => 'Tomate', 'crop_family' => $family,
            'start_date' => '2026-01-01', 'expected_end_date' => '2026-04-30',
            'end_date' => $status === 'completed' ? '2026-04-30' : null,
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'production_unit_id' => $this->unit->id, 'name' => 'Tomate 2026-2', 'production_name' => 'Tomate',
            'crop_family' => 'Solanacées', 'start_date' => '2026-09-01', 'expected_end_date' => '2026-12-15',
        ], $overrides);
    }

    public function test_members_can_list_the_campaigns(): void
    {
        $campaign = $this->makeCampaign();

        $this->actingAs($this->agent)->get(route('campaigns.index', $this->farm))
            ->assertOk()->assertSee($campaign->name);
    }

    public function test_an_outsider_cannot_open_the_list(): void
    {
        $this->actingAs(User::factory()->create())->get(route('campaigns.index', $this->farm))->assertForbidden();
    }

    public function test_agent_cannot_open_the_form_nor_create(): void
    {
        $this->actingAs($this->agent)->get(route('campaigns.create', $this->farm))->assertForbidden();
        $this->actingAs($this->agent)->post(route('campaigns.store', $this->farm), $this->payload())->assertForbidden();

        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_manager_opens_the_form(): void
    {
        $this->actingAs($this->manager)->get(route('campaigns.create', $this->farm))
            ->assertOk()->assertSee('Assistant de rotation');
    }

    public function test_manager_creates_a_campaign(): void
    {
        $this->actingAs($this->manager)->post(route('campaigns.store', $this->farm), $this->payload());

        $campaign = Campaign::where('name', 'Tomate 2026-2')->firstOrFail();
        $this->assertSame(CampaignStatus::Planned, $campaign->status);
        $this->assertSame($this->farm->id, $campaign->farm_id);
    }

    // RM10 : l'unité d'une autre exploitation est refusée
    public function test_unit_of_another_farm_is_rejected(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreignUnit = $this->makeUnit($other);

        $this->actingAs($this->manager)
            ->post(route('campaigns.store', $this->farm), $this->payload(['production_unit_id' => $foreignUnit->id]))
            ->assertSessionHasErrors('production_unit_id');

        $this->assertDatabaseCount('campaigns', 0);
    }

    // RM07 : règle bloquante
    public function test_blocking_rotation_refuses_and_asks_for_an_override(): void
    {
        $this->makeCampaign('completed');
        $this->makeRule();

        $this->actingAs($this->manager)->post(route('campaigns.store', $this->farm), $this->payload())
            ->assertSessionHas('error')
            ->assertSessionHas('needs_override', true);

        $this->assertDatabaseCount('campaigns', 1); // seulement la campagne passée
    }

    public function test_override_with_a_reason_creates_the_campaign_and_is_audited(): void
    {
        $this->makeCampaign('completed');
        $this->makeRule();

        $this->actingAs($this->manager)->post(route('campaigns.store', $this->farm),
            $this->payload(['override_reason' => 'Sol analysé et traité']));

        $campaign = Campaign::where('name', 'Tomate 2026-2')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'campaign.rotation_override', 'entity_id' => (string) $campaign->id,
            'actor_user_id' => $this->manager->id,
        ]);

        $this->actingAs($this->manager)->get(route('campaigns.show', [$this->farm, $campaign->id]))
            ->assertOk()->assertSee('Dérogation accordée');
    }

    public function test_non_blocking_rule_creates_the_campaign_with_a_warning(): void
    {
        $this->makeCampaign('completed');
        $this->makeRule(['is_blocking' => false, 'severity' => 'medium']);

        $this->actingAs($this->manager)->post(route('campaigns.store', $this->farm), $this->payload())
            ->assertSessionHas('warnings');

        $this->assertDatabaseHas('campaigns', ['name' => 'Tomate 2026-2']);
    }

    public function test_rotation_check_endpoint_returns_the_violations_as_json(): void
    {
        $this->makeCampaign('completed');
        $this->makeRule();

        $query = http_build_query(['production_unit_id' => $this->unit->id, 'crop_family' => 'Solanacées', 'start_date' => '2026-09-01']);

        $this->actingAs($this->manager)->getJson(route('campaigns.rotation-check', $this->farm).'?'.$query)
            ->assertOk()
            ->assertJsonPath('blocking', true)
            ->assertJsonCount(1, 'violations');
    }

    public function test_agent_cannot_use_the_rotation_check(): void
    {
        $query = http_build_query(['production_unit_id' => $this->unit->id, 'crop_family' => 'Solanacées', 'start_date' => '2026-09-01']);

        $this->actingAs($this->agent)->getJson(route('campaigns.rotation-check', $this->farm).'?'.$query)->assertForbidden();
    }

    public function test_manager_starts_a_planned_campaign(): void
    {
        $campaign = $this->makeCampaign('planned');

        $this->actingAs($this->manager)->post(route('campaigns.transition', [$this->farm, $campaign->id]), ['status' => 'in_progress'])
            ->assertSessionHas('success');

        $this->assertSame(CampaignStatus::InProgress, $campaign->fresh()->status);
    }

    public function test_an_invalid_transition_is_refused(): void
    {
        $campaign = $this->makeCampaign('cancelled');

        $this->actingAs($this->manager)->post(route('campaigns.transition', [$this->farm, $campaign->id]), ['status' => 'in_progress'])
            ->assertSessionHas('error');

        $this->assertSame(CampaignStatus::Cancelled, $campaign->fresh()->status);
    }

    public function test_completing_a_campaign_sets_the_end_date(): void
    {
        $campaign = $this->makeCampaign('in_progress');

        $this->actingAs($this->manager)->post(route('campaigns.transition', [$this->farm, $campaign->id]), ['status' => 'completed']);

        $campaign->refresh();
        $this->assertSame(CampaignStatus::Completed, $campaign->status);
        $this->assertSame(today()->toDateString(), $campaign->end_date->toDateString());
    }

    public function test_agent_cannot_change_a_campaign_status(): void
    {
        $campaign = $this->makeCampaign('planned');

        $this->actingAs($this->agent)->post(route('campaigns.transition', [$this->farm, $campaign->id]), ['status' => 'in_progress'])
            ->assertForbidden();

        $this->assertSame(CampaignStatus::Planned, $campaign->fresh()->status);
    }

    // RM01 : la campagne d'une autre exploitation n'existe pas pour moi
    public function test_campaign_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->makeCampaign('planned', $other);

        $this->actingAs($this->manager)->get(route('campaigns.show', [$this->farm, $foreign->id]))->assertNotFound();
    }

    // RM09 : le résultat financier n'est visible que du responsable
    public function test_financial_result_is_only_shown_to_the_manager(): void
    {
        $campaign = $this->makeCampaign('in_progress');

        $this->actingAs($this->manager)->get(route('campaigns.show', [$this->farm, $campaign->id]))
            ->assertOk()->assertSee('Résultat financier');
        $this->actingAs($this->agent)->get(route('campaigns.show', [$this->farm, $campaign->id]))
            ->assertOk()->assertDontSee('Résultat financier');
    }

    public function test_manager_creates_a_rotation_rule_and_it_is_audited(): void
    {
        $this->actingAs($this->manager)->post(route('rotation.store', $this->farm), [
            'previous_family' => 'Solanacées', 'next_family' => 'Solanacées',
            'minimum_interval_days' => 365, 'severity' => 'high', 'is_blocking' => '1',
        ]);

        $this->assertDatabaseHas('crop_rotation_rules', ['farm_id' => $this->farm->id, 'is_blocking' => 1, 'is_active' => 1]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rotation_rule.created', 'actor_user_id' => $this->manager->id]);
    }

    public function test_duplicate_rotation_rule_is_rejected(): void
    {
        $this->makeRule();

        $this->actingAs($this->manager)->post(route('rotation.store', $this->farm), [
            'previous_family' => 'Solanacées', 'next_family' => 'Solanacées',
            'minimum_interval_days' => 100, 'severity' => 'low',
        ])->assertSessionHasErrors('next_family');

        $this->assertDatabaseCount('crop_rotation_rules', 1);
    }

    public function test_agent_can_read_the_rules_but_not_create_one(): void
    {
        $this->makeRule();

        $this->actingAs($this->agent)->get(route('rotation.index', $this->farm))->assertOk()->assertSee('Solanacées');
        $this->actingAs($this->agent)->post(route('rotation.store', $this->farm), [
            'previous_family' => 'A', 'next_family' => 'B', 'minimum_interval_days' => 10, 'severity' => 'low',
        ])->assertForbidden();
    }

    public function test_deactivating_a_rule_lifts_the_restriction(): void
    {
        $this->makeCampaign('completed');
        $rule = $this->makeRule();

        $this->actingAs($this->manager)->post(route('rotation.toggle', [$this->farm, $rule->id]));
        $this->assertFalse($rule->fresh()->is_active);

        $this->actingAs($this->manager)->post(route('campaigns.store', $this->farm), $this->payload());
        $this->assertDatabaseHas('campaigns', ['name' => 'Tomate 2026-2']);
    }
}
