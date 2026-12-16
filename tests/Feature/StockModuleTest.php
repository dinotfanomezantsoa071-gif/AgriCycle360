<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockModuleTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function makeItem(?Farm $farm = null, string $qty = '10', string $threshold = '0', string $category = 'fertilizer', ?string $name = null): StockItem
    {
        $farm ??= $this->farm;

        return StockItem::create([
            'farm_id' => $farm->id, 'sku' => 'S'.uniqid(), 'name' => $name ?? 'Article '.uniqid(),
            'category' => $category, 'unit' => 'kg', 'current_quantity' => $qty, 'minimum_threshold' => $threshold,
        ]);
    }

    private function newItemPayload(array $overrides = []): array
    {
        return array_merge([
            'sku' => 'ENG-NPK', 'name' => 'Engrais NPK', 'category' => 'fertilizer', 'unit' => 'kg',
            'minimum_threshold' => '50', 'initial_quantity' => '120,5',
        ], $overrides);
    }

    public function test_members_can_list_the_stock_items(): void
    {
        $item = $this->makeItem();

        $this->actingAs($this->agent)->get(route('stocks.index', $this->farm))->assertOk()->assertSee($item->name);
    }

    public function test_an_outsider_cannot_open_the_list(): void
    {
        $this->actingAs(User::factory()->create())->get(route('stocks.index', $this->farm))->assertForbidden();
    }

    public function test_manager_creates_an_item_with_an_initial_quantity_and_a_traced_movement(): void
    {
        $this->actingAs($this->manager)->post(route('stocks.store', $this->farm), $this->newItemPayload());

        $item = StockItem::where('sku', 'ENG-NPK')->firstOrFail();
        $this->assertSame('120.500', $item->current_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'stock_item_id' => $item->id, 'movement_type' => 'initial', 'direction' => 'in', 'quantity' => '120.500',
        ]);
    }

    public function test_agent_cannot_create_an_item(): void
    {
        $this->actingAs($this->agent)->post(route('stocks.store', $this->farm), $this->newItemPayload())->assertForbidden();

        $this->assertDatabaseCount('stock_items', 0);
    }

    // Le code est unique PAR exploitation : la même référence peut exister dans une autre
    public function test_the_code_is_unique_per_farm_only(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        StockItem::create(['farm_id' => $other->id, 'sku' => 'ENG-NPK', 'name' => 'Autre', 'category' => 'fertilizer', 'unit' => 'kg']);
        $this->makeItem(); // un article existant dans la ferme A, avec un autre code

        $this->actingAs($this->manager)->post(route('stocks.store', $this->farm), $this->newItemPayload())
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_items', 3);

        $this->actingAs($this->manager)->post(route('stocks.store', $this->farm), $this->newItemPayload())
            ->assertSessionHasErrors('sku');
        $this->assertDatabaseCount('stock_items', 3);
    }

    public function test_the_compost_category_cannot_be_chosen_by_hand(): void
    {
        $this->actingAs($this->manager)->post(route('stocks.store', $this->farm), $this->newItemPayload(['category' => 'compost']))
            ->assertSessionHasErrors('category');

        $this->assertDatabaseCount('stock_items', 0);
    }

    public function test_agent_records_an_entry_with_a_decimal_comma(): void
    {
        $item = $this->makeItem(qty: '10');

        $this->actingAs($this->agent)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'entry', 'quantity' => '12,5',
        ])->assertSessionHas('success');

        $this->assertSame('22.500', $item->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_item_id' => $item->id, 'movement_type' => 'entry', 'performed_by' => $this->agent->id]);
    }

    // RM04 : stock jamais négatif, avec un message clair et aucune trace
    public function test_an_exit_larger_than_the_stock_is_refused_without_any_trace(): void
    {
        $item = $this->makeItem(qty: '10');

        $this->actingAs($this->agent)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'exit', 'quantity' => '50',
        ])->assertSessionHas('error');

        $this->assertSame('10.000', $item->fresh()->current_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_agent_cannot_adjust_the_stock(): void
    {
        $item = $this->makeItem(qty: '50');

        $this->actingAs($this->agent)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'adjustment', 'direction' => 'out', 'quantity' => '5', 'notes' => 'Casse',
        ])->assertForbidden();

        $this->assertSame('50.000', $item->fresh()->current_quantity);
    }

    public function test_manager_adjusts_the_stock_with_a_reason(): void
    {
        $item = $this->makeItem(qty: '50');

        $this->actingAs($this->manager)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'adjustment', 'direction' => 'out', 'quantity' => '5', 'notes' => 'Sacs abîmés',
        ])->assertSessionHas('success');

        $this->assertSame('45.000', $item->fresh()->current_quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_item_id' => $item->id, 'movement_type' => 'adjustment', 'notes' => 'Sacs abîmés']);
    }

    public function test_an_adjustment_requires_a_reason(): void
    {
        $item = $this->makeItem(qty: '50');

        $this->actingAs($this->manager)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'adjustment', 'direction' => 'out', 'quantity' => '5',
        ])->assertSessionHasErrors('notes');

        $this->assertSame('50.000', $item->fresh()->current_quantity);
    }

    // RM02 et RM03 : le compost ne se modifie pas à la main
    public function test_compost_stock_cannot_be_moved_by_hand(): void
    {
        $item = $this->makeItem(qty: '10', category: 'compost');

        $this->actingAs($this->agent)->post(route('stocks.movements.store', [$this->farm, $item->id]), [
            'movement_type' => 'entry', 'quantity' => '100',
        ])->assertSessionHas('error');

        $this->assertSame('10.000', $item->fresh()->current_quantity);
    }

    // RM01 : l'article d'une autre exploitation n'existe pas pour moi
    public function test_an_item_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->makeItem($other);

        $this->actingAs($this->manager)->get(route('stocks.show', [$this->farm, $foreign->id]))->assertNotFound();
        $this->actingAs($this->manager)->post(route('stocks.movements.store', [$this->farm, $foreign->id]), [
            'movement_type' => 'entry', 'quantity' => '5',
        ])->assertNotFound();
    }

    public function test_the_show_page_lists_the_movements(): void
    {
        $item = $this->makeItem(qty: '0');
        app(StockService::class)->record($item, MovementType::Entry, '25', $this->agent, notes: 'Livraison du fournisseur');

        $this->actingAs($this->agent)->get(route('stocks.show', [$this->farm, $item->id]))
            ->assertOk()
            ->assertSee('Entrée')
            ->assertSee('Livraison du fournisseur');
    }

    public function test_the_low_stock_filter_only_keeps_the_items_under_their_threshold(): void
    {
        $this->makeItem(qty: '5', threshold: '20', name: 'Engrais critique');
        $this->makeItem(qty: '100', threshold: '10', name: 'Semences confortables');

        $this->actingAs($this->manager)->get(route('stocks.index', $this->farm).'?low=1')
            ->assertOk()
            ->assertSee('Engrais critique')
            ->assertDontSee('Semences confortables');
    }

    public function test_the_creation_modal_is_only_rendered_for_the_manager(): void
    {
        $this->actingAs($this->manager)->get(route('stocks.index', $this->farm))->assertOk()->assertSee('Nouvel article');
        $this->actingAs($this->agent)->get(route('stocks.index', $this->farm))->assertOk()->assertDontSee('Nouvel article');
    }
}
