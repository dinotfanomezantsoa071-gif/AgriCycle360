<?php

namespace App\Jobs;

use App\Enums\CompostStatus;
use App\Models\CompostBatch;
use App\Services\CompostService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Job système : il parcourt TOUTES les exploitations (ce n'est pas une requête d'un utilisateur)
class CheckCompostMaturityJob implements ShouldQueue
{
    use Queueable;

    public function handle(CompostService $service): void
    {
        CompostBatch::where('status', CompostStatus::Maturing->value)
            ->whereDate('expected_maturity_date', '<=', today())
            ->chunkById(100, function ($batches) use ($service) {
                foreach ($batches as $batch) {
                    $service->markAsToCheck($batch);
                }
            });
    }
}
