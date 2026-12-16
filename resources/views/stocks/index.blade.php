@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $total = $counts->sum();
    $openCreate = old('sku') !== null; // le modal se rouvre après une erreur
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Stocks</h1>
            <p>{{ $farm->name }} · intrants, aliments et compost</p>
        </div>
    </x-slot>

    <div class="ac-stack">
        <section class="ac-card ac-card-pad ac-rise" style="--i:0">
            <div class="ac-toolbar">
                <div class="ac-filters">
                    <a href="{{ route('stocks.index', ['farm' => $farm, 'q' => $search ?: null]) }}" class="ac-filter {{ ($category || $onlyLow) ? '' : 'is-active' }}">
                        Tous <b>{{ $total }}</b>
                    </a>
                    @foreach (\App\Enums\StockCategory::cases() as $c)
                        <a href="{{ route('stocks.index', ['farm' => $farm, 'category' => $c->value, 'q' => $search ?: null]) }}"
                           class="ac-filter {{ $category === $c ? 'is-active' : '' }}">
                            <iconify-icon icon="{{ $c->icon() }}"></iconify-icon>{{ $c->label() }} <b>{{ $counts[$c->value] ?? 0 }}</b>
                        </a>
                    @endforeach
                    <a href="{{ route('stocks.index', ['farm' => $farm, 'low' => 1, 'q' => $search ?: null]) }}" class="ac-filter {{ $onlyLow ? 'is-active' : '' }}">
                        <iconify-icon icon="lucide:triangle-alert"></iconify-icon>Stock bas <b>{{ $lowCount }}</b>
                    </a>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                    <form method="GET" action="{{ route('stocks.index', $farm) }}" class="ac-search">
                        @if ($category)<input type="hidden" name="category" value="{{ $category->value }}">@endif
                        @if ($onlyLow)<input type="hidden" name="low" value="1">@endif
                        <div class="ac-input-wrap">
                            <iconify-icon icon="lucide:search"></iconify-icon>
                            <input type="search" name="q" value="{{ $search }}" class="ac-input" placeholder="Nom ou code article">
                        </div>
                    </form>

                    @can('create', [\App\Models\StockItem::class, $farm])
                        <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-item')">
                            <iconify-icon icon="lucide:plus"></iconify-icon> Nouvel article
                        </button>
                    @endcan
                </div>
            </div>
        </section>

        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            @if ($items->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:package"></iconify-icon>Aucun article ne correspond à cette recherche.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead>
                            <tr><th>Article</th><th>Catégorie</th><th>Quantité</th><th>Seuil minimal</th><th>État</th><th></th></tr>
                        </thead>
                        <tbody>
                        @foreach ($items as $item)
                            @php
                                $low = (float) $item->current_quantity < (float) $item->minimum_threshold;
                                $cat = $item->category;
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('stocks.show', [$farm, $item->id]) }}" class="ac-cell" style="text-decoration:none;color:inherit">
                                        <span class="ac-chip-icon tone-{{ $low ? 'warn' : 'success' }}" style="width:40px;height:40px;font-size:20px;border-radius:10px">
                                            <iconify-icon icon="{{ $cat->icon() }}"></iconify-icon>
                                        </span>
                                        <div><strong>{{ $item->name }}</strong><small>{{ $item->sku }}</small></div>
                                    </a>
                                </td>
                                <td><span class="ac-badge tone-info">{{ $cat->label() }}</span></td>
                                <td><strong>{{ $qty($item->current_quantity) }} {{ $item->unit }}</strong></td>
                                <td>{{ $qty($item->minimum_threshold) }} {{ $item->unit }}</td>
                                <td>
                                    @if ($low)
                                        <span class="ac-badge tone-warn"><iconify-icon icon="lucide:triangle-alert"></iconify-icon>Stock bas</span>
                                    @else
                                        <span class="ac-badge tone-success"><iconify-icon icon="lucide:circle-check"></iconify-icon>Suffisant</span>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ route('stocks.show', [$farm, $item->id]) }}" class="ac-btn ac-btn--ghost ac-btn--sm">
                                        Ouvrir <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($items->hasPages())
                    <div class="ac-pager">
                        <span class="ac-muted">Page {{ $items->currentPage() }} sur {{ $items->lastPage() }}</span>
                        <div style="display:flex;gap:8px">
                            <a href="{{ $items->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $items->onFirstPage() ? 'is-disabled' : '' }}">
                                <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                            </a>
                            <a href="{{ $items->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $items->hasMorePages() ? '' : 'is-disabled' }}">
                                Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                            </a>
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>

    @can('create', [\App\Models\StockItem::class, $farm])
        <x-dialog name="create-item" title="Nouvel article" subtitle="Le stock initial est enregistré comme un mouvement tracé."
                  icon="lucide:package-plus" size="md" :open="$openCreate">
            <form method="POST" action="{{ route('stocks.store', $farm) }}" class="ac-form" x-data="{ sending: false }" @submit="sending = true">
                @csrf
                @include('layouts.partials.form-errors')

                <div class="ac-form-grid ac-form-grid--2">
                    <div>
                        <label class="ac-label" for="sku">Code article</label>
                        <input id="sku" name="sku" type="text" class="ac-input ac-input--plain" value="{{ old('sku') }}" maxlength="60" placeholder="ENG-NPK" required>
                    </div>
                    <div>
                        <label class="ac-label" for="name">Nom</label>
                        <input id="name" name="name" type="text" class="ac-input ac-input--plain" value="{{ old('name') }}" maxlength="120" placeholder="Engrais NPK" required>
                    </div>
                    <div>
                        <label class="ac-label" for="category">Catégorie</label>
                        <select id="category" name="category" class="ac-input ac-input--plain" required>
                            @foreach (\App\Enums\StockCategory::manual() as $c)
                                <option value="{{ $c->value }}" @selected(old('category', 'fertilizer') === $c->value)>{{ $c->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ac-label" for="unit">Unité</label>
                        <input id="unit" name="unit" type="text" class="ac-input ac-input--plain" value="{{ old('unit', 'kg') }}" maxlength="20" required>
                    </div>
                    <div>
                        <label class="ac-label" for="initial_quantity">Stock initial</label>
                        <input id="initial_quantity" name="initial_quantity" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('initial_quantity') }}" placeholder="0">
                    </div>
                    <div>
                        <label class="ac-label" for="minimum_threshold">Seuil minimal d'alerte</label>
                        <input id="minimum_threshold" name="minimum_threshold" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('minimum_threshold') }}" placeholder="0">
                    </div>
                </div>
                <p class="ac-hint">Quand le stock passe sous le seuil, le responsable est notifié. Le compost se crée avec son lot.</p>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-item')">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:save"></iconify-icon> Créer l'article</button>
                </div>
            </form>
        </x-dialog>
    @endcan
</x-app-layout>