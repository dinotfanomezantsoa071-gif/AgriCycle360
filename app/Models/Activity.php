<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'campaign_id', 'performed_by', 'activity_type', 'description', 'activity_date', 'cost',
        'annulled_at', 'annulled_by', 'annul_reason',
    ];

    protected function casts(): array
    {
        return ['activity_date' => 'datetime', 'cost' => 'decimal:2', 'annulled_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function annuller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annulled_by');
    }

    public function isAnnulled(): bool
    {
        return $this->annulled_at !== null;
    }
}
