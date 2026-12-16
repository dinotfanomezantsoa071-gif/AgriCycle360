<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToFarm;

    public $timestamps = false; // la table n'a que occurred_at

    protected $fillable = [
        'farm_id', 'actor_user_id', 'action', 'entity_type', 'entity_id',
        'old_values', 'new_values', 'ip_address', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'occurred_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
