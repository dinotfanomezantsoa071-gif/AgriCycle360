<?php

namespace App\Models;

use App\Enums\StockCategory;
use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockItem extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'sku', 'name', 'category', 'unit', 'current_quantity', 'minimum_threshold', 'status'];

    protected function casts(): array
    {
        return [
            'category' => StockCategory::class,
            'current_quantity' => 'decimal:3',
            'minimum_threshold' => 'decimal:3',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function compostBatch(): HasOne
    {
        return $this->hasOne(CompostBatch::class);
    }

    public function isBelowThreshold(): bool
    {
        return (float) $this->current_quantity < (float) $this->minimum_threshold;
    }
}
