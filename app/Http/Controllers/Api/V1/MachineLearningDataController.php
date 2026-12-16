<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\CompostComponent;
use App\Models\Farm;
use App\Models\StockItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MachineLearningDataController extends Controller
{
    public function export(Request $request): JsonResponse
    {
        $token = (string) $request->header('X-ML-Service-Token', '');
        $expected = (string) config('ml.service_token');

        if ($expected === '' || ! hash_equals($expected, $token)) {
            return response()->json(['error' => 'UNAUTHORIZED_SERVICE'], 401);
        }

        $validated = $request->validate([
            'domain' => ['required', 'string', 'in:compost,compost_maturation,inventory,agriculture,farms,waste'],
            'farm_id' => ['required', 'integer', 'exists:farms,id'],
            'since' => ['nullable', 'date'],
        ]);

        $farm = Farm::findOrFail((int) $validated['farm_id']);

        $data = match ($validated['domain']) {
            'compost' => $this->compost($farm, $validated['since'] ?? null),
            'compost_maturation' => $this->compost($farm, $validated['since'] ?? null),
            'inventory' => $this->inventory($farm, $validated['since'] ?? null),
            'agriculture' => $this->agriculture($farm, $validated['since'] ?? null),
            'farms' => [[
                'farm_id' => $farm->id,
                'surface_ha' => (float) $farm->total_area,
                'annual_production_t' => (float) $farm->productionOutputs()->sum('quantity'),
                'farm_type' => $farm->farm_type,
                'resource_score' => null,
                'activity_score' => null,
                'campaign_count' => $farm->campaigns()->count(),
                'stock_item_count' => $farm->stockItems()->count(),
            ]],
            'waste' => $this->waste($farm, $validated['since'] ?? null),
        };

        return response()->json([
            'domain' => $validated['domain'],
            'farm_id' => $farm->id,
            'synced_at' => now()->toIso8601String(),
            'source' => 'laravel',
            'data' => $data,
        ]);
    }

    private function compost(Farm $farm, ?string $since): array
    {
        return CompostBatch::forFarm($farm)->with(['components', 'checks'])
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
            ->get()->map(function (CompostBatch $batch) {
                $latestCheck = $batch->checks->sortByDesc('checked_at')->first();

                return [
                    'batch_id' => $batch->id,
                    'temperature_c' => $latestCheck?->temperature_c,
                    'humidity_pct' => $latestCheck?->humidity_pct,
                    'ph' => $latestCheck?->ph,
                    'duration_days' => $batch->start_date?->diffInDays($batch->expected_maturity_date),
                    'material_type' => $batch->components->first()?->material_name,
                    'quality' => $latestCheck?->result,
                    'status' => $batch->status->value,
                    'start_date' => $batch->start_date?->toDateString(),
                    'remaining_days' => $batch->expected_maturity_date?->diffInDays(now(), false) * -1,
                ];
            })->all();
    }

    private function inventory(Farm $farm, ?string $since): array
    {
        return StockItem::forFarm($farm)->with(['movements' => fn ($query) => $query
            ->when($since, fn ($q) => $q->where('movement_date', '>=', $since))
            ->orderBy('movement_date')])
            ->get()->map(function (StockItem $item) {
                $entries = $item->movements->where('direction', 'in')->sum(fn ($movement) => (float) $movement->quantity);
                $outputs = $item->movements->where('direction', 'out')->sum(fn ($movement) => (float) $movement->quantity);

                return [
                    'item_id' => $item->id,
                    'initial_stock' => max(0, (float) $item->current_quantity - $entries + $outputs),
                    'entries' => (float) $entries,
                    'outputs' => (float) $outputs,
                    'consumption_history' => (float) $outputs,
                    'product_type' => $item->category->value,
                    'period' => now()->month,
                    'usage_frequency' => $item->movements->count() / 12,
                    'future_stock' => (float) $item->current_quantity,
                ];
            })->all();
    }

    private function waste(Farm $farm, ?string $since): array
    {
        return CompostComponent::query()
            ->where('farm_id', $farm->id)
            ->whereRaw('LOWER(unit) = ?', ['kg'])
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
            ->with('stockItem')
            ->get()
            ->map(fn (CompostComponent $component) => [
                'waste_id' => $component->id,
                'waste_type' => $component->material_name,
                'quantity_kg' => (float) $component->quantity,
                'humidity_pct' => null,
                'origin' => $component->stockItem?->category?->value ?? 'direct',
            ])->all();
    }

    private function agriculture(Farm $farm, ?string $since): array
    {
        return Campaign::forFarm($farm)->with('productionOutputs')
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
            ->get()->map(function (Campaign $campaign) {
                $quantity = $campaign->productionOutputs
                    ->whereNull('annulled_at')
                    ->sum(fn ($output) => (float) $output->quantity);

                $area = $campaign->productionUnit?->capacity_unit === 'ha'
                    ? (float) $campaign->productionUnit->capacity_value
                    : 0.0;

                return [
                    'campaign_id' => $campaign->id,
                    'area_ha' => $area,
                    'crop' => $campaign->production_name,
                    'season' => $campaign->start_date?->month >= 4 && $campaign->start_date->month <= 10 ? 'dry' : 'rainy',
                    'seeds_kg' => null,
                    'fertilizer_kg' => null,
                    'irrigation_index' => null,
                    'yield_t_ha' => $area > 0 ? $quantity / $area : null,
                ];
            })->all();
    }
}
