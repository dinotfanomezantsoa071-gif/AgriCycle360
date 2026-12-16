<?php

namespace App\Models;

use App\Enums\UnitType;
use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionUnit extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'code', 'name', 'unit_type', 'capacity_value', 'capacity_unit', 'location', 'status'];

    protected function casts(): array
    {
        return ['unit_type' => UnitType::class, 'capacity_value' => 'decimal:2'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }
}
