@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $low = (float) $item->current_quantity < (float) $item->minimum_threshold;
    $cat = $item->category;
    $isCompost = $cat === \App\Enums\StockCategory::Compost;
    $openMove = old('quantity') !== null; // le modal se rouvre après une erreur
    $mlResult = session('ml_result');

    $details = [
        ['Code', $item->sku],
        ['Catégorie', $cat->label()],
        ['Unité', $item->unit],
        ['Seuil minimal', $qty($item->minimum_threshold) . ' ' . $item->unit],
    ];

    $types = [\App\Enums\MovementType::Entry, \App\Enums\MovementType::Exit, \App\Enums\MovementType::Consumption];
    if ($canAdjust) { $types[] = \App\Enums\MovementType::Adjustment; }
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>{{ $item->name }}</h1>
            <p><a href="{{ route('stocks.index', $farm) }}" class="ac-link">Stocks</a> / {{ $item->name }}</p>
        </div>
    </x-slot>

    <div class="ac-dash">

        {{-- ===== Historique des mouvements ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:0">
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Mouvements</h3>
                    <p class="ac-card-sub">Chaque entrée et sortie est tracée, rien n'est jamais supprimé</p>
                </div>
                @if (! $isCompost)
                    <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'move-stock')">
                        <iconify-icon icon="lucide:arrow-left-right"></iconify-icon> Nouveau mouvement
                    </button>
                @endif
            </div>

            @if ($movements->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:package"></iconify-icon>Aucun mouvement pour le moment.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead><tr><th>Date</th><th>Type</th><th>Quantité</th><th>Origine</th><th>Par</th><th>Remarque</th></tr></thead>
                        <tbody>
                        @foreach ($movements as $movement)
                            @php $isIn = $movement->direction === \App\Enums\MovementDirection::In; @endphp
                            <tr>
                                <td>{{ $movement->movement_date->format('d/m/Y H:i') }}</td>
                                <td>
                                    <span class="ac-badge tone-{{ $isIn ? 'success' : 'warn' }}">
                                        <iconify-icon icon="{{ $isIn ? 'lucide:arrow-down-left' : 'lucide:arrow-up-right' }}"></iconify-icon>{{ $movement->movement_type->label() }}
                                    </span>
                                </td>
                                <td><strong>{{ $isIn ? '+' : '−' }} {{ $qty($movement->quantity) }} {{ $item->unit }}</strong></td>
                                <td>
                                    @if ($movement->compostBatch)
                                        <a href="{{ route('compost.show', [$farm, $movement->compost_batch_id]) }}" class="ac-link">{{ $movement->compostBatch->code }}</a>
                                    @endif
                                    @if ($movement->campaign)
                                        <a href="{{ route('campaigns.show', [$farm, $movement->campaign_id]) }}" class="ac-link" style="display:block">{{ $movement->campaign->name }}</a>
                                    @endif
                                    @if (! $movement->compostBatch && ! $movement->campaign)<span class="ac-muted">—</span>@endif
                                </td>
                                <td>{{ $movement->performer?->name }}</td>
                                <td>{{ $movement->notes ? \Illuminate\Support\Str::limit($movement->notes, 50) : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($movements->hasPages())
                    <div class="ac-pager">
                        <span class="ac-muted">Page {{ $movements->currentPage() }} sur {{ $movements->lastPage() }}</span>
                        <div style="display:flex;gap:8px">
                            <a href="{{ $movements->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $movements->onFirstPage() ? 'is-disabled' : '' }}">
                                <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                            </a>
                            <a href="{{ $movements->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $movements->hasMorePages() ? '' : 'is-disabled' }}">
                                Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                            </a>
                        </div>
                    </div>
                @endif
            @endif
        </section>

        {{-- ===== Colonne latérale ===== --}}
        <div class="ac-stack">
            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <span class="nx-eyebrow" style="color:var(--muted)">Quantité disponible</span>
                <div class="ac-kpi-value" style="font-size:2.6rem;margin-top:8px">
                    {{ $qty($item->current_quantity) }}<span class="ac-kpi-unit">{{ $item->unit }}</span>
                </div>
                <div style="margin-top:12px">
                    @if ($low)
                        <span class="ac-badge tone-warn"><iconify-icon icon="lucide:triangle-alert"></iconify-icon>Sous le seuil d'alerte</span>
                    @else
                        <span class="ac-badge tone-success"><iconify-icon icon="lucide:circle-check"></iconify-icon>Stock suffisant</span>
                    @endif
                </div>

                <div class="ac-detail-grid" style="grid-template-columns:repeat(2,1fr);margin-top:18px">
                    @foreach ($details as [$label, $value])
                        <div class="ac-detail"><small>{{ $label }}</small><strong>{{ $value }}</strong></div>
                    @endforeach
                </div>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Dinot Machine</h3>
                        <p class="ac-card-sub">Prévision du stock pour cet article</p>
                    </div>
                    <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:package-search"></iconify-icon></span>
                </div>

                @if ($mlResult)
                    <div class="ac-alert ac-alert--success">
                        <strong>Résultat : {{ is_array($mlResult['prediction'] ?? null) ? json_encode($mlResult['prediction']) : ($mlResult['prediction'] ?? '—') }}</strong>
                    </div>
                @endif

                <form method="POST" action="{{ route('ml.inventory', $farm) }}" class="ac-form">
                    @csrf
                    <div class="ac-form-grid ac-form-grid--2">
                        <label>Stock initial<input name="initial_stock" type="number" step="0.01" min="0" value="{{ $item->current_quantity }}" class="ac-input ac-input--plain" required></label>
                        <label>Entrées<input name="entries" type="number" step="0.01" min="0" value="0" class="ac-input ac-input--plain" required></label>
                        <label>Sorties<input name="outputs" type="number" step="0.01" min="0" value="0" class="ac-input ac-input--plain" required></label>
                        <label>Historique consommation<input name="consumption_history" type="number" step="0.01" min="0" value="0" class="ac-input ac-input--plain" required></label>
                        <label>Fréquence<input name="usage_frequency" type="number" step="0.01" min="0" value="1" class="ac-input ac-input--plain" required></label>
                        <label>Période (mois)<input name="period" type="number" min="1" max="12" value="{{ now()->month }}" class="ac-input ac-input--plain" required></label>
                    </div>
                    <input name="product_type" type="hidden" value="{{ $item->name }}">
                    <button type="submit" class="ac-btn ac-btn--primary ac-btn--block"><iconify-icon icon="lucide:brain-circuit"></iconify-icon> Prévoir le stock</button>
                </form>
            </section>

            @if ($isCompost && $item->compostBatch)
                <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                    <div class="nx-viol is-ok" style="margin-top:0">
                        <iconify-icon icon="lucide:recycle"></iconify-icon>
                        <div>
                            <strong>Stock géré par un lot</strong>
                            <span>Ce stock entre à la validation du lot et sort à chaque utilisation sur une campagne.</span>
                        </div>
                    </div>
                    <a href="{{ route('compost.show', [$farm, $item->compostBatch->id]) }}" class="ac-btn ac-btn--ghost ac-btn--block" style="margin-top:14px">
                        Ouvrir le lot {{ $item->compostBatch->code }} <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                    </a>
                </section>
            @endif
        </div>
    </div>

    @if (! $isCompost)
        <x-dialog name="move-stock" title="Nouveau mouvement" subtitle="{{ $item->name }} · disponible : {{ $qty($item->current_quantity) }} {{ $item->unit }}"
                  icon="lucide:arrow-left-right" size="md" :open="$openMove">
            <form method="POST" action="{{ route('stocks.movements.store', [$farm, $item->id]) }}" class="ac-form"
                  x-data="{ type: @js(old('movement_type', 'entry')), sending: false }" @submit="sending = true">
                @csrf
                @include('layouts.partials.form-errors')

                <div>
                    <label class="ac-label" for="movement_type">Type de mouvement</label>
                    <select id="movement_type" name="movement_type" class="ac-input ac-input--plain" x-model="type" required>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="type === 'adjustment'" x-cloak>
                    <label class="ac-label" for="direction">Sens de l'ajustement</label>
                    <select id="direction" name="direction" class="ac-input ac-input--plain" :disabled="type !== 'adjustment'">
                        <option value="in" @selected(old('direction') === 'in')>Ajouter au stock</option>
                        <option value="out" @selected(old('direction') === 'out')>Retirer du stock</option>
                    </select>
                </div>

                <div>
                    <label class="ac-label" for="quantity">Quantité ({{ $item->unit }})</label>
                    <input id="quantity" name="quantity" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('quantity') }}" placeholder="25" required>
                </div>

                <div>
                    <label class="ac-label" for="notes"><span x-text="type === 'adjustment' ? 'Motif (obligatoire)' : 'Remarque'"></span></label>
                    <textarea id="notes" name="notes" class="ac-input" maxlength="500" :required="type === 'adjustment'"
                              placeholder="Ex. livraison du fournisseur, inventaire du 5 décembre">{{ old('notes') }}</textarea>
                    <p class="ac-hint" x-show="type === 'adjustment'" x-cloak>Un ajustement corrige l'inventaire : il est tracé avec son motif, jamais effacé.</p>
                </div>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'move-stock')">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:check"></iconify-icon> Enregistrer</button>
                </div>
            </form>
        </x-dialog>
    @endif
</x-app-layout>