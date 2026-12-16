<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompostComponent extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'compost_batch_id', 'stock_item_id', 'material_name', 'quantity', 'unit'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function compostBatch(): BelongsTo
    {
        return $this->belongsTo(CompostBatch::class);
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
