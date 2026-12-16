<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModalPagesTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_creation_dialogs_are_only_rendered_for_those_who_may_create(): void
    {
        // Le responsable voit les trois modals
        $this->actingAs($this->manager)->get(route('compost.index', $this->farm))->assertOk()->assertSee('Nouveau lot de compost');
        $this->actingAs($this->manager)->get(route('rotation.index', $this->farm))->assertOk()->assertSee('Nouvelle règle de rotation');

        // L'agent peut créer un lot, mais ni campagne ni règle de rotation
        $this->actingAs($this->agent)->get(route('compost.index', $this->farm))->assertOk()->assertSee('Nouveau lot de compost');
        $this->actingAs($this->agent)->get(route('campaigns.index', $this->farm))->assertOk()->assertDontSee('Nouvelle campagne');
        $this->actingAs($this->agent)->get(route('rotation.index', $this->farm))->assertOk()->assertDontSee('Nouvelle règle de rotation');
    }

    public function test_the_dialog_reopens_with_the_errors_after_a_validation_failure(): void
    {
        $index = route('compost.index', $this->farm);

        $this->actingAs($this->agent)->from($index)
            ->post(route('compost.store', $this->farm), ['code' => 'X'])
            ->assertRedirect($index)
            ->assertSessionHasErrors();

        $this->get($index)->assertOk()->assertSee('show: true', false);
    }

    public function test_the_menu_has_the_resize_button(): void
    {
        $this->actingAs($this->manager)->get(route('farms.dashboard', $this->farm))->assertOk()->assertSee('nx-toggle', false);
    }
}
