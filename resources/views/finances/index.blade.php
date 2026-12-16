@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $income = (float) $summary['income'];
    $expense = (float) $summary['expense'];
    $volume = $income + $expense;
    $incomePct = $volume > 0 ? round($income / $volume * 100) : 0;
    $neg = bccomp($summary['margin'], '0', 2) < 0;
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $openCreate = old('category') !== null; // le modal se rouvre après une erreur de validation
    $today = now()->toDateString();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Finances</h1>
            <p>{{ $farm->name }} · recettes, dépenses et marge</p>
        </div>
    </x-slot>

    <div class="ac-stack">

        {{-- ===== Chiffres du filtre actif ===== --}}
        <section class="nx-ledger ac-rise" style="grid-template-columns:repeat(3,1fr);--i:0">
            <div class="nx-cell">
                <small>Recettes</small>
                <strong style="color:var(--brand-ink)">{{ $fmt($summary['income']) }}<em>Ar</em></strong>
            </div>
            <div class="nx-cell">
                <small>Dépenses</small>
                <strong style="color:var(--danger)">{{ $fmt($summary['expense']) }}<em>Ar</em></strong>
            </div>
            <div class="nx-cell">
                <small>Marge (recettes − dépenses)</small>
                <strong style="{{ $neg ? 'color:var(--danger)' : '' }}">{{ $fmt($summary['margin']) }}<em>Ar</em></strong>
            </div>
        </section>

        {{-- ===== Filtres ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            <div class="ac-toolbar">
                <form method="GET" action="{{ route('finances.index', $farm) }}" class="fin-form" style="flex:1">
                    <div>
                        <label class="ac-label" for="from">Du</label>
                        <input id="from" name="from" type="date" class="ac-input ac-input--plain" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div>
                        <label class="ac-label" for="to">Au</label>
                        <input id="to" name="to" type="date" class="ac-input ac-input--plain" value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <div>
                        <label class="ac-label" for="campaign_id">Campagne</label>
                        <select id="campaign_id" name="campaign_id" class="ac-input ac-input--plain">
                            <option value="">Toutes</option>
                            <option value="none" @selected(($filters['campaign_id'] ?? '') === 'none')>Sans campagne</option>
                            @foreach ($campaigns as $campaign)
                                <option value="{{ $campaign->id }}" @selected((string) ($filters['campaign_id'] ?? '') === (string) $campaign->id)>{{ $campaign->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ac-label" for="type">Type</label>
                        <select id="type" name="type" class="ac-input ac-input--plain">
                            <option value="">Tous</option>
                            <option value="income" @selected(($filters['type'] ?? '') === 'income')>Recettes</option>
                            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>Dépenses</option>
                        </select>
                    </div>
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="ac-btn ac-btn--ghost"><iconify-icon icon="lucide:filter"></iconify-icon> Filtrer</button>
                        @if ($hasFilter)
                            <a href="{{ route('finances.index', $farm) }}" class="ac-btn ac-btn--ghost" aria-label="Effacer les filtres"><iconify-icon icon="lucide:x"></iconify-icon></a>
                        @endif
                    </div>
                </form>

                <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-transaction')">
                    <iconify-icon icon="lucide:plus"></iconify-icon> Nouvelle transaction
                </button>
            </div>

            @error('to') <p class="ac-error">{{ $message }}</p> @enderror

            @if ($volume > 0)
                <div class="fin-split" role="img" aria-label="Part des recettes et des dépenses">
                    <i class="inc" style="width:{{ $incomePct }}%"></i>
                    <i class="exp" style="width:{{ 100 - $incomePct }}%"></i>
                </div>
                <div class="fin-split-legend">
                    <span><i class="nx-dot" style="background:var(--brand)"></i>Recettes {{ $incomePct }} %</span>
                    <span><i class="nx-dot" style="background:var(--signal)"></i>Dépenses {{ 100 - $incomePct }} %</span>
                </div>
            @endif
        </section>

        <div class="ac-dash">

            {{-- ===== Liste des transactions ===== --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Transactions</h3>
                        <p class="ac-card-sub">Une erreur se corrige par une écriture inverse, jamais par une suppression</p>
                    </div>
                    <span class="ac-badge tone-info">{{ $transactions->total() }}</span>
                </div>

                @if ($transactions->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:wallet"></iconify-icon>Aucune transaction ne correspond à ces filtres.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Catégorie</th><th>Campagne</th><th style="text-align:right">Montant</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($transactions as $t)
                                @php
                                    $isIncome = $t->transaction_type === \App\Enums\TransactionType::Income;
                                    $isCorrection = $t->category === \App\Services\FinanceService::CORRECTION_CATEGORY;
                                    $reversed = $reversals->get($t->id);
                                @endphp
                                <tr class="{{ $reversed ? 'fin-reversed' : '' }}">
                                    <td>{{ $t->transaction_date->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="ac-cell">
                                            <span class="ac-chip-icon tone-{{ $isIncome ? 'success' : 'warn' }}" style="width:36px;height:36px;font-size:18px;border-radius:10px">
                                                <iconify-icon icon="{{ $isCorrection ? 'lucide:undo-2' : ($isIncome ? 'lucide:arrow-down-left' : 'lucide:arrow-up-right') }}"></iconify-icon>
                                            </span>
                                            <div>
                                                <strong>{{ $t->category }}</strong>
                                                @if ($t->description)<small>{{ \Illuminate\Support\Str::limit($t->description, 60) }}</small>@endif
                                                @if ($reversed)
                                                    <span class="fin-note">Annulée : {{ $reversed['reason'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($t->campaign)
                                            <a href="{{ route('campaigns.show', [$farm, $t->campaign_id]) }}" class="ac-link">{{ $t->campaign->name }}</a>
                                        @else
                                            <span class="ac-muted">—</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right">
                                        <span class="fin-amount {{ $isIncome ? 'in' : 'out' }}">{{ $isIncome ? '+' : '−' }} {{ $fmt($t->amount) }} Ar</span>
                                    </td>
                                    <td style="text-align:right;min-width:128px">
                                        @if ($reversed)
                                            <span class="ac-badge tone-muted"><iconify-icon icon="lucide:undo-2"></iconify-icon>Annulée</span>
                                        @elseif ($isCorrection)
                                            <span class="ac-badge tone-info">Écriture inverse</span>
                                        @else
                                            <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm"
                                                    @click="$dispatch('open-reverse', { id: {{ $t->id }}, label: @js($t->category . ' · ' . $fmt($t->amount) . ' Ar') })">
                                                <iconify-icon icon="lucide:undo-2"></iconify-icon> Annuler
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($transactions->hasPages())
                        <div class="ac-pager">
                            <span class="ac-muted">Page {{ $transactions->currentPage() }} sur {{ $transactions->lastPage() }}</span>
                            <div style="display:flex;gap:8px">
                                <a href="{{ $transactions->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $transactions->onFirstPage() ? 'is-disabled' : '' }}">
                                    <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                                </a>
                                <a href="{{ $transactions->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $transactions->hasMorePages() ? '' : 'is-disabled' }}">
                                    Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                </a>
                            </div>
                        </div>
                    @endif
                @endif
            </section>

            {{-- ===== Marge par campagne ===== --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                <div class="ac-card-head" style="margin-bottom:6px">
                    <div>
                        <h3 class="ac-card-title">Marge par campagne</h3>
                        <p class="ac-card-sub">Sur la période choisie</p>
                    </div>
                    <span class="ac-chip-icon tone-success" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="lucide:sprout"></iconify-icon></span>
                </div>

                @forelse ($perCampaign as $row)
                    <a href="{{ route('campaigns.show', [$farm, $row['id']]) }}" class="fin-camp" style="color:inherit;text-decoration:none">
                        <strong>{{ $row['name'] }}</strong>
                        <span class="fin-amount {{ bccomp($row['margin'], '0', 2) < 0 ? 'out' : 'in' }}">{{ $fmt($row['margin']) }} Ar</span>
                        <small>+ {{ $fmt($row['income']) }} · − {{ $fmt($row['expense']) }}</small>
                    </a>
                @empty
                    <div class="ac-empty"><iconify-icon icon="lucide:sprout"></iconify-icon>Aucune transaction liée à une campagne.</div>
                @endforelse
            </section>
        </div>
    </div>

    {{-- ===== Modal : nouvelle transaction ===== --}}
    <x-dialog name="create-transaction" title="Nouvelle transaction" subtitle="Recette ou dépense, liée ou non à une campagne."
              icon="lucide:wallet" size="md" :open="$openCreate">
        <form method="POST" action="{{ route('finances.store', $farm) }}" class="ac-form"
              x-data="{ sending: false, type: @js(old('transaction_type', 'income')) }" @submit="sending = true">
            @csrf
            @include('layouts.partials.form-errors')

            <div>
                <label class="ac-label">Type</label>
                <div class="pf-seg">
                    <button type="button" :class="{ 'is-on': type === 'income' }" @click="type = 'income'"><iconify-icon icon="lucide:arrow-down-left"></iconify-icon> Recette</button>
                    <button type="button" :class="{ 'is-on': type === 'expense' }" @click="type = 'expense'"><iconify-icon icon="lucide:arrow-up-right"></iconify-icon> Dépense</button>
                </div>
                <input type="hidden" name="transaction_type" :value="type">
            </div>

            <div class="ac-form-grid ac-form-grid--2">
                <div>
                    <label class="ac-label" for="category">Catégorie</label>
                    <input id="category" name="category" type="text" list="fin-categories" class="ac-input ac-input--plain" value="{{ old('category') }}" maxlength="80" placeholder="Vente de tomates" required>
                    <datalist id="fin-categories">
                        @foreach ($categories as $category)<option value="{{ $category }}">@endforeach
                    </datalist>
                </div>
                <div>
                    <label class="ac-label" for="amount">Montant (Ar)</label>
                    <input id="amount" name="amount" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('amount') }}" placeholder="500 000" required>
                </div>
                <div>
                    <label class="ac-label" for="transaction_date">Date</label>
                    <input id="transaction_date" name="transaction_date" type="date" class="ac-input ac-input--plain" value="{{ old('transaction_date', $today) }}" max="{{ $today }}" required>
                </div>
                <div>
                    <label class="ac-label" for="tx_campaign">Campagne (facultatif)</label>
                    <select id="tx_campaign" name="campaign_id" class="ac-input ac-input--plain">
                        <option value="">Aucune</option>
                        @foreach ($campaigns as $campaign)
                            <option value="{{ $campaign->id }}" @selected((string) old('campaign_id') === (string) $campaign->id)>{{ $campaign->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="ac-label" for="description">Description</label>
                <textarea id="description" name="description" class="ac-input" maxlength="500" placeholder="Facture, client, précision...">{{ old('description') }}</textarea>
            </div>

            <div class="md-foot">
                <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-transaction')">Annuler</button>
                <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:save"></iconify-icon> Enregistrer</button>
            </div>
        </form>
    </x-dialog>

    {{-- ===== Modal : annuler une transaction (écriture inverse) ===== --}}
    <x-dialog name="reverse-transaction" title="Annuler la transaction" subtitle="Une écriture inverse sera créée, l'original reste dans l'historique."
              icon="lucide:undo-2" size="md">
        <div x-data="{ id: null, label: '', sending: false }"
             x-on:open-reverse.window="id = $event.detail.id; label = $event.detail.label; sending = false; $dispatch('open-dialog', 'reverse-transaction')">
            <form method="POST" class="ac-form" :action="id ? @js(url('/farms/' . $farm->id . '/finances')) + '/' + id + '/reverse' : '#'" @submit="sending = true">
                @csrf

                <div class="nx-viol" style="margin-top:0">
                    <iconify-icon icon="lucide:info"></iconify-icon>
                    <div><strong x-text="label"></strong><span>Cette transaction sera neutralisée par une écriture de correction du même montant.</span></div>
                </div>

                <div>
                    <label class="ac-label" for="reverse_reason">Motif de l'annulation</label>
                    <textarea id="reverse_reason" name="reason" class="ac-input" maxlength="300" required placeholder="Ex. erreur de saisie, facture annulée par le client"></textarea>
                    <p class="ac-hint">Le motif est conservé dans le journal d'audit avec votre nom et la date.</p>
                </div>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'reverse-transaction')">Retour</button>
                    <button type="submit" class="ac-btn ac-btn--danger" :disabled="sending"><iconify-icon icon="lucide:undo-2"></iconify-icon> Annuler la transaction</button>
                </div>
            </form>
        </div>
    </x-dialog>
</x-app-layout>