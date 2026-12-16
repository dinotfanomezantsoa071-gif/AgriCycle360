<?php

namespace App\Models;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'stock_item_id', 'compost_batch_id', 'campaign_id', 'performed_by',
        'movement_type', 'direction', 'quantity', 'movement_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => MovementType::class,
            'direction' => MovementDirection::class,
            'quantity' => 'decimal:3',
            'movement_date' => 'datetime',
        ];
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    public function compostBatch(): BelongsTo
    {
        return $this->belongsTo(CompostBatch::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
