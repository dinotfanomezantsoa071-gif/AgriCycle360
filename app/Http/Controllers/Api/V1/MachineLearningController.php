<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FarmRole;
use App\Http\Controllers\Controller;
use App\Models\Farm;
use App\Services\MachineLearningClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MachineLearningController extends Controller
{
    public function __construct(private MachineLearningClient $ml) {}

    public function models(): JsonResponse
    {
        return $this->mlResponse($this->ml->get('models/'));
    }

    public function status(): JsonResponse
    {
        return $this->mlResponse($this->ml->get('models/status/'));
    }

    public function predictCompostQuality(Request $request, Farm $farm): JsonResponse
    {
        $payload = $request->validate([
            'temperature_c' => ['required', 'numeric', 'between:-50,150'],
            'humidity_pct' => ['required', 'numeric', 'between:0,100'],
            'ph' => ['required', 'numeric', 'between:0,14'],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'material_type' => ['required', 'string', 'max:100'],
        ]);

        return $this->mlResponse($this->ml->post('predictions/compost/quality/', $payload));
    }

    public function predictCompostMaturation(Request $request, Farm $farm): JsonResponse
    {
        $payload = $request->validate([
            'temperature_c' => ['required', 'numeric', 'between:-50,150'],
            'humidity_pct' => ['required', 'numeric', 'between:0,100'],
            'ph' => ['required', 'numeric', 'between:0,14'],
            'material_type' => ['required', 'string', 'max:100'],
        ]);

        return $this->mlResponse($this->ml->post('predictions/compost/maturation/', $payload));
    }

    public function predictInventory(Request $request, Farm $farm): JsonResponse
    {
        $payload = $request->validate([
            'initial_stock' => ['required', 'numeric', 'min:0'],
            'entries' => ['required', 'numeric', 'min:0'],
            'outputs' => ['required', 'numeric', 'min:0'],
            'consumption_history' => ['required', 'numeric', 'min:0'],
            'product_type' => ['required', 'string', 'max:100'],
            'period' => ['required', 'integer', 'between:1,12'],
            'usage_frequency' => ['required', 'numeric', 'min:0'],
        ]);

        return $this->mlResponse($this->ml->post('predictions/inventory/', $payload));
    }

    public function predictYield(Request $request, Farm $farm): JsonResponse
    {
        $payload = $request->validate([
            'area_ha' => ['required', 'numeric', 'min:0.0001'],
            'crop' => ['required', 'string', 'max:100'],
            'season' => ['required', 'string', 'max:30'],
            'seeds_kg' => ['nullable', 'numeric', 'min:0'],
            'fertilizer_kg' => ['nullable', 'numeric', 'min:0'],
            'irrigation_index' => ['nullable', 'numeric', 'min:0'],
        ]);

        return $this->mlResponse($this->ml->post('predictions/agriculture/yield/', $payload));
    }

    public function train(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isPlatformAdmin()) {
            $farmId = (int) $request->input('farm_id', 0);
            $role = $user->roleInFarm($farmId);
            if ($role !== FarmRole::Manager) {
                abort(403, 'Seuls les administrateurs ou responsables peuvent lancer un entraînement.');
            }
        }

        $payload = $request->validate([
            'mode' => ['required', 'string', 'in:synthetic,real,hybrid'],
            'farm_id' => ['nullable', 'integer', 'exists:farms,id'],
            'real_ratio' => ['nullable', 'numeric', 'between:0,1'],
        ]);

        return $this->mlResponse($this->ml->post('training/start/', [
            'source' => $payload['mode'],
            'farm_id' => $payload['farm_id'] ?? null,
            'real_ratio' => $payload['real_ratio'] ?? null,
        ]), 202);
    }

    public function trainingStatus(): JsonResponse
    {
        return $this->mlResponse($this->ml->get('training/status/'));
    }

    public function sync(Request $request): JsonResponse
    {
        if (! $request->user()->isPlatformAdmin()) {
            abort(403, 'Synchronisation réservée à l’administration.');
        }

        $payload = $request->validate([
            'farm_id' => ['required', 'integer', 'exists:farms,id'],
            'domain' => ['required', 'string', 'in:compost,compost_maturation,inventory,agriculture,farms,waste'],
            'since' => ['nullable', 'date'],
        ]);

        return $this->mlResponse($this->ml->post('integration/sync/', $payload));
    }

    public function integrationStatus(): JsonResponse
    {
        return $this->mlResponse($this->ml->get('integration/status/'));
    }

    /**
     * Preserve the upstream status so API clients can distinguish ML failures from successful calls.
     *
     * @param  array<string, mixed>  $result
     */
    private function mlResponse(array $result, int $successStatus = 200): JsonResponse
    {
        $status = (int) ($result['http_status'] ?? (isset($result['error']) ? 503 : $successStatus));

        return response()->json($result, $status);
    }
}
