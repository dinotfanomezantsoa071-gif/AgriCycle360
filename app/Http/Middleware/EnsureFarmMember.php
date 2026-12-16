<?php

namespace App\Http\Middleware;

use App\Models\Farm;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFarmMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $farm = $request->route('farm');
        if (! $farm instanceof Farm) {
            $farm = Farm::find($farm);
        }

        $user = $request->user();

        // Membre ACTIF d'une exploitation ACTIVE. Même l'admin plateforme doit être membre.
        $isMember = $user && $farm
            && $farm->status === 'active'
            && $user->farms()->where('farms.id', $farm->id)->wherePivot('status', 'active')->exists();

        abort_unless($isMember, 403, "Vous n'avez pas accès à cette exploitation.");

        // On garde le rôle pour les contrôleurs et les Policies
        $request->attributes->set('farm_role', $user->roleInFarm($farm));

        return $next($request);
    }
}
