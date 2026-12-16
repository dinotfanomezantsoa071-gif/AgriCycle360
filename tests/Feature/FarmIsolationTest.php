<?php

namespace Tests\Feature;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FarmIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeFarm(): Farm
    {
        return Farm::create(['name' => 'Ferme '.uniqid(), 'location' => 'Tana', 'farm_type' => 'mixed']);
    }

    private function makeMember(Farm $farm, string $role = 'manager', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => $role, 'status' => $status]);

        return $user;
    }

    public function test_member_can_open_own_farm_dashboard(): void
    {
        $farm = $this->makeFarm();
        $user = $this->makeMember($farm);

        $this->actingAs($user)->get(route('farms.dashboard', $farm))->assertOk();
    }

    // RM01 : l'utilisateur de A ne voit pas B
    public function test_user_cannot_open_another_farm(): void
    {
        $farmA = $this->makeFarm();
        $farmB = $this->makeFarm();
        $userA = $this->makeMember($farmA);

        $this->actingAs($userA)->get(route('farms.dashboard', $farmB))->assertForbidden();
    }

    public function test_platform_admin_has_no_automatic_access_to_farm_data(): void
    {
        $farm = $this->makeFarm();
        $admin = User::factory()->create(['platform_role' => 'platform_admin']);

        $this->actingAs($admin)->get(route('farms.dashboard', $farm))->assertForbidden();
    }

    public function test_inactive_membership_is_refused(): void
    {
        $farm = $this->makeFarm();
        $user = $this->makeMember($farm, 'agent', 'inactive');

        $this->actingAs($user)->get(route('farms.dashboard', $farm))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $farm = $this->makeFarm();

        $this->get(route('farms.dashboard', $farm))->assertRedirect(route('login'));
    }

    public function test_role_depends_on_the_farm(): void
    {
        $farmA = $this->makeFarm();
        $farmB = $this->makeFarm();
        $user = $this->makeMember($farmA, 'manager');
        $farmB->users()->attach($user->id, ['role' => 'agent', 'status' => 'active']);

        $this->assertSame(FarmRole::Manager, $user->roleInFarm($farmA));
        $this->assertSame(FarmRole::Agent, $user->roleInFarm($farmB));
    }
}
