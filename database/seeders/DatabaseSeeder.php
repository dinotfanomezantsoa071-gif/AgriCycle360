<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Données FICTIVES de démonstration. Mot de passe de tous : "password"
        $admin = User::create(['name' => 'Admin Plateforme', 'email' => 'admin@agricycle.test',
            'password' => 'password', 'platform_role' => PlatformRole::PlatformAdmin->value]);
        $dinot = User::create(['name' => 'Dinot', 'email' => 'dinot@agricycle.test', 'password' => 'password']);
        $rina = User::create(['name' => 'Rina', 'email' => 'rina@agricycle.test', 'password' => 'password']);
        $hery = User::create(['name' => 'Hery', 'email' => 'hery@agricycle.test', 'password' => 'password']);

        $farmA = Farm::create(['name' => 'Ferme A', 'location' => 'Antananarivo', 'farm_type' => 'mixed']);
        $farmB = Farm::create(['name' => 'Ferme B', 'location' => 'Antsirabe', 'farm_type' => 'mixed']);

        // Dinot : responsable dans A, agent dans B (rôle différent selon l'exploitation)
        $farmA->users()->attach($dinot->id, ['role' => 'manager', 'status' => 'active']);
        $farmB->users()->attach($dinot->id, ['role' => 'agent', 'status' => 'active']);
        $farmA->users()->attach($rina->id, ['role' => 'agent', 'status' => 'active']);
        $farmB->users()->attach($hery->id, ['role' => 'manager', 'status' => 'active']);
        // L'admin n'est membre d'aucune exploitation : il n'a PAS accès à leurs données

        $this->call(DemoDataSeeder::class);
    }
}
