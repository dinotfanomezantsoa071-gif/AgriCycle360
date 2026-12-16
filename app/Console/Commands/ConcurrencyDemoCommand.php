<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class ConcurrencyDemoCommand extends Command
{
    protected $signature = 'agricycle:concurrency-demo
        {--workers=6 : nombre de processus simultanés}
        {--quantity=30 : quantité demandée par processus (kg)}
        {--stock=100 : stock initial du lot (kg)}
        {--delay=6 : secondes laissées aux processus pour démarrer}';

    protected $description = 'Prouve que plusieurs processus simultanés ne peuvent pas consommer plus que le stock';

    public function handle(CompostService $compost): int
    {
        $workers = max(2, (int) $this->option('workers'));
        $quantity = (string) $this->option('quantity');
        $stock = (string) $this->option('stock');

        if (! is_numeric($quantity) || ! is_numeric($stock) || bccomp($quantity, '0', 3) <= 0 || bccomp($stock, '0', 3) <= 0) {
            $this->error('Les quantités doivent être des nombres positifs.');

            return self::FAILURE;
        }

        // ---------- Données de démonstration (une exploitation dédiée) ----------
        $this->info('Préparation des données...');
        $tag = now()->format('His').random_int(10, 99);

        $farm = Farm::create(['name' => "Démo concurrence {$tag}", 'location' => 'Test', 'farm_type' => 'mixed']);
        $manager = User::create(['name' => 'Responsable démo', 'email' => "demo-manager-{$tag}@agricycle.test", 'password' => 'password']);
        $agent = User::create(['name' => 'Agent démo', 'email' => "demo-agent-{$tag}@agricycle.test", 'password' => 'password']);
        $farm->users()->attach($manager->id, ['role' => 'manager', 'status' => 'active']);
        $farm->users()->attach($agent->id, ['role' => 'agent', 'status' => 'active']);

        $batch = $compost->create($farm, $agent, "CONC-{$tag}", now()->subDays(40), now()->subDay(), $stock);
        $compost->markAsToCheck($batch);
        $compost->recordCheck($batch, $agent, ['result' => 'accepted', 'ph' => '7']);
        $compost->approve($batch, $manager);

        $unit = ProductionUnit::create(['farm_id' => $farm->id, 'code' => 'CONC', 'name' => 'Parcelle test', 'unit_type' => 'plot']);
        $campaign = Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $unit->id, 'name' => 'Campagne test',
            'production_name' => 'Test', 'start_date' => now()->toDateString(),
            'expected_end_date' => now()->addDays(30)->toDateString(), 'created_by' => $manager->id,
        ]);

        $this->line("Lot {$batch->code} : {$stock} kg en stock. {$workers} processus demandent chacun {$quantity} kg en même temps.");

        // ---------- Lancement simultané ----------
        $startAt = microtime(true) + (float) $this->option('delay');
        $processes = [];
        for ($i = 1; $i <= $workers; $i++) {
            $process = new Process([
                PHP_BINARY, base_path('artisan'), 'agricycle:consume-compost',
                (string) $batch->id, (string) $campaign->id, (string) $agent->id, $quantity,
                '--at='.sprintf('%.4f', $startAt),
            ]);
            $process->setTimeout(180);
            $process->start();
            $processes[$i] = $process;
        }

        $this->line('Processus lancés, ils démarrent tous au même instant...');

        $results = [];
        foreach ($processes as $i => $process) {
            $process->wait();
            $lines = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput()))));
            $data = $lines ? json_decode(end($lines), true) : null;

            $results[$i] = is_array($data)
                ? $data
                : ['ok' => false, 'error' => true, 'message' => 'Aucune réponse : '.trim($process->getErrorOutput())];
        }

        // ---------- Vérification ----------
        $this->newLine();
        $this->table(
            ['#', 'Résultat', 'Détail'],
            collect($results)->map(fn ($r, $i) => [$i, $r['ok'] ? 'ACCEPTÉ' : (! empty($r['error']) ? 'ERREUR' : 'REFUSÉ'), $r['message'] ?? ''])->all()
        );

        $accepted = collect($results)->where('ok', true)->count();
        $errors = collect($results)->filter(fn ($r) => ! empty($r['error']))->count();
        $remaining = (string) $batch->stockItem()->value('current_quantity');
        $movements = StockMovement::where('compost_batch_id', $batch->id)->where('movement_type', 'consumption');
        $movementCount = (clone $movements)->count();
        $consumed = (string) ((clone $movements)->sum('quantity') ?: '0');
        $expected = min($workers, (int) bcdiv($stock, $quantity, 0));

        $checks = [
            'Le stock restant n\'est jamais négatif' => bccomp($remaining, '0', 3) >= 0,
            'Consommé + restant = stock initial' => bccomp(bcadd($consumed, $remaining, 3), bcadd($stock, '0', 3), 3) === 0,
            'Chaque consommation acceptée a laissé une trace' => $accepted === $movementCount,
            "Exactement {$expected} consommation(s) acceptée(s)" => $accepted === $expected,
            'Aucune erreur technique (deadlock, etc.)' => $errors === 0,
        ];

        $this->newLine();
        $this->line("Stock initial {$stock} kg · consommé {$consumed} kg · restant {$remaining} kg");
        foreach ($checks as $label => $ok) {
            $ok ? $this->info("  OK      {$label}") : $this->error("  ECHEC   {$label}");
        }

        $allOk = ! in_array(false, $checks, true);
        $allOk
            ? $this->info("\nLa concurrence est maîtrisée : verrou lockForUpdate + transaction.")
            : $this->error("\nAu moins une vérification a échoué.");

        return $allOk ? self::SUCCESS : self::FAILURE;
    }
}
