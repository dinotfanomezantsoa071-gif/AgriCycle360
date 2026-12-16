<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MachineLearningIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ml_status_is_proxied_for_an_authenticated_user(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/models/status/' => Http::response([
                'status' => 'ok',
                'active_models' => [],
            ]),
        ]);

        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-token');
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('api.v1.ml.status'));

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/api/models/status/');
    }

    public function test_ml_status_returns_upstream_failure_status(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/models/status/' => Http::response(['detail' => 'Service unavailable'], 503),
        ]);

        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-token');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.v1.ml.status'))->assertServiceUnavailable();
    }

    public function test_ml_training_maps_laravel_mode_to_service_source(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/training/start/' => Http::response(['status' => 'started'], 200),
        ]);

        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-token');
        Sanctum::actingAs(User::factory()->create(['platform_role' => PlatformRole::PlatformAdmin->value]));

        $response = $this->postJson(route('api.v1.ml.training.start'), ['mode' => 'synthetic']);

        $response->assertAccepted();
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/api/training/start/'
            && $request['source'] === 'synthetic'
            && ! isset($request['mode']));
    }

    public function test_ml_export_requires_the_service_token(): void
    {
        $farm = Farm::create(['name' => 'Ferme test', 'location' => 'Tana', 'farm_type' => 'crop']);
        config()->set('ml.service_token', 'shared-secret');

        $response = $this->postJson(route('api.v1.ml.export'), [
            'domain' => 'farms',
            'farm_id' => $farm->id,
        ]);

        $response->assertUnauthorized();
        $response->assertJsonPath('error', 'UNAUTHORIZED_SERVICE');
    }

    public function test_ml_export_returns_a_validated_farm_payload(): void
    {
        $farm = Farm::create(['name' => 'Ferme test', 'location' => 'Tana', 'farm_type' => 'crop']);
        config()->set('ml.service_token', 'shared-secret');

        $response = $this->withHeader('X-ML-Service-Token', 'shared-secret')
            ->postJson(route('api.v1.ml.export'), [
                'domain' => 'farms',
                'farm_id' => $farm->id,
            ]);

        $response->assertOk();
        $response->assertJsonPath('source', 'laravel');
        $response->assertJsonPath('domain', 'farms');
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.resource_score', null);
        $response->assertJsonPath('data.0.activity_score', null);
    }

    public function test_ml_export_accepts_compost_maturation_domain(): void
    {
        $farm = Farm::create(['name' => 'Ferme test', 'location' => 'Tana', 'farm_type' => 'crop']);
        config()->set('ml.service_token', 'shared-secret');

        $this->withHeader('X-ML-Service-Token', 'shared-secret')
            ->postJson(route('api.v1.ml.export'), [
                'domain' => 'compost_maturation',
                'farm_id' => $farm->id,
            ])
            ->assertOk()
            ->assertJsonPath('domain', 'compost_maturation')
            ->assertJsonCount(0, 'data');
    }

    public function test_ml_export_accepts_waste_domain_without_existing_components(): void
    {
        $farm = Farm::create(['name' => 'Ferme test', 'location' => 'Tana', 'farm_type' => 'crop']);
        config()->set('ml.service_token', 'shared-secret');

        $this->withHeader('X-ML-Service-Token', 'shared-secret')
            ->postJson(route('api.v1.ml.export'), [
                'domain' => 'waste',
                'farm_id' => $farm->id,
            ])
            ->assertOk()
            ->assertJsonPath('domain', 'waste')
            ->assertJsonCount(0, 'data');
    }

    public function test_ml_export_maps_compost_components_to_waste_features(): void
    {
        $farm = Farm::create(['name' => 'Ferme test', 'location' => 'Tana', 'farm_type' => 'crop']);
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);
        $stock = StockItem::create([
            'farm_id' => $farm->id,
            'sku' => 'ORG-1',
            'name' => 'Feuilles mortes',
            'category' => 'organic_waste',
            'unit' => 'kg',
            'current_quantity' => '50',
            'minimum_threshold' => '0',
        ]);
        app(CompostService::class)->create(
            $farm,
            $user,
            'LOT-1',
            now()->subDays(20),
            now()->addDays(10),
            '20',
            [['material_name' => 'Feuilles mortes', 'quantity' => '12.5', 'unit' => 'kg', 'stock_item_id' => $stock->id]],
        );
        config()->set('ml.service_token', 'shared-secret');

        $this->withHeader('X-ML-Service-Token', 'shared-secret')
            ->postJson(route('api.v1.ml.export'), [
                'domain' => 'waste',
                'farm_id' => $farm->id,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.waste_type', 'Feuilles mortes')
            ->assertJsonPath('data.0.quantity_kg', 12.5)
            ->assertJsonPath('data.0.humidity_pct', null)
            ->assertJsonPath('data.0.origin', 'organic_waste');
    }
}
