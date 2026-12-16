<?php

namespace App\Http\Controllers;

use App\Enums\FarmRole;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\ChangeMemberRoleRequest;
use App\Http\Requests\ChangeMemberStatusRequest;
use App\Http\Requests\InviteMemberRequest;
use App\Models\Farm;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TeamController extends Controller
{
    public function __construct(private TeamService $service) {}

    public function index(Request $request, Farm $farm)
    {
        // RM09 : toute la page est réservée au responsable (403 pour un agent)
        Gate::authorize('manageMembers', $farm);

        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $data = $this->service->listing($farm, $request->user(), $status);

        return view('team.index', [
            'farm' => $farm,
            'status' => $status,
            'members' => $data['members'],
            'counts' => $data['counts'],
        ]);
    }

    public function invite(InviteMemberRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();
        $role = FarmRole::from($data['role']);

        try {
            $result = $this->service->invite($farm, $request->user(), $data['email'], $data['name'] ?? null, $role);
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $member = $result['member'];
        $message = match (true) {
            $result['created'] => "Compte créé pour {$member->name} : {$role->label()}.",
            $result['reactivated'] => "{$member->name} est de nouveau membre de l'exploitation : {$role->label()}.",
            default => "{$member->name} a été ajouté à l'exploitation : {$role->label()}.",
        };

        $redirect = redirect()->route('team.index', $farm)->with('success', $message);

        // Le mot de passe temporaire n'existe que dans cette réponse : il ne sera plus jamais affiché
        if ($result['password']) {
            $redirect->with('invited', [
                'name' => $member->name,
                'email' => $member->email,
                'role' => $role->label(),
                'password' => $result['password'],
            ]);
        }

        return $redirect;
    }

    public function role(ChangeMemberRoleRequest $request, Farm $farm, int $member): RedirectResponse
    {
        // Le membre est cherché DANS l'exploitation de l'URL : une autre personne donne 404 (RM01)
        $target = $farm->users()->where('users.id', $member)->firstOrFail();
        $role = FarmRole::from($request->validated('role'));

        try {
            $this->service->changeRole($farm, $request->user(), $target, $role);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Rôle de {$target->name} modifié : {$role->label()}.");
    }

    public function status(ChangeMemberStatusRequest $request, Farm $farm, int $member): RedirectResponse
    {
        $target = $farm->users()->where('users.id', $member)->firstOrFail();
        $status = $request->validated('status');

        try {
            $this->service->setStatus($farm, $request->user(), $target, $status);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $status === 'active'
            ? "{$target->name} a de nouveau accès à l'exploitation."
            : "{$target->name} n'a plus accès à l'exploitation. Son historique est conservé.");
    }
}
