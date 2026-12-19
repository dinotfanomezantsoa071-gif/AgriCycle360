<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FarmRole;
use App\Http\Controllers\Controller;
use App\Models\Farm;
use App\Services\MachineLearningClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeatherController extends Controller
{
    public function __construct(private MachineLearningClient $ml) {}

    public function summary(Farm $farm): JsonResponse
    {
        return $this->proxy($this->ml->get('weather/summary/?farm_id='.$farm->id));
    }

    public function status(Farm $farm): JsonResponse
    {
        return $this->proxy($this->ml->get('weather/status/?farm_id='.$farm->id));
    }

    public function history(Request $request, Farm $farm): JsonResponse
    {
        $rules = [
            'data_type' => ['sometimes', 'string', 'in:current,forecast,air_quality'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'between:1,500'],
        ];
        if ($request->filled('start_at') && $request->filled('end_at')) {
            $rules['end_at'][] = 'after_or_equal:start_at';
        }
        $filters = $request->validate($rules);
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $filters['farm_id'] = $farm->id;

        return $this->proxy($this->ml->get('weather/history/?'.http_build_query($filters)));
    }

    public function mlContext(Request $request, Farm $farm): JsonResponse
    {
        $period = $request->validate([
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after_or_equal:start_at'],
            'as_of' => ['nullable', 'date'],
        ]);
        $period = array_filter($period, fn ($value) => $value !== null && $value !== '');
        $period['farm_id'] = $farm->id;

        return $this->proxy($this->ml->get('weather/ml/context/?'.http_build_query($period)));
    }

    public function updateLocation(Request $request, Farm $farm): JsonResponse
    {
        $this->authorizeLocationManagement($request, $farm);

        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return $this->proxy($this->ml->post('weather/locations/', [
            'farm_id' => $farm->id,
            'name' => $farm->location,
            ...$coordinates,
        ]));
    }

    public function sync(Request $request, Farm $farm): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdmin(), 403, 'La synchronisation météo est réservée à l’administration.');

        $payload = $request->validate([
            'data_type' => ['required', 'string', 'in:current,forecast,air_quality'],
        ]);

        return $this->proxy($this->ml->post('weather/sync/', [
            'farm_id' => $farm->id,
            'data_type' => $payload['data_type'],
        ]));
    }

    private function authorizeLocationManagement(Request $request, Farm $farm): void
    {
        $user = $request->user();
        abort_unless(
            $user->isPlatformAdmin() || $user->roleInFarm($farm) === FarmRole::Manager,
            403,
            'La configuration météo est réservée aux responsables.',
        );
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function proxy(array $result): JsonResponse
    {
        $status = (int) ($result['http_status'] ?? (isset($result['error']) ? 503 : 200));

        return response()->json($result, $status);
    }
}
