<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Models\User;

class ProductionOutputPolicy
{
    public function viewAny(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) !== null;
    }

    public function record(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) !== null;
    }

    // Annuler une saisie : responsable uniquement
    public function annul(User $user, ProductionOutput $output): bool
    {
        return $user->roleInFarm($output->farm_id) === FarmRole::Manager;
    }
}
