<?php

namespace App\Listeners;

use App\Enums\CompostStatus;
use App\Events\CompostBatchReachedMaturity;
use App\Notifications\CompostBatchToCheckNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

// ShouldQueue : exécuté en arrière-plan par le worker de la file d'attente
class NotifyManagersOfBatchToCheck implements ShouldQueue
{
    public function handle(CompostBatchReachedMaturity $event): void
    {
        $batch = $event->batch;

        // Le lot a pu être validé ou refusé avant que le worker s'exécute : une alerte serait périmée
        if ($batch->status !== CompostStatus::ToCheck) {
            return;
        }

        $managers = $batch->farm->managers()->get();

        Notification::send($managers, new CompostBatchToCheckNotification($batch));
    }
}
