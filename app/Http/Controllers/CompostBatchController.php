<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\CompostStatus;
use App\Enums\StockCategory;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\RejectCompostBatchRequest;
use App\Http\Requests\StoreCompostBatchRequest;
use App\Http\Requests\StoreCompostCheckRequest;
use App\Http\Requests\UseCompostRequest;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\StockItem;
use App\Services\CompostService;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompostBatchController extends Controller
{
    public function __construct(private CompostService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $status = CompostStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q', ''));

        $batches = CompostBatch::forFarm($farm)
            ->with('stockItem')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->when($search !== '', fn ($q) => $q->where('code', 'like', '%'.$search.'%'))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $counts = CompostBatch::forFarm($farm)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Données du formulaire de création (affiché dans un modal)
        $createData = Gate::allows('create', [CompostBatch::class, $farm]) ? $this->createData($farm) : null;

        return view('compost.index', compact('farm', 'batches', 'status', 'search', 'counts', 'createData'));
    }

    public function create(Farm $farm)
    {
        Gate::authorize('create', [CompostBatch::class, $farm]);

        ['suggestedCode' => $suggestedCode, 'sources' => $sources] = $this->createData($farm);

        return view('compost.create', compact('farm', 'suggestedCode', 'sources'));
    }

    public function store(StoreCompostBatchRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();

        try {
            $batch = $this->service->create(
                $farm,
                $request->user(),
                $data['code'],
                $data['start_date'],
                $data['expected_maturity_date'],
                (string) $data['produced_quantity'],
                array_values($data['components']),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('compost.show', [$farm, $batch->id])
            ->with('success', "Lot {$batch->code} créé : il est maintenant en maturation.");
    }

    public function show(Request $request, Farm $farm, int $batch)
    {
        $batch = $this->findBatch($farm, $batch);
        Gate::authorize('view', $batch);

        // Ouvrir la fiche d'un lot marque ses notifications comme lues
        $request->user()->unreadNotifications()
            ->where('data->batch_id', $batch->id)
            ->update(['read_at' => now()]);

        $batch->load(['stockItem', 'components', 'checks.checker', 'creator', 'approver']);

        $movements = $batch->movements()
            ->with(['performer', 'campaign'])
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->get();

        $campaigns = Campaign::forFarm($farm)
            ->with('productionUnit')
            ->whereIn('status', [CampaignStatus::Planned->value, CampaignStatus::InProgress->value])
            ->orderBy('name')
            ->get();

        return view('compost.show', compact('farm', 'batch', 'movements', 'campaigns'));
    }

    // Le Job planifié fait la même chose chaque jour à 06:00 ; ce bouton sert pour la démonstration
    public function toCheck(Farm $farm, int $batch): RedirectResponse
    {
        $batch = $this->findBatch($farm, $batch);
        Gate::authorize('recordCheck', $batch);

        if ($this->service->markAsToCheck($batch)) {
            return $this->back($farm, $batch)->with('success', 'Le lot est passé à « à contrôler » : le responsable est notifié.');
        }

        return $this->back($farm, $batch)->with('error', "Ce lot n'est pas en maturation ou sa date de maturation n'est pas atteinte.");
    }

    public function storeCheck(StoreCompostCheckRequest $request, Farm $farm, int $batch): RedirectResponse
    {
        $batch = $this->findBatch($farm, $batch);

        return $this->respond(
            fn () => $this->service->recordCheck($batch, $request->user(), $request->validated()),
            $farm, $batch, 'Contrôle enregistré.'
        );
    }

    public function approve(Request $request, Farm $farm, int $batch): RedirectResponse
    {
        $batch = $this->findBatch($farm, $batch);
        $quantity = rtrim(rtrim((string) $batch->produced_quantity, '0'), '.');

        return $this->respond(
            fn () => $this->service->approve($batch, $request->user()),
            $farm, $batch, "Lot validé : {$quantity} kg sont maintenant disponibles en stock."
        );
    }

    public function reject(RejectCompostBatchRequest $request, Farm $farm, int $batch): RedirectResponse
    {
        $batch = $this->findBatch($farm, $batch);
        $date = $request->validated('new_maturity_date');
        $newDate = $date ? Carbon::parse($date) : null;

        return $this->respond(
            fn () => $this->service->reject($batch, $request->user(), $newDate),
            $farm, $batch,
            $newDate ? 'Lot refusé : la maturation se poursuit jusqu\'au '.$newDate->format('d/m/Y').'.' : 'Lot refusé définitivement.'
        );
    }

    public function useCompost(UseCompostRequest $request, Farm $farm, int $batch): RedirectResponse
    {
        $batch = $this->findBatch($farm, $batch);
        $data = $request->validated();
        $campaign = Campaign::forFarm($farm)->findOrFail($data['campaign_id']);

        return $this->respond(
            fn () => $this->service->useCompost($batch, $campaign, (string) $data['quantity'], $request->user(), $data['notes'] ?? null),
            $farm, $batch, "Utilisation enregistrée : {$data['quantity']} kg sur « {$campaign->name} »."
        );
    }

    // Code suggéré (COM-2026-004) et matières organiques disponibles, pour le formulaire de création
    private function createData(Farm $farm): array
    {
        $year = now()->year;
        $next = CompostBatch::forFarm($farm)->where('code', 'like', "COM-{$year}-%")->count() + 1;
        do {
            $suggestedCode = sprintf('COM-%d-%03d', $year, $next++);
        } while (CompostBatch::forFarm($farm)->where('code', $suggestedCode)->exists());

        $sources = StockItem::forFarm($farm)
            ->where('category', StockCategory::OrganicWaste->value)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        return compact('suggestedCode', 'sources');
    }

    // Le lot est cherché DANS l'exploitation de l'URL : un lot d'une autre exploitation donne 404 (RM01)
    private function findBatch(Farm $farm, int $id): CompostBatch
    {
        return CompostBatch::forFarm($farm)->findOrFail($id);
    }

    private function back(Farm $farm, CompostBatch $batch): RedirectResponse
    {
        return redirect()->route('compost.show', [$farm, $batch->id]);
    }

    // Une règle métier refusée devient un message clair, jamais une page d'erreur
    private function respond(Closure $action, Farm $farm, CompostBatch $batch, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            return $this->back($farm, $batch)->withInput()->with('error', $e->getMessage());
        }

        return $this->back($farm, $batch)->with('success', $success);
    }
}
