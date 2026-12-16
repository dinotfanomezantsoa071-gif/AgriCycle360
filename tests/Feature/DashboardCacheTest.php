<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\CompostService;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DashboardCacheTest extends TestCase
{
    use RefreshDatabase;

    private DashboardService $service;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Notification::fake();
        $this->service = app(DashboardService::class);
        $this->farm = $this->makeFarm('Ferme A');
    }

    private function makeFarm(string $name): Farm
    {
        return Farm::create(['name' => $name, 'location' => 'Tana', 'farm_type' => 'mixed']);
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

    public function test_stats_are_served_from_the_cache_until_a_model_changes(): void
    {
        $this->assertSame(0, $this->service->stats($this->farm)['units']);
        $this->assertTrue(Cache::has(DashboardService::key($this->farm->id, 'stats')));

        // Insertion directe en base (sans passer par le modèle) : le cache ne doit pas bouger
        DB::table('production_units')->insert([
            'farm_id' => $this->farm->id, 'code' => 'RAW', 'name' => 'Brut', 'unit_type' => 'plot',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(0, $this->service->stats($this->farm)['units']);

        // Une création par le modèle invalide le cache : les deux unités apparaissent
        $this->makeUnit($this->farm);
        $this->assertFalse(Cache::has(DashboardService::key($this->farm->id, 'stats')));
        $this->assertSame(2, $this->service->stats($this->farm)['units']);
    }

    public function test_cache_is_isolated_per_farm(): void
    {
        $other = $this->makeFarm('Ferme B');
        $this->makeUnit($this->farm);

        $this->assertSame(1, $this->service->stats($this->farm)['units']);
        $this->assertSame(0, $this->service->stats($other)['units']);

        // Modifier la ferme B ne vide pas le cache de la ferme A
        $this->makeUnit($other);
        $this->assertTrue(Cache::has(DashboardService::key($this->farm->id, 'stats')));
        $this->assertSame(1, $this->service->stats($other)['units']);
    }

    public function test_approving_a_batch_refreshes_the_statistics(): void
    {
        $compost = app(CompostService::class);
        $agent = $this->member($this->farm, 'agent');
        $manager = $this->member($this->farm, 'manager');

        $batch = $compost->create($this->farm, $agent, 'COM-C-1', now()->subDays(40), now()->subDay(), '75');
        $compost->markAsToCheck($batch);
        $compost->recordCheck($batch, $agent, ['result' => 'accepted', 'ph' => '7']);

        $before = $this->service->stats($this->farm);
        $this->assertSame(1, $before['to_check']);
        $this->assertSame(0.0, (float) $before['compost_available']);

        $compost->approve($batch, $manager);

        $after = $this->service->stats($this->farm);
        $this->assertSame(0, $after['to_check']);
        $this->assertSame(75.0, (float) $after['compost_available']);
        $this->assertSame(1, $this->service->pipeline($this->farm)['approved']);
    }

    // RM09 : les finances en cache ne sont jamais affichées à un agent
    public function test_finance_block_is_only_shown_to_the_manager(): void
    {
        $manager = $this->member($this->farm, 'manager');
        $agent = $this->member($this->farm, 'agent');

        $this->actingAs($manager)->get(route('farms.dashboard', $this->farm))->assertOk()->assertSee('Marge');
        $this->actingAs($agent)->get(route('farms.dashboard', $this->farm))->assertOk()->assertDontSee('Marge');
    }
}
