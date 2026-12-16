<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionOutput extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'campaign_id', 'recorded_by', 'product_name', 'quantity', 'unit', 'produced_at',
        'annulled_at', 'annulled_by', 'annul_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'produced_at' => 'date',
            'annulled_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function annuller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annulled_by');
    }
}
