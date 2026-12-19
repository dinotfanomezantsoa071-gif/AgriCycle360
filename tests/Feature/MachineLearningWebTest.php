<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MachineLearningWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_open_ml_page(): void
    {
        $farm = Farm::create(['name' => 'Ferme ML', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/models/status/' => Http::response(['status' => 'ready', 'count' => 7, 'models' => []]),
            'http://127.0.0.1:8002/api/weather/summary/*' => Http::response([
                'location' => ['name' => 'Tana', 'latitude' => '-18.9', 'longitude' => '47.5'],
                'current' => ['temperature_c' => 22, 'humidity_pct' => 70],
                'forecast' => [],
                'air_quality' => null,
                'ml_context' => ['observed_records_available' => 4],
                'enabled' => true,
                'stale' => true,
                'last_updated_at' => '2026-12-16T10:00:00Z',
            ]),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');

        $this->actingAs($user)
            ->get(route('ml.index', $farm))
            ->assertOk()
            ->assertSee('Dinot Machine')
            ->assertSee('Météo de l’exploitation')
            ->assertSee('Données anciennes')
            ->assertSee('22 °C');
    }

    public function test_agent_cannot_trigger_training(): void
    {
        $farm = Farm::create(['name' => 'Ferme ML', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        $this->actingAs($user)
            ->post(route('ml.train', $farm), ['mode' => 'synthetic'])
            ->assertForbidden();
    }

    public function test_manager_can_record_a_compost_prediction(): void
    {
        $farm = Farm::create(['name' => 'Ferme ML', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create(['platform_role' => PlatformRole::User->value]);
        $farm->users()->attach($user->id, ['role' => 'manager', 'status' => 'active']);

        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8002/api/predictions/compost/quality/' => Http::response([
                'prediction' => 'high',
                'model' => 'compost_quality',
                'version' => 1,
                'training_source' => 'synthetic',
            ]),
        ]);
        config()->set('ml.base_url', 'http://127.0.0.1:8002');

        $response = $this->actingAs($user)->post(route('ml.compost', $farm), [
            'temperature_c' => 55,
            'humidity_pct' => 60,
            'ph' => 7,
            'duration_days' => 45,
            'material_type' => 'mixed',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('ml_predictions', [
            'farm_id' => $farm->id,
            'user_id' => $user->id,
            'prediction_type' => 'compost_quality',
            'model_name' => 'compost_quality',
            'model_version' => 1,
        ]);
    }
}
