<?php

namespace Tests\Feature;

use App\Enums\FarmRole;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeamModuleTest extends TestCase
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

    private function pivot(User $user)
    {
        return $this->farm->users()->where('users.id', $user->id)->first()?->pivot;
    }

    private function invite(array $data)
    {
        return $this->actingAs($this->manager)->post(route('team.invite', $this->farm), $data);
    }

    public function test_manager_sees_the_members_and_the_counts(): void
    {
        $this->actingAs($this->manager)->get(route('team.index', $this->farm))
            ->assertOk()
            ->assertSee($this->agent->email)
            ->assertSee('Inviter un membre');

        $counts = app(TeamService::class)->listing($this->farm, $this->manager)['counts'];
        $this->assertSame(['all' => 2, 'active' => 2, 'managers' => 1, 'agents' => 1, 'inactive' => 0], $counts);
    }

    // RM09 : toute la page est réservée au responsable
    public function test_agent_and_outsider_cannot_open_the_page(): void
    {
        $this->actingAs($this->agent)->get(route('team.index', $this->farm))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('team.index', $this->farm))->assertForbidden();
    }

    public function test_the_menu_entry_is_only_shown_to_the_manager(): void
    {
        $this->actingAs($this->manager)->get(route('farms.dashboard', $this->farm))->assertOk()->assertSee('Équipe');
        $this->actingAs($this->agent)->get(route('farms.dashboard', $this->farm))->assertOk()->assertDontSee('Équipe');
    }

    public function test_inviting_an_existing_user_adds_the_membership(): void
    {
        $outsider = User::factory()->create(['email' => 'ext@example.com']);

        $this->invite(['email' => 'EXT@example.com', 'role' => 'agent'])
            ->assertSessionHas('success')
            ->assertSessionMissing('invited');

        $this->assertSame('agent', $this->pivot($outsider)->role);
        $this->assertSame('active', $this->pivot($outsider)->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.invited', 'entity_id' => (string) $outsider->id, 'actor_user_id' => $this->manager->id,
        ]);
    }

    public function test_inviting_a_new_user_creates_the_account_with_a_temporary_password(): void
    {
        $this->invite(['email' => 'Nouveau@Example.com', 'name' => 'Nouveau Membre', 'role' => 'agent'])
            ->assertSessionHas('invited');

        $user = User::where('email', 'nouveau@example.com')->firstOrFail();
        $invited = session('invited');

        $this->assertSame('Nouveau Membre', $user->name);
        $this->assertSame('active', $user->status);
        $this->assertTrue(Hash::check($invited['password'], $user->password));
        $this->assertSame('agent', $this->pivot($user)->role);

        // Le mot de passe n'est jamais écrit dans le journal d'audit
        $log = AuditLog::where('action', 'member.invited')->firstOrFail();
        $this->assertStringNotContainsString($invited['password'], json_encode($log->new_values));
    }

    public function test_a_new_account_requires_a_name(): void
    {
        $this->invite(['email' => 'inconnu@example.com', 'role' => 'agent'])->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'inconnu@example.com']);
    }

    public function test_inviting_an_active_member_is_refused(): void
    {
        $this->invite(['email' => $this->agent->email, 'role' => 'manager'])->assertSessionHas('error');

        $this->assertSame('agent', $this->pivot($this->agent)->role);
    }

    public function test_inviting_an_inactive_member_reactivates_the_membership(): void
    {
        $this->farm->users()->updateExistingPivot($this->agent->id, ['status' => 'inactive']);

        $this->invite(['email' => $this->agent->email, 'role' => 'manager'])->assertSessionHas('success');

        $this->assertSame('active', $this->pivot($this->agent)->status);
        $this->assertSame('manager', $this->pivot($this->agent)->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.reactivated', 'entity_id' => (string) $this->agent->id]);
    }

    public function test_a_disabled_platform_account_cannot_be_invited(): void
    {
        $off = User::factory()->create(['email' => 'off@example.com', 'status' => 'inactive']);

        $this->invite(['email' => 'off@example.com', 'role' => 'agent'])->assertSessionHas('error');

        $this->assertNull($this->pivot($off));
    }

    public function test_agent_cannot_invite(): void
    {
        $this->actingAs($this->agent)->post(route('team.invite', $this->farm), [
            'email' => 'x@example.com', 'name' => 'X', 'role' => 'agent',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_invalid_invitations_are_rejected(): void
    {
        $this->invite(['email' => 'pas-un-email', 'role' => 'agent'])->assertSessionHasErrors('email');
        $this->invite(['email' => 'ok@example.com', 'name' => 'Ok', 'role' => 'admin'])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'ok@example.com']);
    }

    public function test_manager_changes_a_role_and_it_is_audited(): void
    {
        $this->actingAs($this->manager)->post(route('team.role', [$this->farm, $this->agent->id]), ['role' => 'manager'])
            ->assertSessionHas('success');

        $this->assertSame('manager', $this->pivot($this->agent)->role);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.role_changed', 'entity_id' => (string) $this->agent->id, 'actor_user_id' => $this->manager->id,
        ]);
    }

    public function test_nobody_can_change_their_own_role_or_status(): void
    {
        $this->actingAs($this->manager)->post(route('team.role', [$this->farm, $this->manager->id]), ['role' => 'agent'])
            ->assertSessionHas('error');
        $this->actingAs($this->manager)->post(route('team.status', [$this->farm, $this->manager->id]), ['status' => 'inactive'])
            ->assertSessionHas('error');

        $this->assertSame('manager', $this->pivot($this->manager)->role);
        $this->assertSame('active', $this->pivot($this->manager)->status);
    }

    // RM01 : une personne qui n'est pas membre n'existe pas pour moi
    public function test_a_member_of_another_farm_returns_404(): void
    {
        $other = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);
        $stranger = $this->member($other, 'agent');

        $this->actingAs($this->manager)->post(route('team.role', [$this->farm, $stranger->id]), ['role' => 'manager'])->assertNotFound();
        $this->actingAs($this->manager)->post(route('team.status', [$this->farm, $stranger->id]), ['status' => 'inactive'])->assertNotFound();
    }

    public function test_same_role_or_same_status_is_refused(): void
    {
        $this->actingAs($this->manager)->post(route('team.role', [$this->farm, $this->agent->id]), ['role' => 'agent'])
            ->assertSessionHas('error');
        $this->actingAs($this->manager)->post(route('team.status', [$this->farm, $this->agent->id]), ['status' => 'active'])
            ->assertSessionHas('error');
    }

    public function test_a_deactivated_member_loses_access_and_reactivation_restores_it(): void
    {
        $this->actingAs($this->manager)->post(route('team.status', [$this->farm, $this->agent->id]), ['status' => 'inactive'])
            ->assertSessionHas('success');

        $this->actingAs($this->agent)->get(route('farms.dashboard', $this->farm))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.deactivated', 'entity_id' => (string) $this->agent->id]);

        $this->actingAs($this->manager)->post(route('team.status', [$this->farm, $this->agent->id]), ['status' => 'active'])
            ->assertSessionHas('success');

        $this->actingAs($this->agent)->get(route('farms.dashboard', $this->farm))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.activated', 'entity_id' => (string) $this->agent->id]);
    }

    public function test_a_demoted_manager_can_no_longer_manage_the_team(): void
    {
        $service = app(TeamService::class);

        // Le responsable promeut l'agent, puis le nouveau responsable rétrograde l'ancien
        $service->changeRole($this->farm, $this->manager, $this->agent, FarmRole::Manager);
        $service->changeRole($this->farm, $this->agent, $this->manager, FarmRole::Agent);

        $this->actingAs($this->manager)->get(route('team.index', $this->farm))->assertForbidden();
        $this->actingAs($this->manager)->post(route('team.invite', $this->farm), [
            'email' => 'x@example.com', 'name' => 'X', 'role' => 'agent',
        ])->assertForbidden();
    }

    // Invariant : une exploitation garde toujours au moins un responsable actif
    public function test_a_farm_is_never_left_without_an_active_manager(): void
    {
        $second = $this->member($this->farm, 'manager');
        // Le compte du premier responsable est désactivé sur la plateforme : seul $second est réellement actif
        $this->manager->update(['status' => 'inactive']);

        $this->expectException(BusinessRuleException::class);
        app(TeamService::class)->changeRole($this->farm, $this->manager, $second, FarmRole::Agent);
    }

    public function test_the_listing_can_be_filtered_by_status(): void
    {
        $service = app(TeamService::class);
        $service->setStatus($this->farm, $this->manager, $this->agent, 'inactive');

        $inactive = $service->listing($this->farm, $this->manager, 'inactive')['members']->pluck('id')->all();
        $active = $service->listing($this->farm, $this->manager, 'active')['members']->pluck('id')->all();

        $this->assertSame([$this->agent->id], $inactive);
        $this->assertSame([$this->manager->id], $active);
    }
}
