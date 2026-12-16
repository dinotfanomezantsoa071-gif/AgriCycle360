<?php

namespace Tests\Feature;

use App\Enums\CompostStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\StockItem;
use App\Models\User;
use App\Services\CompostService;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompostServiceTest extends TestCase
{
    use RefreshDatabase;

    private CompostService $service;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CompostService(new StockService);
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member('manager');
        $this->agent = $this->member('agent');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->farm->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    private function newBatch(bool $mature = true, array $components = []): CompostBatch
    {
        return $this->service->create(
            $this->farm, $this->agent, 'COM-'.uniqid(),
            now()->subDays(40), $mature ? now()->subDay() : now()->addDays(10),
            '75', $components,
        );
    }

    private function check(CompostBatch $batch): void
    {
        $this->service->recordCheck($batch, $this->agent, [
            'result' => 'accepted', 'temperature_c' => '30', 'humidity_pct' => '45', 'ph' => '7.2',
        ]);
    }

    // Lot validé, mûr, avec 75 kg en stock
    private function readyBatch(): CompostBatch
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);
        $this->check($batch);

        return $this->service->approve($batch, $this->manager);
    }

    private function campaign(?Farm $farm = null): Campaign
    {
        $farm ??= $this->farm;
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => 'Tomate',
            'production_name' => 'Tomate', 'start_date' => '2026-09-01',
            'expected_end_date' => '2026-12-15', 'created_by' => $this->manager->id,
        ]);
    }

    public function test_creating_a_batch_creates_stock_item_and_components(): void
    {
        $batch = $this->newBatch(true, [
            ['material_name' => 'Fumier', 'quantity' => '40', 'unit' => 'kg'],
            ['material_name' => 'Feuilles', 'quantity' => '25', 'unit' => 'kg'],
        ]);

        $this->assertSame(CompostStatus::Maturing, $batch->status);
        $this->assertSame('0.000', $batch->stockItem->current_quantity);
        $this->assertCount(2, $batch->components);
    }

    public function test_components_taken_from_stock_are_consumed(): void
    {
        $waste = StockItem::create([
            'farm_id' => $this->farm->id, 'sku' => 'FUM-1', 'name' => 'Fumier',
            'category' => 'organic_waste', 'unit' => 'kg', 'current_quantity' => '100', 'minimum_threshold' => '0',
        ]);

        $batch = $this->newBatch(true, [
            ['material_name' => 'Fumier', 'quantity' => '30', 'unit' => 'kg', 'stock_item_id' => $waste->id],
        ]);

        $this->assertSame('70.000', $waste->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'stock_item_id' => $waste->id, 'compost_batch_id' => $batch->id, 'direction' => 'out',
        ]);
    }

    public function test_batch_is_not_to_check_before_maturity_date(): void
    {
        $batch = $this->newBatch(false);

        $this->assertFalse($this->service->markAsToCheck($batch));
        $this->assertSame(CompostStatus::Maturing, $batch->fresh()->status);
    }

    public function test_batch_becomes_to_check_when_maturity_date_is_reached(): void
    {
        $batch = $this->newBatch(true);

        $this->assertTrue($this->service->markAsToCheck($batch));
        $this->assertSame(CompostStatus::ToCheck, $batch->fresh()->status);
    }

    // RM03 : un agent ne valide pas
    public function test_agent_cannot_approve_a_batch(): void
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);
        $this->check($batch);

        try {
            $this->service->approve($batch, $this->agent);
            $this->fail('AuthorizationException attendue.');
        } catch (AuthorizationException $e) {
            // attendu
        }

        $this->assertSame(CompostStatus::ToCheck, $batch->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cannot_approve_without_a_check(): void
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);

        $this->expectException(BusinessRuleException::class);
        $this->service->approve($batch, $this->manager);
    }

    // RM02 : pas de validation avant maturation
    public function test_cannot_approve_before_maturity(): void
    {
        $batch = $this->newBatch(false);
        $this->check($batch);

        $this->expectException(BusinessRuleException::class);
        $this->service->approve($batch, $this->manager);
    }

    public function test_manager_approval_puts_produced_quantity_in_stock(): void
    {
        $batch = $this->readyBatch();

        $this->assertSame(CompostStatus::Approved, $batch->status);
        $this->assertSame($this->manager->id, $batch->approved_by);
        $this->assertSame('75.000', $batch->stockItem->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'compost_batch_id' => $batch->id, 'movement_type' => 'entry', 'direction' => 'in',
        ]);
    }

    public function test_cannot_use_a_batch_that_is_not_approved(): void
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);

        try {
            $this->service->useCompost($batch, $this->campaign(), '10', $this->agent);
            $this->fail('BusinessRuleException attendue.');
        } catch (BusinessRuleException $e) {
            // attendu
        }

        $this->assertSame('0.000', $batch->stockItem->fresh()->current_quantity);
    }

    // RM06 : l'utilisation est liée à une campagne
    public function test_using_compost_decreases_stock_and_links_campaign(): void
    {
        $batch = $this->readyBatch();
        $campaign = $this->campaign();

        $this->service->useCompost($batch, $campaign, '20', $this->agent);

        $this->assertSame('55.000', $batch->stockItem->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'compost_batch_id' => $batch->id, 'campaign_id' => $campaign->id,
            'movement_type' => 'consumption', 'quantity' => '20.000',
        ]);
    }

    public function test_cannot_use_more_than_available(): void
    {
        $batch = $this->readyBatch();

        $this->expectException(InsufficientStockException::class);
        $this->service->useCompost($batch, $this->campaign(), '100', $this->agent);
    }

    public function test_using_everything_marks_the_batch_as_depleted(): void
    {
        $batch = $this->readyBatch();

        $this->service->useCompost($batch, $this->campaign(), '75', $this->agent);

        $this->assertSame(CompostStatus::Depleted, $batch->fresh()->status);
    }

    public function test_campaign_from_another_farm_is_refused(): void
    {
        $batch = $this->readyBatch();
        $otherFarm = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);

        $this->expectException(BusinessRuleException::class);
        $this->service->useCompost($batch, $this->campaign($otherFarm), '10', $this->agent);
    }

    // RM01 + RM09 : quelqu'un d'une autre exploitation ne peut rien faire
    public function test_outsider_cannot_use_the_batch(): void
    {
        $batch = $this->readyBatch();
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->service->useCompost($batch, $this->campaign(), '10', $outsider);
    }

    public function test_rejection_with_new_date_continues_maturation(): void
    {
        $batch = $this->newBatch();
        $this->service->markAsToCheck($batch);

        $this->service->reject($batch, $this->manager, now()->addDays(7));

        $this->assertSame(CompostStatus::Maturing, $batch->fresh()->status);
    }
}
