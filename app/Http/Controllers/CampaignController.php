<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\FarmRole;
use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\RotationBlockedException;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Requests\TransitionCampaignRequest;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use App\Models\ProductionUnit;
use App\Services\CampaignService;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CampaignController extends Controller
{
    public function __construct(private CampaignService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $status = CampaignStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q', ''));

        $campaigns = Campaign::forFarm($farm)
            ->with('productionUnit')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('production_name', 'like', "%{$search}%")
            ))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $counts = Campaign::forFarm($farm)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Données du formulaire de création (modal), réservées au responsable
        $canCreate = Gate::allows('create', [Campaign::class, $farm]);
        $units = $canCreate ? ProductionUnit::forFarm($farm)->where('status', 'active')->orderBy('code')->get() : collect();
        $families = $canCreate ? $this->families($farm) : collect();

        return view('campaigns.index', compact('farm', 'campaigns', 'status', 'search', 'counts', 'units', 'families'));
    }

    public function create(Farm $farm)
    {
        Gate::authorize('create', [Campaign::class, $farm]);

        $units = ProductionUnit::forFarm($farm)->where('status', 'active')->orderBy('code')->get();
        $families = $this->families($farm);

        return view('campaigns.create', compact('farm', 'units', 'families'));
    }

    public function store(StoreCampaignRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();
        $unit = ProductionUnit::forFarm($farm)->findOrFail($data['production_unit_id']);
        $family = $data['crop_family'] ?? null;

        // Avertissements (règles non bloquantes) calculés AVANT la création
        $warnings = collect($this->service->rotationCheck($farm, $unit, $family, $data['start_date']))
            ->reject(fn ($v) => $v['blocking'])
            ->pluck('message')
            ->all();

        try {
            $campaign = $this->service->create(
                $farm, $request->user(), $unit,
                $data['name'], $data['production_name'], $family,
                $data['start_date'], $data['expected_end_date'],
                $data['override_reason'] ?? null,
            );
        } catch (RotationBlockedException $e) {
            return back()->withInput()->with('error', $e->getMessage())->with('needs_override', true);
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('campaigns.show', [$farm, $campaign->id])
            ->with('success', "Campagne « {$campaign->name} » créée.");

        return $warnings ? $redirect->with('warnings', $warnings) : $redirect;
    }

    public function show(Request $request, Farm $farm, int $campaign, FinanceService $finance)
    {
        $campaign = $this->findCampaign($farm, $campaign);
        $campaign->load(['productionUnit', 'creator']);

        $user = $request->user();
        $isManager = $request->attributes->get('farm_role') === FarmRole::Manager;

        // Historique de la parcelle : la base du raisonnement de rotation
        $history = Campaign::forFarm($farm)
            ->where('production_unit_id', $campaign->production_unit_id)
            ->orderByDesc('start_date')->orderByDesc('id')
            ->get();

        $rotation = $this->service->rotationCheck($farm, $campaign->productionUnit, $campaign->crop_family, $campaign->start_date);

        $override = AuditLog::where('farm_id', $farm->id)
            ->where('action', 'campaign.rotation_override')
            ->where('entity_type', 'campaign')
            ->where('entity_id', (string) $campaign->id)
            ->latest('id')
            ->first();

        $compostUses = $campaign->stockMovements()
            ->with(['compostBatch', 'performer'])
            ->where('movement_type', MovementType::Consumption->value)
            ->whereNotNull('compost_batch_id')
            ->orderByDesc('movement_date')
            ->get();

        $activities = $campaign->activities()->whereNull('annulled_at')->with('performer')->orderByDesc('activity_date')->limit(8)->get();
        $outputs = $campaign->productionOutputs()->whereNull('annulled_at')->orderByDesc('produced_at')->limit(8)->get();

        // Les finances ne sont visibles que pour le responsable (RM09)
        $summary = $isManager ? $finance->summary($farm, $user, $campaign) : null;

        return view('campaigns.show', compact(
            'farm', 'campaign', 'history', 'rotation', 'override', 'compostUses', 'activities', 'outputs', 'summary'
        ));
    }

    // Appelé par le formulaire de création pour afficher les règles enfreintes en direct
    public function rotationCheck(Request $request, Farm $farm): JsonResponse
    {
        Gate::authorize('create', [Campaign::class, $farm]);

        $data = $request->validate([
            'production_unit_id' => ['required', 'integer'],
            'crop_family' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
        ]);

        $unit = ProductionUnit::forFarm($farm)->find($data['production_unit_id']);
        if (! $unit) {
            return response()->json(['violations' => [], 'blocking' => false]);
        }

        $violations = $this->service->rotationCheck($farm, $unit, $data['crop_family'] ?? null, $data['start_date']);

        return response()->json([
            'violations' => $violations,
            'blocking' => collect($violations)->contains('blocking', true),
        ]);
    }

    public function transition(TransitionCampaignRequest $request, Farm $farm, int $campaign): RedirectResponse
    {
        $campaign = $this->findCampaign($farm, $campaign);
        $to = CampaignStatus::from($request->validated('status'));

        try {
            $this->service->transition($campaign, $request->user(), $to);
        } catch (BusinessRuleException $e) {
            return redirect()->route('campaigns.show', [$farm, $campaign->id])->with('error', $e->getMessage());
        }

        $message = match ($to) {
            CampaignStatus::InProgress => 'Campagne démarrée.',
            CampaignStatus::Completed => 'Campagne terminée.',
            CampaignStatus::Cancelled => 'Campagne annulée.',
            default => 'Statut mis à jour.',
        };

        return redirect()->route('campaigns.show', [$farm, $campaign->id])->with('success', $message);
    }

    // La campagne est cherchée DANS l'exploitation de l'URL : celle d'une autre exploitation donne 404 (RM01)
    private function findCampaign(Farm $farm, int $id): Campaign
    {
        return Campaign::forFarm($farm)->findOrFail($id);
    }

    // Familles déjà utilisées (campagnes et règles) : suggestions pour la saisie
    private function families(Farm $farm)
    {
        return Campaign::forFarm($farm)->whereNotNull('crop_family')->distinct()->pluck('crop_family')
            ->merge(CropRotationRule::forFarm($farm)->pluck('previous_family'))
            ->merge(CropRotationRule::forFarm($farm)->pluck('next_family'))
            ->unique(fn ($f) => mb_strtolower($f))
            ->sort()
            ->values();
    }
}
