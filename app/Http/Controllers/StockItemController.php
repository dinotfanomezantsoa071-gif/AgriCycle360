<?php

namespace App\Http\Controllers;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\StockCategory;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\StockMovementRequest;
use App\Http\Requests\StoreStockItemRequest;
use App\Models\Farm;
use App\Models\StockItem;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockItemController extends Controller
{
    public function __construct(private StockService $service) {}

    public function index(Request $request, Farm $farm)
    {
        $category = StockCategory::tryFrom((string) $request->query('category'));
        $search = trim((string) $request->query('q', ''));
        $onlyLow = $request->boolean('low');

        $items = StockItem::forFarm($farm)
            ->with('compostBatch')
            ->when($category, fn ($q) => $q->where('category', $category->value))
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")
            ))
            ->when($onlyLow, fn ($q) => $q->whereColumn('current_quantity', '<', 'minimum_threshold'))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $counts = StockItem::forFarm($farm)
            ->selectRaw('category, count(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $lowCount = StockItem::forFarm($farm)->whereColumn('current_quantity', '<', 'minimum_threshold')->count();

        return view('stocks.index', compact('farm', 'items', 'category', 'search', 'onlyLow', 'counts', 'lowCount'));
    }

    public function store(StoreStockItemRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();

        try {
            $item = $this->service->createItem(
                $farm,
                $request->user(),
                $data['sku'],
                $data['name'],
                StockCategory::from($data['category']),
                $data['unit'],
                (string) ($data['minimum_threshold'] ?? '0'),
                (string) ($data['initial_quantity'] ?? '0'),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('stocks.show', [$farm, $item->id])
            ->with('success', "Article « {$item->name} » créé.");
    }

    public function show(Request $request, Farm $farm, int $item)
    {
        $item = $this->findItem($farm, $item);
        Gate::authorize('view', $item);

        $item->load('compostBatch');

        $movements = $item->movements()
            ->with(['performer', 'campaign', 'compostBatch'])
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->paginate(15);

        $canAdjust = Gate::allows('adjust', $item);

        return view('stocks.show', compact('farm', 'item', 'movements', 'canAdjust'));
    }

    public function move(StockMovementRequest $request, Farm $farm, int $item): RedirectResponse
    {
        $item = $this->findItem($farm, $item);
        $data = $request->validated();

        $type = MovementType::from($data['movement_type']);
        $direction = isset($data['direction']) ? MovementDirection::from($data['direction']) : null;

        try {
            $this->service->manualMovement($item, $request->user(), $type, (string) $data['quantity'], $direction, $data['notes'] ?? null);
        } catch (BusinessRuleException $e) {
            return redirect()->route('stocks.show', [$farm, $item->id])->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('stocks.show', [$farm, $item->id])
            ->with('success', 'Mouvement enregistré : '.$type->label().' de '.$data['quantity'].' '.$item->unit.'.');
    }

    // L'article est cherché DANS l'exploitation de l'URL : celui d'une autre exploitation donne 404 (RM01)
    private function findItem(Farm $farm, int $id): StockItem
    {
        return StockItem::forFarm($farm)->findOrFail($id);
    }
}
