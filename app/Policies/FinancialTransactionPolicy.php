<?php

namespace App\Policies;

use App\Enums\FarmRole;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\User;

class FinancialTransactionPolicy
{
    // Enregistrer une transaction : responsable de l'exploitation uniquement
    public function record(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    // Consulter les totaux et la marge
    public function viewSummary(User $user, Farm $farm): bool
    {
        return $user->roleInFarm($farm) === FarmRole::Manager;
    }

    // Annuler une transaction par écriture inverse
    public function reverse(User $user, FinancialTransaction $transaction): bool
    {
        return $user->roleInFarm($transaction->farm_id) === FarmRole::Manager;
    }
}
