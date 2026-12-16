<?php

namespace App\Notifications;

use App\Models\CompostBatch;
use Illuminate\Notifications\Notification;

class CompostBatchToCheckNotification extends Notification
{
    public function __construct(public CompostBatch $batch) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'compost_to_check',
            'farm_id' => $this->batch->farm_id,
            'batch_id' => $this->batch->id,
            'code' => $this->batch->code,
            'message' => "Le lot {$this->batch->code} a atteint sa date de maturation : un contrôle est nécessaire.",
        ];
    }
}
