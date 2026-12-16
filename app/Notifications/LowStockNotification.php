<?php

namespace App\Notifications;

use App\Models\StockItem;
use Illuminate\Notifications\Notification;

class LowStockNotification extends Notification
{
    public function __construct(public StockItem $item) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'low_stock',
            'farm_id' => $this->item->farm_id,
            'stock_item_id' => $this->item->id,
            'name' => $this->item->name,
            'message' => "Stock bas : {$this->item->name} ({$this->item->current_quantity} {$this->item->unit}, seuil {$this->item->minimum_threshold}).",
        ];
    }
}
