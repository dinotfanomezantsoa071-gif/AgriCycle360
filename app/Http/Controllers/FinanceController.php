<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\ReverseTransactionRequest;
use App\Http\Requests\StoreFinancialTransactionRequest;
use App\Models\Campaign;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FinanceController extends Controller
{
    public function __construct(private FinanceService $service) {}

    public function index(Request $request, Farm $farm)
    {
        // RM09 : toute la page est réservée au responsable (403 pour un agent)
        Gate::authorize('viewSummary', [FinancialTransaction::class, $farm]);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'campaign_id' => ['nullable', 'string', 'max:12'],
            'type' => ['nullable', 'in:income,expense'],
            'q' => ['nullable', 'string', 'max:80'],
        ], [
            'to.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ]);

        $filters['q'] = isset($filters['q']) ? trim($filters['q']) : null;

        $data = $this->service->listing($farm, $request->user(), $filters);

        $campaigns = Campaign::forFarm($farm)->orderByDesc('start_date')->get(['id', 'name']);

        $categories = FinancialTransaction::forFarm($farm)
            ->where('category', '!=', FinanceService::CORRECTION_CATEGORY)
            ->distinct()->orderBy('category')->pluck('category');

        return view('finances.index', [
            'farm' => $farm,
            'filters' => $filters,
            'transactions' => $data['transactions'],
            'reversals' => $data['reversals'],
            'summary' => $data['summary'],
            'perCampaign' => $data['perCampaign'],
            'campaigns' => $campaigns,
            'categories' => $categories,
        ]);
    }

    public function store(StoreFinancialTransactionRequest $request, Farm $farm): RedirectResponse
    {
        $data = $request->validated();
        $campaign = ! empty($data['campaign_id']) ? Campaign::forFarm($farm)->findOrFail($data['campaign_id']) : null;

        try {
            $this->service->record(
                $farm,
                $request->user(),
                TransactionType::from($data['transaction_type']),
                $data['category'],
                (string) $data['amount'],
                $data['transaction_date'],
                $campaign,
                $data['description'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('finances.index', $farm)->with('success', 'Transaction enregistrée.');
    }

    // Annulation = écriture inverse tracée, jamais une suppression
    public function reverse(ReverseTransactionRequest $request, Farm $farm, int $transaction): RedirectResponse
    {
        // La transaction est cherchée DANS l'exploitation de l'URL : une autre exploitation donne 404 (RM01)
        $transaction = FinancialTransaction::forFarm($farm)->findOrFail($transaction);

        try {
            $this->service->reverse($transaction, $request->user(), $request->validated('reason'));
        } catch (BusinessRuleException $e) {
            return redirect()->route('finances.index', $farm)->with('error', $e->getMessage());
        }

        return redirect()->route('finances.index', $farm)
            ->with('success', 'Transaction annulée : une écriture inverse a été créée.');
    }
}
