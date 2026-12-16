<?php

namespace App\Http\Controllers;

use App\Enums\FarmRole;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\StockItem;
use App\Services\DashboardService;
use Illuminate\Http\Request;

class FarmController extends Controller
{
    public function index(Request $request)
    {
        $farms = $request->user()->farms()
            ->wherePivot('status', 'active')
            ->where('farms.status', 'active')
            ->get();

        // Une seule exploitation : on y va directement
        if ($farms->count() === 1) {
            return redirect()->route('farms.dashboard', $farms->first());
        }

        return view('farms.index', compact('farms'));
    }

    public function dashboard(Request $request, Farm $farm, DashboardService $dashboard)
    {
        $user = $request->user();
        $role = $request->attributes->get('farm_role');
        $isManager = $role === FarmRole::Manager;

        // Chiffres en cache (par exploitation)
        $stats = $dashboard->stats($farm);
        $pipeline = $dashboard->pipeline($farm);

        // Les finances ne sont visibles que pour le responsable (RM09)
        $summary = $isManager ? $dashboard->finance($farm, $user) : null;
        $expenseRatio = 0;
        if ($summary && bccomp($summary['income'], '0', 2) > 0) {
            $expenseRatio = (int) min(100, round(((float) $summary['expense'] / (float) $summary['income']) * 100));
        }

        // Listes courtes : toujours fraîches, jamais en cache
        $batches = CompostBatch::forFarm($farm)->with('stockItem')->orderByDesc('id')->limit(5)->get();

        $lowStock = StockItem::forFarm($farm)
            ->where('status', 'active')
            ->whereColumn('current_quantity', '<', 'minimum_threshold')
            ->orderBy('name')
            ->get();

        $notifications = $user->notifications()->latest()->limit(30)->get()
            ->filter(fn ($n) => ($n->data['farm_id'] ?? null) == $farm->id)
            ->take(5)
            ->values();

        return view('farms.dashboard', compact(
            'farm', 'role', 'isManager', 'stats', 'pipeline', 'batches', 'lowStock', 'notifications', 'summary', 'expenseRatio'
        ));
    }
}
