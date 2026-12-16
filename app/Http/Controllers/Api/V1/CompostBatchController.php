<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectCompostBatchRequest;
use App\Http\Requests\StoreCompostBatchRequest;
use App\Http\Requests\StoreCompostCheckRequest;
use App\Http\Requests\UseCompostRequest;
use App\Http\Resources\CompostBatchResource;
use App\Http\Resources\CompostCheckResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Services\CompostService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompostBatchController extends Controller
{
    public function __construct(private CompostService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $status = CompostStatus::tryFrom((string) $request->query('status'));
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        $batches = CompostBatch::forFarm($farm)
            ->with('stockItem')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return CompostBatchResource::collection($batches);
    }

    public function show(Farm $farm, int $batch): CompostBatchResource
    {
        $batch = $this->findBatch($farm, $batch);
        Gate::authorize('view', $batch);

        $batch->load(['stockItem', 'components', 'checks.checker', 'approver']);

        return new CompostBatchResource($batch);
    }

    public function store(StoreCompostBatchRequest $request, Farm $farm): JsonResponse
    {
        $data = $request->validated();

        $batch = $this->service->create(
            $farm,
            $request->user(),
            $data['code'],
            $data['start_date'],
            $data['expected_maturity_date'],
            (string) $data['produced_quantity'],
            array_values($data['components']),
        );

        $batch->load(['stockItem', 'components']);

        return (new CompostBatchResource($batch))->response()->setStatusCode(201);
    }

    public function storeCheck(StoreCompostCheckRequest $request, Farm $farm, int $batch): JsonResponse
    {
        $batch = $this->findBatch($farm, $batch);

        $check = $this->service->recordCheck($batch, $request->user(), $request->validated());
        $check->load('checker');

        return (new CompostCheckResource($check))->response()->setStatusCode(201);
    }

    public function approve(Request $request, Farm $farm, int $batch): CompostBatchResource
    {
        $approved = $this->service->approve($this->findBatch($farm, $batch), $request->user());
        $approved->load(['stockItem', 'approver']);

        return new CompostBatchResource($approved);
    }

    public function reject(RejectCompostBatchRequest $request, Farm $farm, int $batch): CompostBatchResource
    {
        $date = $request->validated('new_maturity_date');

        $rejected = $this->service->reject(
            $this->findBatch($farm, $batch),
            $request->user(),
            $date ? Carbon::parse($date) : null,
        );
        $rejected->load('stockItem');

        return new CompostBatchResource($rejected);
    }

    public function useCompost(UseCompostRequest $request, Farm $farm, int $batch): JsonResponse
    {
        $batch = $this->findBatch($farm, $batch);
        $data = $request->validated();
        $campaign = Campaign::forFarm($farm)->findOrFail($data['campaign_id']);

        $movement = $this->service->useCompost(
            $batch, $campaign, (string) $data['quantity'], $request->user(), $data['notes'] ?? null
        );

        return (new StockMovementResource($movement))
            ->additional(['remaining_quantity' => $batch->stockItem()->value('current_quantity')])
            ->response()
            ->setStatusCode(201);
    }

    // Le lot est cherché DANS l'exploitation de l'URL : un lot d'une autre exploitation donne 404 (RM01)
    private function findBatch(Farm $farm, int $id): CompostBatch
    {
        return CompostBatch::forFarm($farm)->findOrFail($id);
    }
}
