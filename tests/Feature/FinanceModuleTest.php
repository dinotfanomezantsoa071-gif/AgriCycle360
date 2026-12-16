<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceModuleTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    private FinanceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(FinanceService::class);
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

    private function campaign(Farm $farm, string $name = 'Tomate 2026'): Campaign
    {
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => $name,
            'production_name' => 'Tomate', 'start_date' => '2026-09-01', 'expected_end_date' => '2026-12-15',
            'status' => 'in_progress', 'created_by' => $this->manager->id,
        ]);
    }

    private function tx(string $type, string $category, string $amount, string $date = '2026-10-01', ?Campaign $c = null, ?Farm $farm = null)
    {
        return $this->service->record($farm ?? $this->farm, $this->manager, TransactionType::from($type), $category, $amount, $date, $c);
    }

    // Jeu de données d'une AUTRE exploitation, créé directement en base (le service refuserait le responsable de la ferme A)
    private function rawTx(Farm $farm, string $type, string $category, string $amount, string $date = '2026-10-01'): FinancialTransaction
    {
        return FinancialTransaction::create([
            'farm_id' => $farm->id, 'created_by' => $this->manager->id, 'transaction_type' => $type,
            'category' => $category, 'amount' => $amount, 'currency' => 'MGA', 'transaction_date' => $date,
        ]);
    }

    public function test_manager_opens_the_page_with_totals_and_margin(): void
    {
        $this->tx('income', 'Vente de tomates', '500000');
        $this->tx('expense', 'Achat de semences', '100000');

        $this->actingAs($this->manager)->get(route('finances.index', $this->farm))
            ->assertOk()
            ->assertSee('Vente de tomates')
            ->assertSee('400 000');
    }

    // RM09 : la page entière est réservée au responsable
    public function test_agent_cannot_open_the_page_nor_create_nor_reverse(): void
    {
        $t = $this->tx('income', 'Vente', '1000');

        $this->actingAs($this->agent)->get(route('finances.index', $this->farm))->assertForbidden();
        $this->actingAs($this->agent)->post(route('finances.store', $this->farm), [
            'transaction_type' => 'income', 'category' => 'Vente', 'amount' => '500', 'transaction_date' => '2026-10-01',
        ])->assertForbidden();
        $this->actingAs($this->agent)->post(route('finances.reverse', [$this->farm, $t->id]), ['reason' => 'Erreur'])->assertForbidden();

        $this->assertDatabaseCount('financial_transactions', 1);
    }

    public function test_the_menu_entry_is_only_shown_to_the_manager(): void
    {
        $this->actingAs($this->manager)->get(route('farms.dashboard', $this->farm))->assertOk()->assertSee('Finances');
        $this->actingAs($this->agent)->get(route('farms.dashboard', $this->farm))->assertOk()->assertDontSee('Finances');
    }

    public function test_an_outsider_cannot_open_the_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('finances.index', $this->farm))->assertForbidden();
    }

    public function test_manager_creates_a_transaction_with_a_spaced_amount(): void
    {
        $campaign = $this->campaign($this->farm);

        $this->actingAs($this->manager)->post(route('finances.store', $this->farm), [
            'transaction_type' => 'income', 'category' => 'Vente de tomates', 'amount' => '500 000,50',
            'transaction_date' => '2026-10-01', 'campaign_id' => $campaign->id,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('financial_transactions', [
            'farm_id' => $this->farm->id, 'transaction_type' => 'income', 'amount' => '500000.50', 'campaign_id' => $campaign->id,
        ]);
    }

    public function test_invalid_transactions_are_rejected(): void
    {
        $post = fn (array $data) => $this->actingAs($this->manager)->post(route('finances.store', $this->farm), array_merge([
            'transaction_type' => 'income', 'category' => 'Vente', 'amount' => '500', 'transaction_date' => '2026-10-01',
        ], $data));

        $post(['amount' => '0'])->assertSessionHasErrors('amount');
        $post(['amount' => '12,345'])->assertSessionHasErrors('amount');
        $post(['transaction_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('transaction_date');
        $post(['transaction_type' => 'virement'])->assertSessionHasErrors('transaction_type');

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    // RM10 : une campagne d'une autre exploitation est refusée
    public function test_a_campaign_of_another_farm_is_rejected(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->campaign($other, 'Autre ferme');

        $this->actingAs($this->manager)->post(route('finances.store', $this->farm), [
            'transaction_type' => 'income', 'category' => 'Vente', 'amount' => '500',
            'transaction_date' => '2026-10-01', 'campaign_id' => $foreign->id,
        ])->assertSessionHasErrors('campaign_id');

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_reversal_creates_the_opposite_entry_and_keeps_the_original(): void
    {
        $t = $this->tx('income', 'Vente de tomates', '500000');

        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $t->id]), ['reason' => 'Erreur de saisie'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('financial_transactions', ['id' => $t->id]);
        $this->assertDatabaseHas('financial_transactions', ['category' => 'Correction', 'transaction_type' => 'expense', 'amount' => '500000.00']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.reversed', 'entity_id' => (string) $t->id, 'actor_user_id' => $this->manager->id]);
        $this->assertSame('0.00', $this->service->summary($this->farm, $this->manager)['margin']);
    }

    public function test_reversal_requires_a_reason(): void
    {
        $t = $this->tx('income', 'Vente', '500000');

        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $t->id]), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('financial_transactions', 1);
    }

    public function test_a_transaction_cannot_be_reversed_twice_nor_a_correction(): void
    {
        $t = $this->tx('income', 'Vente', '500000');
        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $t->id]), ['reason' => 'Erreur']);

        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $t->id]), ['reason' => 'Encore'])
            ->assertSessionHas('error');

        $correction = FinancialTransaction::where('category', 'Correction')->firstOrFail();
        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $correction->id]), ['reason' => 'Test'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('financial_transactions', 2);
    }

    // RM01 : la transaction d'une autre exploitation n'existe pas pour moi
    public function test_a_transaction_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $foreign = $this->rawTx($other, 'income', 'Autre ferme', '999');

        $this->actingAs($this->manager)->post(route('finances.reverse', [$this->farm, $foreign->id]), ['reason' => 'Test'])->assertNotFound();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_the_page_never_shows_another_farm(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $this->tx('income', 'Vente Ferme A', '1000');
        $this->rawTx($other, 'income', 'Vente Ferme B', '9999');

        $this->actingAs($this->manager)->get(route('finances.index', $this->farm))
            ->assertOk()->assertSee('Vente Ferme A')->assertDontSee('Vente Ferme B');
    }

    public function test_filters_by_type_and_period(): void
    {
        $this->tx('income', 'Recette de septembre', '1000', '2026-09-10');
        $this->tx('income', 'Recette de novembre', '2000', '2026-11-10');
        $this->tx('expense', 'Dépense de novembre', '500', '2026-11-12');

        // On vérifie le résultat du filtre (liste et totaux), pas le HTML complet :
        // les suggestions de catégories du modal contiennent aussi les anciens libellés.
        $data = $this->service->listing($this->farm, $this->manager, ['from' => '2026-11-01', 'to' => '2026-11-30', 'type' => 'income']);

        $this->assertSame(['Recette de novembre'], $data['transactions']->pluck('category')->all());
        $this->assertSame('2000.00', $data['summary']['income']);
        $this->assertSame('0.00', $data['summary']['expense']);

        $this->actingAs($this->manager)->get(route('finances.index', $this->farm).'?from=2026-11-01&to=2026-11-30&type=income')
            ->assertOk()
            ->assertSee('Recette de novembre')
            ->assertSee('2 000');
    }

    public function test_the_totals_follow_the_filters_and_match_the_service(): void
    {
        $c1 = $this->campaign($this->farm, 'Campagne un');
        $c2 = $this->campaign($this->farm, 'Campagne deux');
        $this->tx('income', 'Vente', '500000', '2026-10-01', $c1);
        $this->tx('expense', 'Achat', '100000', '2026-10-02', $c1);
        $this->tx('income', 'Vente', '999000', '2026-10-03', $c2);

        $data = $this->service->listing($this->farm, $this->manager, ['campaign_id' => $c1->id]);

        $this->assertSame('400000.00', $data['summary']['margin']);
        $this->assertSame($this->service->summary($this->farm, $this->manager, $c1)['margin'], $data['summary']['margin']);
    }

    public function test_the_margin_per_campaign_is_ranked_from_the_best_to_the_worst(): void
    {
        $good = $this->campaign($this->farm, 'Rentable');
        $bad = $this->campaign($this->farm, 'Deficitaire');
        $this->tx('income', 'Vente', '800', '2026-10-01', $good);
        $this->tx('expense', 'Achat', '500', '2026-10-01', $bad);

        $rows = $this->service->listing($this->farm, $this->manager)['perCampaign'];

        $this->assertSame(['Rentable', 'Deficitaire'], $rows->pluck('name')->all());
        $this->assertSame('800.00', $rows[0]['margin']);
        $this->assertSame('-500.00', $rows[1]['margin']);
    }

    public function test_a_reversed_entry_is_marked_in_the_listing(): void
    {
        $t = $this->tx('income', 'Vente à annuler', '500000');
        $this->service->reverse($t, $this->manager, 'Facture annulée');

        $data = $this->service->listing($this->farm, $this->manager);

        $this->assertTrue($data['reversals']->has($t->id));
        $this->assertSame('Facture annulée', $data['reversals'][$t->id]['reason']);

        $this->actingAs($this->manager)->get(route('finances.index', $this->farm))
            ->assertOk()->assertSee('Annulée')->assertSee('Facture annulée');
    }

    public function test_an_invalid_period_is_refused(): void
    {
        $this->actingAs($this->manager)->get(route('finances.index', $this->farm).'?from=2026-11-30&to=2026-11-01')
            ->assertSessionHasErrors('to');
    }
}
