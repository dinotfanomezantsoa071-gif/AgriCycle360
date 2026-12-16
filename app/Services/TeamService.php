<?php

namespace App\Services;

use App\Enums\FarmRole;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TeamService
{
    /**
     * Membres de l'exploitation (actifs et désactivés) et compteurs. $status : 'active', 'inactive' ou null.
     */
    public function listing(Farm $farm, User $user, ?string $status = null): array
    {
        Gate::forUser($user)->authorize('manageMembers', $farm);

        $all = $farm->users()->orderBy('users.name')->get();
        $active = $all->filter(fn ($m) => $m->pivot->status === 'active');

        $counts = [
            'all' => $all->count(),
            'active' => $active->count(),
            'managers' => $active->filter(fn ($m) => $m->pivot->role === FarmRole::Manager->value)->count(),
            'agents' => $active->filter(fn ($m) => $m->pivot->role === FarmRole::Agent->value)->count(),
            'inactive' => $all->count() - $active->count(),
        ];

        $members = in_array($status, ['active', 'inactive'], true)
            ? $all->filter(fn ($m) => $m->pivot->status === $status)->values()
            : $all->values();

        return compact('members', 'counts');
    }

    /**
     * Invitation : ajoute un compte existant, réactive une ancienne adhésion ou crée un nouveau compte
     * avec un mot de passe temporaire (renvoyé UNE fois, jamais journalisé).
     * Retour : ['member' => User, 'created' => bool, 'reactivated' => bool, 'password' => ?string]
     */
    public function invite(Farm $farm, User $actor, string $email, ?string $name, FarmRole $role): array
    {
        Gate::forUser($actor)->authorize('manageMembers', $farm);

        $email = mb_strtolower(trim($email));
        $name = $name !== null ? trim($name) : null;

        return DB::transaction(function () use ($farm, $actor, $email, $name, $role) {
            $this->lockAndCheckActor($farm, $actor);

            $existing = User::where('email', $email)->first();
            $password = null;
            $created = false;
            $reactivated = false;

            if ($existing) {
                if ($existing->status !== 'active') {
                    throw new BusinessRuleException("Le compte de {$existing->name} est désactivé sur la plateforme : il ne peut pas être invité.");
                }

                $membership = $farm->users()->where('users.id', $existing->id)->first();

                if ($membership && $membership->pivot->status === 'active') {
                    throw new BusinessRuleException("{$existing->name} est déjà membre actif de cette exploitation.");
                }

                if ($membership) {
                    $farm->users()->updateExistingPivot($existing->id, ['role' => $role->value, 'status' => 'active']);
                    $reactivated = true;
                } else {
                    $farm->users()->attach($existing->id, ['role' => $role->value, 'status' => 'active', 'joined_at' => now()]);
                }

                $member = $existing;
            } else {
                if ($name === null || $name === '') {
                    throw new BusinessRuleException('Le nom est obligatoire pour créer un nouveau compte.');
                }

                $password = Str::password(12, symbols: false);
                $member = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password, // haché automatiquement par le cast du modèle
                    'platform_role' => 'user',
                    'status' => 'active',
                ]);
                $created = true;

                $farm->users()->attach($member->id, ['role' => $role->value, 'status' => 'active', 'joined_at' => now()]);
            }

            $this->audit($farm, $actor, $reactivated ? 'member.reactivated' : 'member.invited', $member,
                null, ['role' => $role->value, 'account_created' => $created]);

            return compact('member', 'created', 'reactivated', 'password');
        });
    }

    public function changeRole(Farm $farm, User $actor, User $target, FarmRole $role): void
    {
        Gate::forUser($actor)->authorize('manageMembers', $farm);

        DB::transaction(function () use ($farm, $actor, $target, $role) {
            $this->lockAndCheckActor($farm, $actor);
            $this->assertNotSelf($actor, $target);

            $membership = $this->membership($farm, $target);
            $current = $membership->pivot->role;

            if ($current === $role->value) {
                throw new BusinessRuleException("{$target->name} a déjà le rôle « {$role->label()} ».");
            }

            // On ne retire pas le rôle de responsable au dernier responsable actif
            if ($current === FarmRole::Manager->value && $membership->pivot->status === 'active') {
                $this->assertAnotherActiveManager($farm, $target);
            }

            $farm->users()->updateExistingPivot($target->id, ['role' => $role->value]);

            $this->audit($farm, $actor, 'member.role_changed', $target, ['role' => $current], ['role' => $role->value]);
        });
    }

    // $status : 'active' ou 'inactive'
    public function setStatus(Farm $farm, User $actor, User $target, string $status): void
    {
        Gate::forUser($actor)->authorize('manageMembers', $farm);

        if (! in_array($status, ['active', 'inactive'], true)) {
            throw new BusinessRuleException('Statut invalide.');
        }

        DB::transaction(function () use ($farm, $actor, $target, $status) {
            $this->lockAndCheckActor($farm, $actor);
            $this->assertNotSelf($actor, $target);

            $membership = $this->membership($farm, $target);
            $current = $membership->pivot->status;

            if ($current === $status) {
                throw new BusinessRuleException($status === 'active'
                    ? "{$target->name} est déjà actif."
                    : "{$target->name} est déjà désactivé.");
            }

            if ($status === 'inactive' && $membership->pivot->role === FarmRole::Manager->value) {
                $this->assertAnotherActiveManager($farm, $target);
            }

            if ($status === 'active' && $membership->status !== 'active') {
                throw new BusinessRuleException("Le compte de {$target->name} est désactivé sur la plateforme : impossible de le réactiver ici.");
            }

            $farm->users()->updateExistingPivot($target->id, ['status' => $status]);

            $this->audit($farm, $actor, $status === 'active' ? 'member.activated' : 'member.deactivated', $target,
                ['status' => $current], ['status' => $status]);
        });
    }

    // Verrou sur la ligne de l'exploitation : les changements d'équipe sont sérialisés,
    // puis on revérifie que l'acteur est TOUJOURS responsable (il a pu être rétrogradé entre-temps).
    private function lockAndCheckActor(Farm $farm, User $actor): void
    {
        Farm::whereKey($farm->id)->lockForUpdate()->firstOrFail();

        if ($actor->roleInFarm($farm) !== FarmRole::Manager) {
            throw new BusinessRuleException("Vous n'êtes plus responsable de cette exploitation.");
        }
    }

    private function assertNotSelf(User $actor, User $target): void
    {
        if ($actor->id === $target->id) {
            throw new BusinessRuleException(
                'Vous ne pouvez pas modifier votre propre rôle ou statut. Demandez à un autre responsable.'
            );
        }
    }

    private function membership(Farm $farm, User $target): User
    {
        $membership = $farm->users()->where('users.id', $target->id)->first();

        if (! $membership) {
            throw new BusinessRuleException("Cette personne n'est pas membre de l'exploitation.");
        }

        return $membership;
    }

    // Invariant : une exploitation garde toujours au moins un responsable actif (compte actif lui aussi)
    private function assertAnotherActiveManager(Farm $farm, User $target): void
    {
        $others = $farm->users()
            ->wherePivot('role', FarmRole::Manager->value)
            ->wherePivot('status', 'active')
            ->where('users.status', 'active')
            ->where('users.id', '!=', $target->id)
            ->count();

        if ($others < 1) {
            throw new BusinessRuleException('Une exploitation doit toujours garder au moins un responsable actif.');
        }
    }

    private function audit(Farm $farm, User $actor, string $action, User $target, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'farm_id' => $farm->id,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'entity_type' => 'user',
            'entity_id' => (string) $target->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()?->ip(),
            'occurred_at' => now(),
        ]);
    }
}
