<?php

namespace App\Http\Controllers;

use App\Enums\FarmRole;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\MlPrediction;
use App\Models\StockItem;
use App\Services\MachineLearningClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MachineLearningController extends Controller
{
    public function __construct(private MachineLearningClient $ml) {}

    public function index(Request $request, Farm $farm): View
    {
        $status = $this->ml->get('models/status/');
        $weather = $this->ml->get('weather/summary/?farm_id='.$farm->id);
        $history = MlPrediction::where('farm_id', $farm->id)
            ->latest()
            ->limit(20)
            ->get();

        $batches = CompostBatch::forFarm($farm)
            ->with(['components', 'checks'])
            ->latest()
            ->limit(30)
            ->get();
        $stocks = StockItem::forFarm($farm)->where('status', 'active')->orderBy('name')->get();

        return view('ml.index', compact('farm', 'status', 'weather', 'history', 'batches', 'stocks'));
    }

    public function compost(Request $request, Farm $farm): RedirectResponse
    {
        $payload = $request->validate([
            'temperature_c' => ['required', 'numeric', 'between:-50,150'],
            'humidity_pct' => ['required', 'numeric', 'between:0,100'],
            'ph' => ['required', 'numeric', 'between:0,14'],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'material_type' => ['required', 'string', 'max:100'],
        ]);

        $response = $this->ml->post('predictions/compost/quality/', $payload);

        return $this->storeAndBack($request, $farm, 'compost_quality', $payload, $response);
    }

    public function maturation(Request $request, Farm $farm): RedirectResponse
    {
        $payload = $request->validate([
            'temperature_c' => ['required', 'numeric', 'between:-50,150'],
            'humidity_pct' => ['required', 'numeric', 'between:0,100'],
            'ph' => ['required', 'numeric', 'between:0,14'],
            'material_type' => ['required', 'string', 'max:100'],
        ]);

        $response = $this->ml->post('predictions/compost/maturation/', $payload);

        return $this->storeAndBack($request, $farm, 'compost_maturation', $payload, $response);
    }

    public function inventory(Request $request, Farm $farm): RedirectResponse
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

        $response = $this->ml->post('predictions/inventory/', $payload);

        return $this->storeAndBack($request, $farm, 'inventory', $payload, $response);
    }

    public function yield(Request $request, Farm $farm): RedirectResponse
    {
        $payload = $request->validate([
            'area_ha' => ['required', 'numeric', 'min:0.0001'],
            'crop' => ['required', 'string', 'max:100'],
            'season' => ['required', 'string', 'max:30'],
            'seeds_kg' => ['nullable', 'numeric', 'min:0'],
            'fertilizer_kg' => ['nullable', 'numeric', 'min:0'],
            'irrigation_index' => ['nullable', 'numeric', 'min:0'],
        ]);

        $response = $this->ml->post('predictions/agriculture/yield/', $payload);

        return $this->storeAndBack($request, $farm, 'agriculture_yield', $payload, $response);
    }

    public function waste(Request $request, Farm $farm): RedirectResponse
    {
        $payload = $request->validate([
            'quantity_kg' => ['required', 'numeric', 'min:0'],
            'humidity_pct' => ['required', 'numeric', 'between:0,100'],
            'origin' => ['required', 'string', 'max:100'],
            'operation' => ['required', 'string', 'in:classification,clustering'],
        ]);
        $operation = $payload['operation'];
        unset($payload['operation']);

        $path = $operation === 'classification'
            ? 'predictions/waste/classification/'
            : 'predictions/waste/clustering/';
        $response = $this->ml->post($path, $payload);

        return $this->storeAndBack($request, $farm, 'waste_'.$operation, $payload, $response);
    }

    public function farmSegmentation(Request $request, Farm $farm): RedirectResponse
    {
        $payload = $request->validate([
            'surface_ha' => ['required', 'numeric', 'min:0'],
            'annual_production_t' => ['required', 'numeric', 'min:0'],
            'farm_type' => ['required', 'string', 'max:100'],
            'resource_score' => ['required', 'numeric', 'between:0,100'],
            'activity_score' => ['required', 'numeric', 'between:0,100'],
        ]);

        $response = $this->ml->post('predictions/farms/segmentation/', $payload);

        return $this->storeAndBack($request, $farm, 'farm_segmentation', $payload, $response);
    }

    public function train(Request $request, Farm $farm): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isPlatformAdmin() && $user->roleInFarm($farm) !== FarmRole::Manager) {
            abort(403);
        }

        $payload = $request->validate([
            'mode' => ['required', 'string', 'in:synthetic,real,hybrid'],
            'real_ratio' => ['nullable', 'numeric', 'between:0,1'],
        ]);

        $response = $this->ml->post('training/start/', [
            'source' => $payload['mode'],
            'farm_id' => $farm->id,
            'real_ratio' => $payload['real_ratio'] ?? null,
        ]);

        if (isset($response['detail']) || isset($response['error'])) {
            return back()->with('error', $response['detail'] ?? $response['message'] ?? 'Erreur du service Machine Learning.');
        }

        return back()->with('success', 'Entraînement lancé et évalué en mode '.$payload['mode'].'. Aucun modèle n’est automatiquement activé.');
    }

    public function sync(Request $request, Farm $farm): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isPlatformAdmin() && $user->roleInFarm($farm) !== FarmRole::Manager) {
            abort(403);
        }

        $domain = $request->validate([
            'domain' => ['required', 'string', 'in:compost,compost_maturation,inventory,agriculture,farms,waste'],
        ])['domain'];

        $response = $this->ml->post('integration/sync/', [
            'domain' => $domain,
            'farm_id' => $farm->id,
        ]);

        if (($response['status'] ?? null) === 'skipped') {
            return back()->with('success', 'Aucune donnée disponible pour synchroniser ce domaine.');
        }

        if (isset($response['detail']) || isset($response['error'])) {
            return back()->with('error', $response['detail'] ?? $response['message'] ?? 'Erreur du service Machine Learning.');
        }

        return back()->with('success', 'Synchronisation '.$domain.' demandée au service ML.');
    }

    public function saveWeatherLocation(Request $request, Farm $farm): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isPlatformAdmin() && $user->roleInFarm($farm) !== FarmRole::Manager) {
            abort(403, 'La configuration météo est réservée aux responsables.');
        }

        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $response = $this->ml->post('weather/locations/', [
            'farm_id' => $farm->id,
            'name' => $farm->location,
            ...$coordinates,
        ]);

        if (isset($response['detail']) || isset($response['error']) || isset($response['http_status'])) {
            return back()->withInput()->with('error', $response['detail'] ?? $response['message'] ?? 'Erreur du service météo.');
        }

        return back()->with('success', 'Coordonnées météo enregistrées pour cette exploitation.');
    }

    public function syncWeather(Request $request, Farm $farm): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdmin(), 403, 'La synchronisation météo est réservée à l’administration.');

        $dataType = $request->validate([
            'data_type' => ['required', 'string', 'in:current,forecast,air_quality'],
        ])['data_type'];

        $response = $this->ml->post('weather/sync/', [
            'farm_id' => $farm->id,
            'data_type' => $dataType,
        ]);

        if (isset($response['detail']) || isset($response['error']) || isset($response['http_status'])) {
            return back()->with('error', $response['detail'] ?? $response['message'] ?? 'Erreur du service météo.');
        }

        return back()->with('success', 'Collecte météo '.$dataType.' terminée.');
    }

    private function storeAndBack(Request $request, Farm $farm, string $type, array $payload, array $response): RedirectResponse
    {
        if (isset($response['detail']) || isset($response['error'])) {
            return back()->withInput()->with('error', $response['detail'] ?? $response['message'] ?? 'Erreur du service Machine Learning.');
        }

        MlPrediction::create([
            'farm_id' => $farm->id,
            'user_id' => $request->user()->id,
            'prediction_type' => $type,
            'input' => $payload,
            'result' => $response,
            'model_name' => $response['model'] ?? null,
            'model_version' => $response['version'] ?? null,
            'training_mode' => $response['training_mode'] ?? null,
            'training_source' => $response['training_source'] ?? null,
            'limitations' => $response['limitations'] ?? null,
        ]);

        return back()->with('success', 'Prédiction enregistrée.')->with('ml_result', $response);
    }
}
