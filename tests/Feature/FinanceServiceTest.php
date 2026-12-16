<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private FinanceService $service;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(FinanceService::class);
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

    private function income(string $amount, string $category = 'Vente', string $date = '2026-10-01', ?Campaign $c = null)
    {
        return $this->service->record($this->farm, $this->manager, TransactionType::Income, $category, $amount, $date, $c);
    }

    private function expense(string $amount, string $category = 'Achat', string $date = '2026-10-01', ?Campaign $c = null)
    {
        return $this->service->record($this->farm, $this->manager, TransactionType::Expense, $category, $amount, $date, $c);
    }

    public function test_manager_records_income_and_expense(): void
    {
        $this->income('500000');
        $this->expense('100000');

        $this->assertDatabaseHas('financial_transactions', ['transaction_type' => 'income', 'amount' => '500000.00', 'currency' => 'MGA']);
        $this->assertDatabaseHas('financial_transactions', ['transaction_type' => 'expense', 'amount' => '100000.00']);
    }

    public function test_agent_cannot_record_a_transaction(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service->record($this->farm, $this->agent, TransactionType::Income, 'Vente', '1000', '2026-10-01');
    }

    public function test_outsider_cannot_record_a_transaction(): void
    {
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->service->record($this->farm, $outsider, TransactionType::Income, 'Vente', '1000', '2026-10-01');
    }

    public function test_zero_or_negative_amount_is_refused(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->income('0');
    }

    public function test_campaign_from_another_farm_is_refused(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);

        $this->expectException(BusinessRuleException::class);
        $this->income('1000', 'Vente', '2026-10-01', $this->campaign($other));
    }

    // RM08 : exemple du cahier de conception (500 000 + 300 000 - 100 000 - 50 000)
    public function test_margin_is_income_minus_expenses(): void
    {
        $this->income('500000', 'Vente de tomates');
        $this->income('300000', "Vente d'oeufs");
        $this->expense('100000', 'Achat de semences');
        $this->expense('50000', 'Transport');

        $summary = $this->service->summary($this->farm, $this->manager);

        $this->assertSame('800000.00', $summary['income']);
        $this->assertSame('150000.00', $summary['expense']);
        $this->assertSame('650000.00', $summary['margin']);
    }

    public function test_decimal_amounts_are_exact(): void
    {
        $this->income('0.10');
        $this->income('0.20');

        $this->assertSame('0.30', $this->service->summary($this->farm, $this->manager)['income']);
    }

    public function test_summary_can_be_filtered_by_campaign(): void
    {
        $c1 = $this->campaign();
        $c2 = $this->campaign();
        $this->income('500000', 'Vente', '2026-10-01', $c1);
        $this->expense('100000', 'Achat', '2026-10-01', $c1);
        $this->income('999000', 'Vente', '2026-10-01', $c2);

        $summary = $this->service->summary($this->farm, $this->manager, $c1);

        $this->assertSame('400000.00', $summary['margin']);
    }

    public function test_summary_can_be_filtered_by_period(): void
    {
        $this->income('1000', 'Vente', '2026-09-10');
        $this->income('2000', 'Vente', '2026-10-10');

        $summary = $this->service->summary($this->farm, $this->manager, null, '2026-10-01', '2026-10-31');

        $this->assertSame('2000.00', $summary['income']);
    }

    public function test_agent_cannot_view_the_summary(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service->summary($this->farm, $this->agent);
    }

    // Historique : on ne supprime pas, on annule par écriture inverse
    public function test_reversal_creates_an_opposite_entry_and_keeps_the_original(): void
    {
        $sale = $this->income('500000');

        $reversal = $this->service->reverse($sale, $this->manager, 'Erreur de saisie');

        $this->assertDatabaseHas('financial_transactions', ['id' => $sale->id]);
        $this->assertSame(TransactionType::Expense, $reversal->transaction_type);
        $this->assertSame('Correction', $reversal->category);
        $this->assertSame('0.00', $this->service->summary($this->farm, $this->manager)['margin']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.reversed', 'entity_id' => (string) $sale->id, 'actor_user_id' => $this->manager->id,
        ]);
    }

    public function test_a_transaction_cannot_be_reversed_twice(): void
    {
        $sale = $this->income('500000');
        $this->service->reverse($sale, $this->manager, 'Erreur');

        $this->expectException(BusinessRuleException::class);
        $this->service->reverse($sale, $this->manager, 'Encore');
    }

    public function test_a_correction_entry_cannot_be_reversed(): void
    {
        $sale = $this->income('500000');
        $reversal = $this->service->reverse($sale, $this->manager, 'Erreur');

        $this->expectException(BusinessRuleException::class);
        $this->service->reverse($reversal, $this->manager, 'Test');
    }

    public function test_reversal_requires_a_reason(): void
    {
        $sale = $this->income('500000');

        $this->expectException(BusinessRuleException::class);
        $this->service->reverse($sale, $this->manager, '   ');
    }
}
