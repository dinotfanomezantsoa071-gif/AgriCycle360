<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\FarmRole;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\AnnulEntryRequest;
use App\Http\Requests\StoreHarvestRequest;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Services\HarvestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HarvestController extends Controller
{
    public function __construct(private HarvestService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'campaign_id' => ['nullable', 'integer'],
            'product' => ['nullable', 'string', 'max:120'],
        ], [
            'to.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
            'campaign_id.integer' => 'La campagne choisie est invalide.',
        ]);

        $data = $this->service->listing($farm, $request->user(), $filters);

        $allCampaigns = Campaign::forFarm($farm)->orderByDesc('start_date')->get(['id', 'name', 'status', 'production_name']);
        $openCampaigns = $allCampaigns->reject(fn ($c) => $c->status === CampaignStatus::Cancelled)->values();

        $usedProducts = ProductionOutput::forFarm($farm)->distinct()->orderBy('product_name')->pluck('product_name');
        $productSuggestions = $usedProducts->merge($openCampaigns->pluck('production_name'))
            ->unique(fn ($p) => mb_strtolower($p))->values();
        $unitSuggestions = collect(['kg', 'pièces', 'litres', 'tonnes'])
            ->merge(ProductionOutput::forFarm($farm)->distinct()->pluck('unit'))
            ->unique(fn ($u) => mb_strtolower($u))->values();

        return view('harvests.index', [
            'farm' => $farm,
            'filters' => $filters,
            'outputs' => $data['outputs'],
            'validCount' => $data['validCount'],
            'annulledCount' => $data['annulledCount'],
            'totals' => $data['totals'],
            'latest' => $data['latest'],
            'canAnnul' => $request->attributes->get('farm_role') === FarmRole::Manager,
            'allCampaigns' => $allCampaigns,
            'openCampaigns' => $openCampaigns,
            'usedProducts' => $usedProducts,
            'productSuggestions' => $productSuggestions,
            'unitSuggestions' => $unitSuggestions,
        ]);
    }

    public function store(StoreHarvestRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();
        $campaign = Campaign::forFarm($farm)->findOrFail($data['campaign_id']);

        try {
            $this->service->record(
                $farm,
                $request->user(),
                $campaign,
                $data['product_name'],
                (string) $data['quantity'],
                $data['unit'],
                $data['produced_at'],
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('harvests.index', $farm)->with('success', 'Récolte enregistrée.');
    }

    // La récolte est cherchée DANS l'exploitation de l'URL : celle d'une autre exploitation donne 404 (RM01)
    public function annul(AnnulEntryRequest $request, Farm $farm, int $output): RedirectResponse
    {
        $output = ProductionOutput::forFarm($farm)->findOrFail($output);

        try {
            $this->service->annul($output, $request->user(), $request->validated('reason'));
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Récolte annulée : elle reste dans l'historique mais ne compte plus dans les totaux.");
    }
}
