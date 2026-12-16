<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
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

    private function campaign(Farm $farm, string $name, string $start, string $end, string $status = 'in_progress'): Campaign
    {
        $unit = ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => 'P'.uniqid(), 'name' => 'Parcelle', 'unit_type' => 'plot',
        ]);

        return Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => $name,
            'production_name' => 'Tomate', 'start_date' => $start, 'expected_end_date' => $end,
            'status' => $status, 'created_by' => $this->manager->id,
        ]);
    }

    private function events(string $month, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->agent)
            ->getJson(route('calendar.events', $this->farm).'?month='.$month);
    }

    public function test_the_month_returns_campaigns_and_maturity_dates(): void
    {
        $this->campaign($this->farm, 'Tomate 2026', '2026-11-20', '2027-01-10');
        app(CompostService::class)->create($this->farm, $this->agent, 'COM-CAL', '2026-10-25', '2026-12-10', '50');

        $events = collect($this->events('2026-12')->assertOk()->json('events'));

        $this->assertTrue($events->contains(fn ($e) => $e['type'] === 'campaign' && $e['title'] === 'Tomate 2026'));
        $this->assertTrue($events->contains(fn ($e) => $e['type'] === 'maturity' && $e['title'] === 'COM-CAL' && $e['date'] === '2026-12-10'));
    }

    public function test_a_month_without_anything_is_empty(): void
    {
        $this->campaign($this->farm, 'Tomate 2026', '2026-11-20', '2027-01-10');

        $this->events('2025-03')->assertOk()->assertJsonCount(0, 'events');
    }

    // RM01 : le calendrier ne montre jamais une autre exploitation
    public function test_another_farm_is_never_included(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $this->campaign($other, 'Autre ferme', '2026-11-20', '2027-01-10');
        $this->campaign($this->farm, 'Ma campagne', '2026-11-20', '2027-01-10');

        $titles = collect($this->events('2026-12')->json('events'))->pluck('title');

        $this->assertTrue($titles->contains('Ma campagne'));
        $this->assertFalse($titles->contains('Autre ferme'));
    }

    public function test_cancelled_campaigns_are_left_out_of_the_planning(): void
    {
        $this->campaign($this->farm, 'Annulée', '2026-11-20', '2027-01-10', 'cancelled');

        $this->events('2026-12')->assertOk()->assertJsonCount(0, 'events');
    }

    public function test_an_outsider_cannot_read_the_calendar(): void
    {
        $this->events('2026-12', User::factory()->create())->assertForbidden();
    }

    public function test_an_invalid_or_missing_month_is_refused(): void
    {
        $this->events('pas-un-mois')->assertUnprocessable()->assertJsonValidationErrors('month');

        $this->actingAs($this->agent)->getJson(route('calendar.events', $this->farm))
            ->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    public function test_the_calendar_button_and_modal_are_in_the_farm_pages(): void
    {
        $this->actingAs($this->manager)->get(route('farms.dashboard', $this->farm))
            ->assertOk()
            ->assertSee('farmCalendar', false)
            ->assertSee('Calendrier');
    }
}
