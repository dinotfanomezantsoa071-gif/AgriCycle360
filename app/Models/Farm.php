<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Farm extends Model
{
    protected $fillable = ['name', 'location', 'farm_type', 'total_area', 'area_unit', 'status'];

    protected function casts(): array
    {
        return ['total_area' => 'decimal:2'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'status', 'joined_at']);
    }

    public function productionUnits(): HasMany
    {
        return $this->hasMany(ProductionUnit::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class);
    }

    public function compostBatches(): HasMany
    {
        return $this->hasMany(CompostBatch::class);
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    public function cropRotationRules(): HasMany
    {
        return $this->hasMany(CropRotationRule::class);
    }

    public function productionOutputs(): HasMany
    {
        return $this->hasMany(ProductionOutput::class);
    }

    public function managers(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'manager')->wherePivot('status', 'active');
    }
}
