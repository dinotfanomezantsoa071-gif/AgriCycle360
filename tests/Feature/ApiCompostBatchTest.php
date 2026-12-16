<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiCompostBatchTest extends TestCase
{
    use RefreshDatabase;

    private CompostService $service;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CompostService::class);
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member('manager');
        $this->agent = $this->member('agent');
    }

    private function member(string $role, ?Farm $farm = null): User
    {
        $user = User::factory()->create();
        ($farm ?? $this->farm)->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    private function newBatch(bool $mature = true, array $components = []): CompostBatch
    {
        return $this->service->create(
            $this->farm, $this->agent, 'COM-'.uniqid(),
            now()->subDays(40), $mature ? now()->subDay() : now()->addDays(10), '75', $components,
        );
    }

    private function toCheckBatch(): CompostBatch
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);
        $this->service->recordCheck($batch, $this->agent, ['result' => 'accepted', 'ph' => '7']);

        return $batch;
    }

    private function readyBatch(): CompostBatch
    {
        return $this->service->approve($this->toCheckBatch(), $this->manager);
    }

    private function campaign(): Campaign
    {
        $unit = ProductionUnit::create([
            'farm_id' => $this->farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $this->farm->id, 'production_unit_id' => $unit->id, 'name' => 'Tomate',
            'production_name' => 'Tomate', 'start_date' => '2026-09-01',
            'expected_end_date' => '2026-12-15', 'created_by' => $this->manager->id,
        ]);
    }

    private function foreignBatch(): CompostBatch
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $otherUser = $this->member('agent', $other);

        return $this->service->create($other, $otherUser, 'COM-B-1', now()->subDays(40), now()->subDay(), '50');
    }

    public function test_token_login_returns_a_bearer_token_that_works(): void
    {
        $response = $this->postJson(route('api.v1.auth.token.store'), [
            'email' => $this->manager->email, 'password' => 'password', 'device_name' => 'phpunit',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'token_type']);

        $this->withToken($response->json('token'))
            ->getJson(route('api.v1.farms.index'))
            ->assertOk()
            ->assertJsonPath('data.0.role', 'manager');
    }

    public function test_wrong_password_is_refused(): void
    {
        $this->postJson(route('api.v1.auth.token.store'), [
            'email' => $this->manager->email, 'password' => 'mauvais',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_unauthenticated_request_gets_401(): void
    {
        $this->getJson(route('api.v1.farms.index'))->assertUnauthorized();
    }

    public function test_my_farms_lists_my_role(): void
    {
        Sanctum::actingAs($this->agent);

        $this->getJson(route('api.v1.farms.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.role', 'agent');
    }

    // RM01 : la liste ne contient que les lots de MON exploitation
    public function test_list_only_returns_the_batches_of_the_farm(): void
    {
        $mine = $this->newBatch();
        $this->foreignBatch();
        Sanctum::actingAs($this->agent);

        $this->getJson(route('api.v1.compost.index', $this->farm))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $mine->code);
    }

    public function test_outsider_gets_403_on_the_farm_endpoints(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.v1.compost.index', $this->farm))->assertForbidden();
    }

    public function test_batch_of_another_farm_returns_404(): void
    {
        $foreign = $this->foreignBatch();
        Sanctum::actingAs($this->agent);

        $this->getJson(route('api.v1.compost.show', [$this->farm, $foreign->id]))->assertNotFound();
    }

    public function test_show_returns_components_and_checks(): void
    {
        $batch = $this->newBatch(true, [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg']]);
        $this->service->recordCheck($batch, $this->agent, ['result' => 'continue', 'ph' => '7']);
        Sanctum::actingAs($this->agent);

        $this->getJson(route('api.v1.compost.show', [$this->farm, $batch->id]))
            ->assertOk()
            ->assertJsonPath('data.code', $batch->code)
            ->assertJsonCount(1, 'data.components')
            ->assertJsonCount(1, 'data.checks');
    }

    public function test_create_batch_returns_201(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson(route('api.v1.compost.store', $this->farm), [
            'code' => 'COM-API-1', 'start_date' => '2026-10-01', 'expected_maturity_date' => '2026-11-15',
            'produced_quantity' => '75,5',
            'components' => [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg']],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'maturing')
            ->assertJsonPath('data.produced_quantity', '75.500');
    }

    public function test_create_with_invalid_data_returns_422_with_errors(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson(route('api.v1.compost.store', $this->farm), [
            'code' => 'COM-API-2', 'start_date' => '2026-10-01', 'expected_maturity_date' => '2026-09-01',
            'produced_quantity' => '50',
            'components' => [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg']],
        ])->assertUnprocessable()->assertJsonValidationErrors('expected_maturity_date');
    }

    // RM03 : même par l'API, l'agent ne valide pas
    public function test_agent_cannot_approve_via_api(): void
    {
        $batch = $this->toCheckBatch();
        Sanctum::actingAs($this->agent);

        $this->postJson(route('api.v1.compost.approve', [$this->farm, $batch->id]))->assertForbidden();

        $this->assertSame('to_check', $batch->fresh()->status->value);
    }

    public function test_manager_approves_via_api(): void
    {
        $batch = $this->toCheckBatch();
        Sanctum::actingAs($this->manager);

        $this->postJson(route('api.v1.compost.approve', [$this->farm, $batch->id]))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.available_quantity', '75.000');
    }

    public function test_using_more_than_available_returns_422_with_a_message(): void
    {
        $batch = $this->readyBatch();
        Sanctum::actingAs($this->agent);

        $this->postJson(route('api.v1.compost.use', [$this->farm, $batch->id]), [
            'campaign_id' => $this->campaign()->id, 'quantity' => '100',
        ])->assertUnprocessable()->assertJsonStructure(['message']);

        $this->assertSame('75.000', $batch->fresh()->stockItem->current_quantity);
    }

    public function test_use_compost_returns_the_movement_and_the_remaining_quantity(): void
    {
        $batch = $this->readyBatch();
        Sanctum::actingAs($this->agent);

        $this->postJson(route('api.v1.compost.use', [$this->farm, $batch->id]), [
            'campaign_id' => $this->campaign()->id, 'quantity' => '20',
        ])->assertCreated()
            ->assertJsonPath('data.quantity', '20.000')
            ->assertJsonPath('remaining_quantity', '55.000');
    }
}
