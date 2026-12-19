<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeatherIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_farm_member_can_read_weather_summary_from_django(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/weather/summary/*' => Http::response([
                'current' => ['temperature_c' => 21],
                'forecast' => [],
                'air_quality' => null,
                'stale' => false,
            ]),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-ml-token');
        Sanctum::actingAs($user);

        $response = $this->getJson(route('api.v1.weather.summary', $farm));

        $response->assertOk();
        $response->assertJsonPath('current.temperature_c', 21);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/api/weather/summary/?farm_id='.$farm->id
            && $request->hasHeader('Authorization', 'Bearer test-ml-token'));
    }

    public function test_returns_403_when_non_member_reads_another_farms_weather(): void
    {
        $farm = Farm::create(['name' => 'Ferme privée', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create();

        Http::preventStrayRequests();
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.weather.summary', $farm))->assertForbidden();
    }

    public function test_returns_401_to_unauthenticated_user_reading_weather(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);

        Http::preventStrayRequests();

        $this->getJson(route('api.v1.weather.summary', $farm))->assertUnauthorized();
    }

    public function test_farm_manager_can_update_weather_coordinates(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/weather/locations/' => Http::response(['status' => 'saved']),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-ml-token');
        Sanctum::actingAs($user);

        $this->putJson(route('api.v1.weather.location.update', $farm), [
            'latitude' => -19.2,
            'longitude' => 47.4,
        ])->assertOk()->assertJsonPath('status', 'saved');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/api/weather/locations/'
            && $request['farm_id'] === $farm->id
            && $request['name'] === 'Antsirabe'
            && $request['latitude'] === -19.2
            && $request['longitude'] === 47.4);
    }

    public function test_returns_403_when_agent_updates_weather_coordinates(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        Http::preventStrayRequests();
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        Sanctum::actingAs($user);

        $this->putJson(route('api.v1.weather.location.update', $farm), [
            'latitude' => -19.2,
            'longitude' => 47.4,
        ])->assertForbidden();
    }

    public function test_returns_422_when_weather_coordinates_are_invalid(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        Sanctum::actingAs($user);

        $this->putJson(route('api.v1.weather.location.update', $farm), [
            'latitude' => 91,
            'longitude' => 47,
        ])->assertUnprocessable()->assertJsonValidationErrors('latitude');
    }

    public function test_returns_403_when_manager_triggers_weather_sync(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $manager = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($manager->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        Sanctum::actingAs($manager);

        $this->postJson(route('api.v1.weather.sync', $farm), ['data_type' => 'current'])->assertForbidden();
    }

    public function test_platform_admin_weather_sync_is_proxied_to_django(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $admin = User::factory()->create(['platform_role' => PlatformRole::PlatformAdmin->value]);
        $farm->users()->attach($admin->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/weather/sync/' => Http::response(['status' => 'synced', 'count' => 1]),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-ml-token');
        Sanctum::actingAs($admin);

        $response = $this->postJson(route('api.v1.weather.sync', $farm), ['data_type' => 'air_quality']);

        $response->assertOk();
        $response->assertJsonPath('status', 'synced');
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/api/weather/sync/'
            && $request['farm_id'] === $farm->id
            && $request['data_type'] === 'air_quality');
    }

    public function test_returns_429_when_openweather_rate_limit_is_reached(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $admin = User::factory()->create(['platform_role' => PlatformRole::PlatformAdmin->value]);
        $farm->users()->attach($admin->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/weather/sync/' => Http::response([
                'code' => 'OPENWEATHER_RATE_LIMITED',
                'upstream_status' => 429,
            ], 429),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-ml-token');
        Sanctum::actingAs($admin);

        $this->postJson(route('api.v1.weather.sync', $farm), ['data_type' => 'current'])->assertTooManyRequests();
    }

    public function test_weather_ml_context_requires_a_valid_period_and_proxies_it(): void
    {
        $farm = Farm::create(['name' => 'Ferme météo', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/weather/ml/context/*' => Http::response([
                'count' => 3,
                'forecast_records_included' => false,
                'active_yield_model_uses_weather_features' => false,
            ]),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');
        config()->set('ml.admin_token', 'test-ml-token');
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.weather.ml.context', [
            'farm' => $farm->id,
            'start_at' => '2026-12-01T00:00:00Z',
            'end_at' => '2026-12-10T00:00:00Z',
        ]))->assertOk()->assertJsonPath('forecast_records_included', false);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/weather/ml/context/?')
            && str_contains($request->url(), 'farm_id='.$farm->id)
            && str_contains($request->url(), 'start_at=2026-12-01'));
    }
}
