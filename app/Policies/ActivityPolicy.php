<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Activity;
use App\Models\Farm;
use App\Models\User;

class ActivityPolicy
{
    // Consulter et enregistrer : tout membre actif de l'exploitation
    public function viewAny(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) !== null;
    }

    public function record(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) !== null;
    }

    // RM09 : le coût est une donnée financière, réservée au responsable
    public function viewCost(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    public function setCost(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    // Annuler une saisie : responsable uniquement
    public function annul(User $user, Activity $activity): bool
    {
        return $user->roleInFarm($activity->farm_id) === FarmRole::Manager;
    }
}
