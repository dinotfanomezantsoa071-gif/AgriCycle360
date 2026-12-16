<?php

namespace App\Events;

use App\Models\StockItem;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StockBelowThreshold
{
    use Dispatchable, SerializesModels;

    public function __construct(public StockItem $item) {}
}
