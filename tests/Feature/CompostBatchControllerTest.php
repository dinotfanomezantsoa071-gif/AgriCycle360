<?php

namespace Tests\Feature;

use App\Enums\CompostStatus;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\StockItem;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompostBatchControllerTest extends TestCase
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

    private function batch(bool $mature = true): CompostBatch
    {
        return $this->service->create(
            $this->farm, $this->agent, 'COM-'.uniqid(),
            now()->subDays(40), $mature ? now()->subDay() : now()->addDays(10), '75',
        );
    }

    private function toCheckBatch(): CompostBatch
    {
        $batch = $this->batch();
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

    public function test_members_can_list_the_batches(): void
    {
        $batch = $this->batch();

        $this->actingAs($this->agent)->get(route('compost.index', $this->farm))
            ->assertOk()->assertSee($batch->code);
    }

    public function test_an_outsider_cannot_open_the_list(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get(route('compost.index', $this->farm))->assertForbidden();
    }

    public function test_agent_can_create_a_batch_with_a_decimal_comma(): void
    {
        $response = $this->actingAs($this->agent)->post(route('compost.store', $this->farm), [
            'code' => 'COM-2026-900', 'start_date' => '2026-10-01', 'expected_maturity_date' => '2026-11-15',
            'produced_quantity' => '75,5',
            'components' => [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg', 'stock_item_id' => null]],
        ]);

        $batch = CompostBatch::where('code', 'COM-2026-900')->firstOrFail();
        $response->assertRedirect(route('compost.show', [$this->farm, $batch->id]));
        $this->assertSame('75.500', $batch->produced_quantity);
        $this->assertSame(CompostStatus::Maturing, $batch->status);
    }

    public function test_maturity_date_before_start_date_is_rejected(): void
    {
        $this->actingAs($this->agent)->post(route('compost.store', $this->farm), [
            'code' => 'COM-2026-901', 'start_date' => '2026-10-01', 'expected_maturity_date' => '2026-09-01',
            'produced_quantity' => '50',
            'components' => [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg']],
        ])->assertSessionHasErrors('expected_maturity_date');

        $this->assertDatabaseCount('compost_batches', 0);
    }

    // RM01 : on ne peut pas piocher dans le stock d'une autre exploitation
    public function test_stock_item_of_another_farm_is_rejected(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = StockItem::create([
            'farm_id' => $other->id, 'sku' => 'X-1', 'name' => 'Fumier', 'category' => 'organic_waste',
            'unit' => 'kg', 'current_quantity' => '100', 'minimum_threshold' => '0',
        ]);

        $this->actingAs($this->agent)->post(route('compost.store', $this->farm), [
            'code' => 'COM-2026-902', 'start_date' => '2026-10-01', 'expected_maturity_date' => '2026-11-15',
            'produced_quantity' => '50',
            'components' => [['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg', 'stock_item_id' => $foreign->id]],
        ])->assertSessionHasErrors('components.0.stock_item_id');

        $this->assertSame('100.000', $foreign->fresh()->current_quantity);
    }

    public function test_show_page_displays_the_decision_buttons_only_to_the_manager(): void
    {
        $batch = $this->toCheckBatch();

        $this->actingAs($this->manager)->get(route('compost.show', [$this->farm, $batch->id]))
            ->assertOk()->assertSee('Valider le lot');

        $this->actingAs($this->agent)->get(route('compost.show', [$this->farm, $batch->id]))
            ->assertOk()->assertDontSee('Valider le lot');
    }

    // RM03 : même en forçant la requête, l'agent ne valide pas
    public function test_agent_cannot_approve_even_by_forging_the_request(): void
    {
        $batch = $this->toCheckBatch();

        $this->actingAs($this->agent)->post(route('compost.approve', [$this->farm, $batch->id]))->assertForbidden();

        $this->assertSame(CompostStatus::ToCheck, $batch->fresh()->status);
    }

    public function test_manager_approves_and_the_quantity_enters_the_stock(): void
    {
        $batch = $this->toCheckBatch();

        $this->actingAs($this->manager)->post(route('compost.approve', [$this->farm, $batch->id]))
            ->assertRedirect(route('compost.show', [$this->farm, $batch->id]))
            ->assertSessionHas('success');

        $this->assertSame(CompostStatus::Approved, $batch->fresh()->status);
        $this->assertSame('75.000', $batch->fresh()->stockItem->current_quantity);
    }

    // RM01 : le lot d'une autre exploitation n'existe pas pour moi
    public function test_batch_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $otherUser = $this->member('agent', $other);
        $foreignBatch = $this->service->create($other, $otherUser, 'COM-B-1', now()->subDays(40), now()->subDay(), '50');

        $this->actingAs($this->manager)->get(route('compost.show', [$this->farm, $foreignBatch->id]))->assertNotFound();
    }

    public function test_using_more_than_available_shows_an_error_and_keeps_the_stock(): void
    {
        $batch = $this->readyBatch();

        $this->actingAs($this->agent)->post(route('compost.use', [$this->farm, $batch->id]), [
            'campaign_id' => $this->campaign()->id, 'quantity' => '100',
        ])->assertSessionHas('error');

        $this->assertSame('75.000', $batch->fresh()->stockItem->current_quantity);
    }

    public function test_agent_uses_compost_with_a_decimal_comma(): void
    {
        $batch = $this->readyBatch();

        $this->actingAs($this->agent)->post(route('compost.use', [$this->farm, $batch->id]), [
            'campaign_id' => $this->campaign()->id, 'quantity' => '20,5',
        ])->assertSessionHas('success');

        $this->assertSame('54.500', $batch->fresh()->stockItem->current_quantity);
    }

    public function test_agent_records_a_check_with_a_decimal_comma(): void
    {
        $batch = $this->batch(false);

        $this->actingAs($this->agent)->post(route('compost.checks.store', [$this->farm, $batch->id]), [
            'result' => 'continue', 'ph' => '7,2', 'temperature_c' => '55', 'humidity_pct' => '60',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('compost_checks', ['compost_batch_id' => $batch->id, 'ph' => '7.20']);
    }

    public function test_opening_a_batch_marks_its_notifications_as_read(): void
    {
        $batch = $this->toCheckBatch(); // le passage à "à contrôler" notifie le responsable
        $this->assertSame(1, $this->manager->unreadNotifications()->count());

        $this->actingAs($this->manager)->get(route('compost.show', [$this->farm, $batch->id]))->assertOk();

        $this->assertSame(0, $this->manager->fresh()->unreadNotifications()->count());
    }
}
