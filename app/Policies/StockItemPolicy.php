<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\User;

class StockItemPolicy
{
    // Créer un article : responsable uniquement
    public function create(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    public function view(User $user, StockItem $item): bool
    {
        return $user->roleInFarm($item->farm_id) !== null;
    }

    // Entrée, sortie, utilisation : tout membre actif (l'agent fait le quotidien)
    public function move(User $user, StockItem $item): bool
    {
        return $user->roleInFarm($item->farm_id) !== null;
    }

    // Ajustement (correction d'inventaire) : responsable uniquement
    public function adjust(User $user, StockItem $item): bool
    {
        return $user->roleInFarm($item->farm_id) === FarmRole::Manager;
    }
}
