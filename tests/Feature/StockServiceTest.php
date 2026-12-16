<?php

namespace Tests\Feature;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\StockItem;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new StockService;
        $this->user = User::factory()->create();
    }

    private function makeFarm(): Farm
    {
        return Farm::create(['name' => 'Ferme '.uniqid(), 'location' => 'Tana', 'farm_type' => 'mixed']);
    }

    private function makeItem(Farm $farm, string $quantity = '0'): StockItem
    {
        return StockItem::create([
            'farm_id' => $farm->id, 'sku' => 'S'.uniqid(), 'name' => 'Compost',
            'category' => 'compost', 'unit' => 'kg',
            'current_quantity' => $quantity, 'minimum_threshold' => '10',
        ]);
    }

    private function makeCampaign(Farm $farm): Campaign
    {
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => 'Tomate',
            'production_name' => 'Tomate', 'start_date' => '2026-09-01',
            'expected_end_date' => '2026-12-15', 'created_by' => $this->user->id,
        ]);
    }

    public function test_entry_increases_stock_and_creates_a_movement(): void
    {
        $item = $this->makeItem($this->makeFarm());

        $this->service->record($item, MovementType::Entry, '75', $this->user);

        $this->assertSame('75.000', $item->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'stock_item_id' => $item->id, 'direction' => 'in', 'quantity' => '75.000',
        ]);
    }

    public function test_consumption_decreases_stock(): void
    {
        $item = $this->makeItem($this->makeFarm(), '75');

        $this->service->record($item, MovementType::Consumption, '20', $this->user);

        $this->assertSame('55.000', $item->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_item_id' => $item->id, 'direction' => 'out']);
    }

    // RM04 : stock jamais négatif, et aucune trace partielle
    public function test_insufficient_stock_is_refused_without_any_trace(): void
    {
        $item = $this->makeItem($this->makeFarm(), '10');

        try {
            $this->service->record($item, MovementType::Consumption, '20', $this->user);
            $this->fail('InsufficientStockException attendue.');
        } catch (InsufficientStockException $e) {
            // attendu
        }

        $this->assertSame('10.000', $item->fresh()->current_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_consuming_exactly_the_remaining_stock_is_allowed(): void
    {
        $item = $this->makeItem($this->makeFarm(), '20');

        $this->service->record($item, MovementType::Consumption, '20', $this->user);

        $this->assertSame('0.000', $item->fresh()->current_quantity);
    }

    public function test_zero_or_negative_quantity_is_refused(): void
    {
        $item = $this->makeItem($this->makeFarm(), '50');

        $this->expectException(BusinessRuleException::class);
        $this->service->record($item, MovementType::Entry, '0', $this->user);
    }

    public function test_adjustment_requires_a_direction(): void
    {
        $item = $this->makeItem($this->makeFarm(), '50');

        $this->expectException(BusinessRuleException::class);
        $this->service->record($item, MovementType::Adjustment, '5', $this->user);
    }

    public function test_adjustment_with_direction_works(): void
    {
        $item = $this->makeItem($this->makeFarm(), '50');

        $this->service->record($item, MovementType::Adjustment, '5', $this->user, MovementDirection::Out);

        $this->assertSame('45.000', $item->fresh()->current_quantity);
    }

    // RM10 : pas de mélange entre exploitations
    public function test_campaign_from_another_farm_is_refused(): void
    {
        $item = $this->makeItem($this->makeFarm(), '50');
        $foreignCampaign = $this->makeCampaign($this->makeFarm());

        try {
            $this->service->record($item, MovementType::Consumption, '5', $this->user, campaign: $foreignCampaign);
            $this->fail('BusinessRuleException attendue.');
        } catch (BusinessRuleException $e) {
            // attendu
        }

        $this->assertSame('50.000', $item->fresh()->current_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }
}
