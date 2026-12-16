<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class CropRotationRule extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'previous_family', 'next_family', 'minimum_interval_days',
        'severity', 'is_blocking', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_blocking' => 'boolean', 'is_active' => 'boolean'];
    }
}
