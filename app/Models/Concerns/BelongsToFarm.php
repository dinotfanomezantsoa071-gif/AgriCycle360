<?php

namespace App\Models\Concerns;

use App\Models\Farm;
use App\Services\DashboardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

trait BelongsToFarm
{
    // Toute création, modification ou suppression d'un enregistrement de l'exploitation
    // invalide son cache de tableau de bord, mais seulement APRÈS le commit de la transaction.
    protected static function bootBelongsToFarm(): void
    {
        $flush = function ($model) {
            $farmId = $model->farm_id;
            if ($farmId) {
                DB::afterCommit(fn () => DashboardService::forget((int) $farmId));
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    // Utilisation : StockItem::forFarm($farm)->get()
    public function scopeForFarm(Builder $query, Farm|int $farm): Builder
    {
        return $query->where($this->getTable().'.farm_id', $farm instanceof Farm ? $farm->id : $farm);
    }
}
