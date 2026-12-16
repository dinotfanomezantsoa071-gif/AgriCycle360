<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_lists_my_farms_and_roles(): void
    {
        $user = User::factory()->create();
        $a = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $b = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $a->users()->attach($user->id, ['role' => 'manager', 'status' => 'active']);
        $b->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Ferme A')
            ->assertSee('Ferme B')
            ->assertSee('Responsable')
            ->assertSee('Agent / Technicien');
    }

    // Les limites de validation suivent les colonnes MySQL (name VARCHAR 120)
    public function test_a_name_longer_than_the_column_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')
            ->patch('/profile', ['name' => str_repeat('a', 121), 'email' => $user->email])
            ->assertSessionHasErrors('name');
    }

    public function test_deactivation_keeps_the_account_logs_out_and_revokes_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('test');

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'inactive']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'actor_user_id' => $user->id]);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_deactivated_user_is_logged_out_on_the_next_request(): void
    {
        $user = User::factory()->create(['status' => 'inactive']);

        $this->actingAs($user)->get(route('farms.index'))->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
