<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\HarvestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HarvestModuleTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private HarvestService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(HarvestService::class);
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

    private function record(Campaign $campaign, string $product = 'Tomates', string $quantity = '150', string $unit = 'kg', ?User $by = null)
    {
        return $this->service->record($this->farm, $by ?? $this->agent, $campaign, $product, $quantity, $unit, now()->subDays(3));
    }

    private function payload(Campaign $campaign, array $overrides = []): array
    {
        return array_merge([
            'campaign_id' => $campaign->id, 'product_name' => 'Tomates', 'quantity' => '150', 'unit' => 'kg',
            'produced_at' => now()->subDays(3)->toDateString(),
        ], $overrides);
    }

    public function test_members_can_list_the_harvests(): void
    {
        $this->record($this->campaign(), 'Tomates');

        $this->actingAs($this->manager)->get(route('harvests.index', $this->farm))->assertOk()->assertSee('Tomates');
        $this->actingAs($this->agent)->get(route('harvests.index', $this->farm))->assertOk()->assertSee('Tomates');
    }

    public function test_an_outsider_cannot_open_the_page_nor_record(): void
    {
        $campaign = $this->campaign();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get(route('harvests.index', $this->farm))->assertForbidden();
        $this->actingAs($outsider)->post(route('harvests.store', $this->farm), $this->payload($campaign))->assertForbidden();

        $this->assertDatabaseCount('production_outputs', 0);
    }

    public function test_an_agent_records_a_harvest_with_a_decimal_comma(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->agent)->post(route('harvests.store', $this->farm), $this->payload($campaign, ['quantity' => '150,5']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('production_outputs', [
            'farm_id' => $this->farm->id, 'campaign_id' => $campaign->id, 'recorded_by' => $this->agent->id,
            'product_name' => 'Tomates', 'quantity' => '150.500', 'unit' => 'kg',
        ]);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $campaign = $this->campaign();
        $post = fn (array $o) => $this->actingAs($this->agent)->post(route('harvests.store', $this->farm), $this->payload($campaign, $o));

        $post(['quantity' => '0'])->assertSessionHasErrors('quantity');
        $post(['quantity' => 'abc'])->assertSessionHasErrors('quantity');
        $post(['quantity' => '1,2345'])->assertSessionHasErrors('quantity');
        $post(['unit' => ''])->assertSessionHasErrors('unit');
        $post(['product_name' => ''])->assertSessionHasErrors('product_name');
        $post(['produced_at' => now()->addDay()->toDateString()])->assertSessionHasErrors('produced_at');

        $this->assertDatabaseCount('production_outputs', 0);
    }

    // RM10 : une campagne d'une autre exploitation est refusée
    public function test_a_campaign_of_another_farm_is_rejected(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->campaign($other, 'in_progress', 'Autre ferme');

        $this->actingAs($this->agent)->post(route('harvests.store', $this->farm), $this->payload($foreign))
            ->assertSessionHasErrors('campaign_id');

        $this->assertDatabaseCount('production_outputs', 0);
    }

    public function test_a_cancelled_campaign_is_refused(): void
    {
        $campaign = $this->campaign(null, 'cancelled');

        $this->actingAs($this->agent)->post(route('harvests.store', $this->farm), $this->payload($campaign))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('production_outputs', 0);
    }

    public function test_a_date_before_the_campaign_start_is_refused(): void
    {
        $campaign = $this->campaign(); // commencée il y a 60 jours

        $this->actingAs($this->agent)->post(route('harvests.store', $this->farm),
            $this->payload($campaign, ['produced_at' => now()->subDays(90)->toDateString()]))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('production_outputs', 0);
    }

    // Une quantité en kg et une quantité en caisses ne s'additionnent jamais
    public function test_totals_are_grouped_by_product_and_unit(): void
    {
        $campaign = $this->campaign();
        $this->record($campaign, 'Tomates', '150', 'kg');
        $this->record($campaign, 'Tomates', '50.5', 'kg');
        $this->record($campaign, 'Tomates', '3', 'caisses');
        $this->record($campaign, 'Oeufs', '1250', 'pièces');

        $totals = $this->service->listing($this->farm, $this->agent)['totals'];
        $find = fn (string $product, string $unit) => $totals->first(fn ($t) => $t['product'] === $product && $t['unit'] === $unit);

        $this->assertCount(3, $totals);
        $this->assertSame('200.500', $find('Tomates', 'kg')['total']);
        $this->assertSame(2, $find('Tomates', 'kg')['entries']);
        $this->assertSame('3.000', $find('Tomates', 'caisses')['total']);
        $this->assertSame('1250.000', $find('Oeufs', 'pièces')['total']);
    }

    public function test_filters_by_campaign(): void
    {
        $c1 = $this->campaign(null, 'in_progress', 'Campagne un');
        $c2 = $this->campaign(null, 'in_progress', 'Campagne deux');
        $this->record($c1, 'Tomates', '150');
        $this->record($c2, 'Salades', '80');

        $data = $this->service->listing($this->farm, $this->manager, ['campaign_id' => $c1->id]);

        $this->assertSame(1, $data['outputs']->total());
        $this->assertSame(['Tomates'], $data['totals']->pluck('product')->all());
    }

    public function test_filters_by_product(): void
    {
        $campaign = $this->campaign();
        $this->record($campaign, 'Tomates', '150');
        $this->record($campaign, 'Salades', '80');

        $data = $this->service->listing($this->farm, $this->manager, ['product' => 'Salades']);

        $this->assertSame(['Salades'], $data['outputs']->pluck('product_name')->all());
    }

    // RM01 : la production d'une autre exploitation n'est jamais listée
    public function test_another_farms_harvests_are_never_listed(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $otherCampaign = $this->campaign($other, 'in_progress', 'Campagne voisine');
        ProductionOutput::create([
            'farm_id' => $other->id, 'campaign_id' => $otherCampaign->id, 'recorded_by' => $this->manager->id,
            'product_name' => 'Vanille secrète', 'quantity' => '9', 'unit' => 'kg', 'produced_at' => now()->subDay()->toDateString(),
        ]);
        $this->record($this->campaign(), 'Salades', '80');

        $this->actingAs($this->manager)->get(route('harvests.index', $this->farm))
            ->assertOk()
            ->assertSee('Salades')
            ->assertDontSee('Vanille secrète')
            ->assertDontSee('Campagne voisine');
    }

    public function test_the_creation_modal_is_rendered_for_members(): void
    {
        $this->actingAs($this->agent)->get(route('harvests.index', $this->farm))->assertOk()->assertSee('Nouvelle récolte');
    }

    public function test_an_invalid_period_is_refused(): void
    {
        $this->actingAs($this->manager)->get(route('harvests.index', $this->farm).'?from=2026-11-30&to=2026-11-01')
            ->assertSessionHasErrors('to');
    }
}
