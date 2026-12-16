<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\User;

class CropRotationRulePolicy
{
    // Créer, activer ou désactiver une règle : responsable de l'exploitation uniquement
    public function manage(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }
}
