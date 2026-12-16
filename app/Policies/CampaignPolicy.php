<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\User;

class CampaignPolicy
{
    // Seul le responsable crée une campagne (et peut donc déroger à une règle de rotation)
    public function create(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    // Démarrer, terminer ou annuler une campagne
    public function update(User $user, Campaign $campaign): bool
    {
        return $user->roleInFarm($campaign->farm_id) === FarmRole::Manager;
    }
}
