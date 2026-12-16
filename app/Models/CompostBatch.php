<?php

namespace App\Models;

use App\Enums\CompostStatus;
use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompostBatch extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'stock_item_id', 'code', 'created_by', 'approved_by', 'start_date',
        'expected_maturity_date', 'produced_quantity', 'status', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expected_maturity_date' => 'date',
            'produced_quantity' => 'decimal:3',
            'approved_at' => 'datetime',
            'status' => CompostStatus::class,
        ];
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function components(): HasMany
    {
        return $this->hasMany(CompostComponent::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(CompostCheck::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    // RM02 : la date prévue de maturation est atteinte
    public function isMature(): bool
    {
        return $this->expected_maturity_date->lte(today());
    }

    // Utilisable = validé par le responsable ET mûr (le stock suffisant est vérifié par le service)
    public function canBeUsed(): bool
    {
        return $this->status === CompostStatus::Approved && $this->isMature();
    }
}
