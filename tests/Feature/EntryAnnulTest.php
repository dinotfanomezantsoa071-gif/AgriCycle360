<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\HarvestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntryAnnulTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member($this->farm, 'manager');
        $this->agent = $this->member($this->farm, 'agent');
        $this->campaign = $this->makeCampaign($this->farm);
    }

    private function member(Farm $farm, string $role): User
    {
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    // Campagne qui a commencé il y a 60 jours
    private function makeCampaign(Farm $farm, string $name = 'Tomate 2026'): Campaign
    {
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => $name, 'production_name' => 'Tomate',
            'start_date' => now()->subDays(60)->toDateString(), 'expected_end_date' => now()->addDays(30)->toDateString(),
            'status' => 'in_progress', 'created_by' => $this->manager->id,
        ]);
    }

    private function activity(string $type = 'Irrigation', string $cost = '0'): Activity
    {
        return app(ActivityService::class)->record($this->farm, $this->manager, $this->campaign, $type, now()->subDays(2), 'Test', $cost);
    }

    private function harvest(string $product = 'Tomates', string $qty = '150', string $unit = 'kg'): ProductionOutput
    {
        return app(HarvestService::class)->record($this->farm, $this->agent, $this->campaign, $product, $qty, $unit, now()->subDays(3));
    }

    // ---------- Activités ----------

    public function test_manager_annuls_an_activity_which_stays_in_the_database_with_its_reason(): void
    {
        $a = $this->activity('Irrigation', '5000');

        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => 'Doublon de saisie'])
            ->assertSessionHas('success');

        $a->refresh();
        $this->assertNotNull($a->annulled_at);
        $this->assertSame($this->manager->id, $a->annulled_by);
        $this->assertSame('Doublon de saisie', $a->annul_reason);
        $this->assertDatabaseHas('activities', ['id' => $a->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'activity.annulled', 'entity_id' => (string) $a->id, 'actor_user_id' => $this->manager->id,
        ]);
    }

    public function test_an_agent_cannot_annul_an_activity(): void
    {
        $a = $this->activity();

        $this->actingAs($this->agent)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => 'Erreur'])->assertForbidden();

        $this->assertNull($a->fresh()->annulled_at);
    }

    public function test_annulling_an_activity_requires_a_reason(): void
    {
        $a = $this->activity();

        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertNull($a->fresh()->annulled_at);
    }

    public function test_an_activity_cannot_be_annulled_twice(): void
    {
        $a = $this->activity();
        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => 'Erreur']);

        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => 'Encore'])
            ->assertSessionHas('error');

        $this->assertSame('Erreur', $a->fresh()->annul_reason);
    }

    // RM01 : l'activité d'une autre exploitation n'existe pas pour moi
    public function test_an_activity_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = Activity::create([
            'farm_id' => $other->id, 'campaign_id' => $this->makeCampaign($other)->id, 'performed_by' => $this->manager->id,
            'activity_type' => 'Autre', 'activity_date' => now()->subDay(), 'cost' => '0',
        ]);

        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $foreign->id]), ['reason' => 'Test'])->assertNotFound();

        $this->assertNull($foreign->fresh()->annulled_at);
    }

    public function test_an_annulled_activity_no_longer_counts_in_the_totals(): void
    {
        $service = app(ActivityService::class);
        $a = $this->activity('Irrigation', '3000');
        $this->activity('Fertilisation', '4000');
        $service->annul($a, $this->manager, 'Doublon');

        $data = $service->listing($this->farm, $this->manager);

        $this->assertSame('4000.00', $data['totalCost']);
        $this->assertSame(1, $data['validCount']);
        $this->assertSame(1, $data['annulledCount']);
        $this->assertSame(2, $data['activities']->total()); // la ligne annulée reste visible
    }

    public function test_an_annulled_activity_is_marked_on_the_page(): void
    {
        $a = $this->activity('Irrigation');
        $this->actingAs($this->manager)->post(route('activities.annul', [$this->farm, $a->id]), ['reason' => 'Doublon de saisie']);

        $this->actingAs($this->manager)->get(route('activities.index', $this->farm))
            ->assertOk()
            ->assertSee('Annulée')
            ->assertSee('Doublon de saisie');
    }

    // ---------- Récoltes ----------

    public function test_manager_annuls_a_harvest_which_stays_in_the_database_with_its_reason(): void
    {
        $h = $this->harvest('Tomates', '150');

        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => 'Quantité saisie deux fois'])
            ->assertSessionHas('success');

        $h->refresh();
        $this->assertNotNull($h->annulled_at);
        $this->assertSame($this->manager->id, $h->annulled_by);
        $this->assertSame('Quantité saisie deux fois', $h->annul_reason);
        $this->assertDatabaseHas('production_outputs', ['id' => $h->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'harvest.annulled', 'entity_id' => (string) $h->id, 'actor_user_id' => $this->manager->id,
        ]);
    }

    public function test_an_agent_cannot_annul_a_harvest(): void
    {
        $h = $this->harvest();

        $this->actingAs($this->agent)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => 'Erreur'])->assertForbidden();

        $this->assertNull($h->fresh()->annulled_at);
    }

    public function test_annulling_a_harvest_requires_a_reason(): void
    {
        $h = $this->harvest();

        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => ' '])
            ->assertSessionHasErrors('reason');

        $this->assertNull($h->fresh()->annulled_at);
    }

    public function test_a_harvest_cannot_be_annulled_twice(): void
    {
        $h = $this->harvest();
        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => 'Erreur']);

        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => 'Encore'])
            ->assertSessionHas('error');

        $this->assertSame('Erreur', $h->fresh()->annul_reason);
    }

    // RM01 : la récolte d'une autre exploitation n'existe pas pour moi
    public function test_a_harvest_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = ProductionOutput::create([
            'farm_id' => $other->id, 'campaign_id' => $this->makeCampaign($other)->id, 'recorded_by' => $this->manager->id,
            'product_name' => 'Autre', 'quantity' => '9', 'unit' => 'kg', 'produced_at' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $foreign->id]), ['reason' => 'Test'])->assertNotFound();

        $this->assertNull($foreign->fresh()->annulled_at);
    }

    public function test_an_annulled_harvest_no_longer_counts_in_the_totals(): void
    {
        $service = app(HarvestService::class);
        $h = $this->harvest('Tomates', '150');
        $this->harvest('Tomates', '50');
        $service->annul($h, $this->manager, 'Doublon');

        $data = $service->listing($this->farm, $this->manager);

        $this->assertSame('50.000', $data['totals']->first()['total']);
        $this->assertSame(1, $data['totals']->first()['entries']);
        $this->assertSame(1, $data['validCount']);
        $this->assertSame(1, $data['annulledCount']);
        $this->assertSame(2, $data['outputs']->total()); // la ligne annulée reste visible
    }

    public function test_an_annulled_harvest_is_marked_on_the_page(): void
    {
        $h = $this->harvest('Tomates');
        $this->actingAs($this->manager)->post(route('harvests.annul', [$this->farm, $h->id]), ['reason' => 'Saisie en double']);

        $this->actingAs($this->manager)->get(route('harvests.index', $this->farm))
            ->assertOk()
            ->assertSee('Annulée')
            ->assertSee('Saisie en double');
    }

    // ---------- Fiche d'une campagne ----------

    public function test_annulled_entries_are_left_out_of_the_campaign_page(): void
    {
        $gone = $this->activity('Traitement fantome');
        $this->activity('Fertilisation visible');
        $goneHarvest = $this->harvest('Produit fantome');
        $this->harvest('Salades visibles', '80');
        app(ActivityService::class)->annul($gone, $this->manager, 'Erreur');
        app(HarvestService::class)->annul($goneHarvest, $this->manager, 'Erreur');

        $this->actingAs($this->manager)->get(route('campaigns.show', [$this->farm, $this->campaign->id]))
            ->assertOk()
            ->assertSee('Fertilisation visible')
            ->assertSee('Salades visibles')
            ->assertDontSee('Traitement fantome')
            ->assertDontSee('Produit fantome');
    }
}
