<?php

namespace App\Listeners;

use App\Events\CompostBatchApproved;
use App\Models\AuditLog;

class LogCompostApproval
{
    public function handle(CompostBatchApproved $event): void
    {
        $batch = $event->batch;

        AuditLog::create([
            'farm_id' => $batch->farm_id,
            'actor_user_id' => $batch->approved_by,
            'action' => 'compost.approved',
            'entity_type' => 'compost_batch',
            'entity_id' => (string) $batch->id,
            'old_values' => ['status' => 'to_check'],
            'new_values' => [
                'status' => $batch->status->value,
                'code' => $batch->code,
                'quantity' => $batch->produced_quantity,
                'approved_at' => $batch->approved_at?->toIso8601String(),
            ],
            'ip_address' => request()?->ip(),
            'occurred_at' => now(),
        ]);
    }
}
