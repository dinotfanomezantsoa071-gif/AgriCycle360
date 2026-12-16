<?php

namespace App\Models;

use App\Enums\CheckResult;
use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompostCheck extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'compost_batch_id', 'checked_by', 'checked_at',
        'temperature_c', 'humidity_pct', 'ph', 'result', 'observation',
    ];

    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
            'temperature_c' => 'decimal:2',
            'humidity_pct' => 'decimal:2',
            'ph' => 'decimal:2',
            'result' => CheckResult::class,
        ];
    }

    public function compostBatch(): BelongsTo
    {
        return $this->belongsTo(CompostBatch::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
