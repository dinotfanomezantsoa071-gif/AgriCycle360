<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\User;

class CompostBatchPolicy
{
    // Tout membre actif de l'exploitation (manager ou agent)
    public function create(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) !== null;
    }

    public function view(User $user, CompostBatch $batch): bool
    {
        return $user->roleInFarm($batch->farm_id) !== null;
    }

    public function recordCheck(User $user, CompostBatch $batch): bool
    {
        return $user->roleInFarm($batch->farm_id) !== null;
    }

    public function useCompost(User $user, CompostBatch $batch): bool
    {
        return $user->roleInFarm($batch->farm_id) !== null;
    }

    // RM03 : seul le responsable de CETTE exploitation valide ou refuse
    public function approve(User $user, CompostBatch $batch): bool
    {
        return $user->roleInFarm($batch->farm_id) === FarmRole::Manager;
    }

    public function reject(User $user, CompostBatch $batch): bool
    {
        return $user->roleInFarm($batch->farm_id) === FarmRole::Manager;
    }
}
