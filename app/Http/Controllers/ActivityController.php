<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\FarmRole;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\AnnulEntryRequest;
use App\Http\Requests\StoreActivityRequest;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Farm;
use App\Services\ActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    // Types courants avec leur icône Iconify ; la saisie reste libre
    public const CATALOG = [
        'Semis' => 'lucide:sprout',
        'Plantation' => 'lucide:shovel',
        'Fertilisation' => 'lucide:flask-conical',
        'Irrigation' => 'lucide:droplets',
        'Traitement' => 'lucide:spray-can',
        'Désherbage' => 'lucide:scissors',
        'Alimentation' => 'lucide:egg',
        'Soins vétérinaires' => 'lucide:stethoscope',
        'Entretien' => 'lucide:wrench',
        'Récolte' => 'lucide:wheat',
    ];

    public function __construct(private ActivityService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'campaign_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:80'],
        ], [
            'to.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
            'campaign_id.integer' => 'La campagne choisie est invalide.',
        ]);

        $data = $this->service->listing($farm, $request->user(), $filters);

        $allCampaigns = Campaign::forFarm($farm)->orderByDesc('start_date')->get(['id', 'name', 'status']);
        $openCampaigns = $allCampaigns->reject(fn ($c) => $c->status === CampaignStatus::Cancelled)->values();

        $usedTypes = Activity::forFarm($farm)->distinct()->orderBy('activity_type')->pluck('activity_type');
        $typeSuggestions = collect(array_keys(self::CATALOG))->merge($usedTypes)
            ->unique(fn ($t) => mb_strtolower($t))->values();

        return view('activities.index', [
            'farm' => $farm,
            'filters' => $filters,
            'activities' => $data['activities'],
            'validCount' => $data['validCount'],
            'annulledCount' => $data['annulledCount'],
            'totalCost' => $data['totalCost'],
            'latest' => $data['latest'],
            'canSeeCost' => $data['canSeeCost'],
            'canAnnul' => $request->attributes->get('farm_role') === FarmRole::Manager,
            'allCampaigns' => $allCampaigns,
            'openCampaigns' => $openCampaigns,
            'usedTypes' => $usedTypes,
            'typeSuggestions' => $typeSuggestions,
            'catalog' => self::CATALOG,
        ]);
    }

    public function store(StoreActivityRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();
        $campaign = Campaign::forFarm($farm)->findOrFail($data['campaign_id']);

        try {
            $this->service->record(
                $farm,
                $request->user(),
                $campaign,
                $data['activity_type'],
                $data['activity_date'],
                $data['description'] ?? null,
                (string) ($data['cost'] ?? '0'),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('activities.index', $farm)->with('success', 'Activité enregistrée.');
    }

    // L'activité est cherchée DANS l'exploitation de l'URL : celle d'une autre exploitation donne 404 (RM01)
    public function annul(AnnulEntryRequest $request, Farm $farm, int $activity): RedirectResponse
    {
        $activity = Activity::forFarm($farm)->findOrFail($activity);

        try {
            $this->service->annul($activity, $request->user(), $request->validated('reason'));
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Activité annulée : elle reste dans l'historique mais ne compte plus dans les totaux.");
    }
}
