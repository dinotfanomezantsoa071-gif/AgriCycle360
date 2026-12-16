<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\User;

class FarmPolicy
{
    // RM09 : gérer l'équipe est réservé au responsable de L'exploitation
    public function manageMembers(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }
}
