<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityModuleTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private ActivityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ActivityService::class);
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member($this->farm, 'manager');
        $this->agent = $this->member($this->farm, 'agent');
    }

    private function member(Farm $farm, string $role): User
    {
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    // Campagne qui a commencé il y a 60 jours
    private function campaign(?Farm $farm = null, string $status = 'in_progress', string $name = 'Tomate 2026'): Campaign
    {
        $farm ??= $this->farm;
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => $name, 'production_name' => 'Tomate',
            'start_date' => now()->subDays(60)->toDateString(), 'expected_end_date' => now()->addDays(30)->toDateString(),
            'status' => $status, 'created_by' => $this->manager->id,
        ]);
    }

    private function record(Campaign $campaign, string $type = 'Irrigation', string $cost = '0', ?User $by = null, int $daysAgo = 2): Activity
    {
        return $this->service->record($this->farm, $by ?? $this->manager, $campaign, $type, now()->subDays($daysAgo), 'Opération de test', $cost);
    }

    private function payload(Campaign $campaign, array $overrides = []): array
    {
        return array_merge([
            'campaign_id' => $campaign->id,
            'activity_type' => 'Irrigation',
            'activity_date' => now()->subDays(2)->format('Y-m-d\TH:i'),
            'description' => 'Arrosage de la parcelle',
        ], $overrides);
    }

    public function test_members_can_list_the_activities(): void
    {
        $this->record($this->campaign(), 'Irrigation');

        $this->actingAs($this->agent)->get(route('activities.index', $this->farm))->assertOk()->assertSee('Irrigation');
    }

    public function test_an_outsider_cannot_open_the_page_nor_record(): void
    {
        $campaign = $this->campaign();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get(route('activities.index', $this->farm))->assertForbidden();
        $this->actingAs($outsider)->post(route('activities.store', $this->farm), $this->payload($campaign))->assertForbidden();

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_an_agent_records_an_activity_without_cost(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm), $this->payload($campaign))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('activities', [
            'farm_id' => $this->farm->id, 'campaign_id' => $campaign->id,
            'performed_by' => $this->agent->id, 'activity_type' => 'Irrigation', 'cost' => '0.00',
        ]);
    }

    public function test_the_manager_records_an_activity_with_a_spaced_cost(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->manager)->post(route('activities.store', $this->farm), $this->payload($campaign, ['cost' => '15 000,50']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('activities', ['campaign_id' => $campaign->id, 'cost' => '15000.50']);
    }

    // RM09 : même en forçant la requête, l'agent ne saisit pas de coût
    public function test_an_agent_cannot_set_a_cost_even_by_forging_the_request(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm), $this->payload($campaign, ['cost' => '5000']))
            ->assertForbidden();

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_the_cost_is_only_visible_to_the_manager(): void
    {
        $this->record($this->campaign(), 'Irrigation', '5000');

        $this->actingAs($this->manager)->get(route('activities.index', $this->farm))->assertOk()->assertSee('Coût total');
        $this->actingAs($this->agent)->get(route('activities.index', $this->farm))->assertOk()->assertDontSee('Coût');
    }

    // RM10 : une campagne d'une autre exploitation est refusée
    public function test_a_campaign_of_another_farm_is_rejected(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->campaign($other, 'in_progress', 'Autre ferme');

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm), $this->payload($foreign))
            ->assertSessionHasErrors('campaign_id');

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_a_cancelled_campaign_is_refused(): void
    {
        $campaign = $this->campaign(null, 'cancelled');

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm), $this->payload($campaign))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_a_future_date_is_rejected(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm),
            $this->payload($campaign, ['activity_date' => now()->addDay()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('activity_date');

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_a_date_before_the_campaign_start_is_refused(): void
    {
        $campaign = $this->campaign(); // commencée il y a 60 jours

        $this->actingAs($this->agent)->post(route('activities.store', $this->farm),
            $this->payload($campaign, ['activity_date' => now()->subDays(90)->format('Y-m-d\TH:i')]))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_required_fields_are_enforced(): void
    {
        $this->actingAs($this->agent)->post(route('activities.store', $this->farm), [])
            ->assertSessionHasErrors(['campaign_id', 'activity_type', 'activity_date']);

        $this->assertDatabaseCount('activities', 0);
    }

    // RM01 : l'activité d'une autre exploitation n'est jamais listée
    public function test_another_farms_activities_are_never_listed(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $otherCampaign = $this->campaign($other, 'in_progress', 'Campagne voisine');
        Activity::create([
            'farm_id' => $other->id, 'campaign_id' => $otherCampaign->id, 'performed_by' => $this->manager->id,
            'activity_type' => 'Traitement secret', 'activity_date' => now()->subDay(), 'cost' => '0',
        ]);
        $this->record($this->campaign(), 'Fertilisation');

        $this->actingAs($this->manager)->get(route('activities.index', $this->farm))
            ->assertOk()
            ->assertSee('Fertilisation')
            ->assertDontSee('Traitement secret')
            ->assertDontSee('Campagne voisine');
    }

    public function test_filters_by_campaign_and_type(): void
    {
        $c1 = $this->campaign(null, 'in_progress', 'Campagne un');
        $c2 = $this->campaign(null, 'in_progress', 'Campagne deux');
        $this->record($c1, 'Irrigation', '3000');
        $this->record($c1, 'Fertilisation', '4000');
        $this->record($c2, 'Irrigation', '9000');

        $byCampaign = $this->service->listing($this->farm, $this->manager, ['campaign_id' => $c1->id]);
        $this->assertSame(2, $byCampaign['activities']->total());
        $this->assertSame('7000.00', $byCampaign['totalCost']);

        $byType = $this->service->listing($this->farm, $this->manager, ['type' => 'Irrigation']);
        $this->assertSame(2, $byType['activities']->total());
        $this->assertSame('12000.00', $byType['totalCost']);
    }

    public function test_the_total_cost_is_not_computed_for_an_agent(): void
    {
        $this->record($this->campaign(), 'Irrigation', '5000');

        $data = $this->service->listing($this->farm, $this->agent);

        $this->assertNull($data['totalCost']);
        $this->assertFalse($data['canSeeCost']);
    }

    public function test_the_creation_modal_is_rendered_for_members(): void
    {
        $this->actingAs($this->agent)->get(route('activities.index', $this->farm))->assertOk()->assertSee('Nouvelle activité');
    }

    public function test_an_invalid_period_is_refused(): void
    {
        $this->actingAs($this->manager)->get(route('activities.index', $this->farm).'?from=2026-11-30&to=2026-11-01')
            ->assertSessionHasErrors('to');
    }
}
