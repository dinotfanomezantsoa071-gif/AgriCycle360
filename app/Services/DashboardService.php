<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\CompostStatus;
use App\Enums\StockCategory;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

// Statistiques du tableau de bord, mises en cache PAR EXPLOITATION.
// La durée de vie (10 min) n'est qu'un filet de sécurité : l'invalidation est déclenchée par les modifications.
class DashboardService
{
    public const TTL = 600;

    private const PARTS = ['stats', 'pipeline', 'finance'];

    public static function key(int $farmId, string $part): string
    {
        return "farm:{$farmId}:dashboard:{$part}";
    }

    public static function forget(int $farmId): void
    {
        foreach (self::PARTS as $part) {
            Cache::forget(self::key($farmId, $part));
        }
    }

    public function stats(Farm $farm): array
    {
        return Cache::remember(self::key($farm->id, 'stats'), self::TTL, fn () => [
            'campaigns_active' => Campaign::forFarm($farm)->where('status', CampaignStatus::InProgress->value)->count(),
            'units' => ProductionUnit::forFarm($farm)->where('status', 'active')->count(),
            'compost_available' => (string) StockItem::forFarm($farm)
                ->where('category', StockCategory::Compost->value)->sum('current_quantity'),
            'to_check' => CompostBatch::forFarm($farm)->where('status', CompostStatus::ToCheck->value)->count(),
        ]);
    }

    // Nombre de lots par statut : ['maturing' => 2, 'approved' => 1, ...]
    public function pipeline(Farm $farm): array
    {
        return Cache::remember(self::key($farm->id, 'pipeline'), self::TTL, fn () => CompostBatch::forFarm($farm)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all());
    }

    // À n'appeler que pour un responsable : FinanceService::summary vérifie l'autorisation (RM09)
    public function finance(Farm $farm, User $user): array
    {
        return Cache::remember(self::key($farm->id, 'finance'), self::TTL,
            fn () => app(FinanceService::class)->summary($farm, $user));
    }
}
