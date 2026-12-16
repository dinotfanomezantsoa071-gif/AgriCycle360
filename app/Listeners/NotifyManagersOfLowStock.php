<?php

namespace App\Listeners;

use App\Events\StockBelowThreshold;
use App\Notifications\LowStockNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

class NotifyManagersOfLowStock implements ShouldQueue
{
    public function handle(StockBelowThreshold $event): void
    {
        $managers = $event->item->farm->managers()->get();

        Notification::send($managers, new LowStockNotification($event->item));
    }
}
