@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $total = $counts->sum();
    $filterStatuses = collect(\App\Enums\CompostStatus::cases())->reject(fn ($s) => $s === \App\Enums\CompostStatus::Preparing);
    $openCreate = old('code') !== null; // le modal se rouvre après une erreur de validation
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Lots de compost</h1>
            <p>{{ $farm->name }} · suivi de la maturation et validation</p>
        </div>
    </x-slot>

    <div class="ac-stack">
        <section class="ac-card ac-card-pad ac-rise" style="--i:0">
            <div class="ac-toolbar">
                <div class="ac-filters">
                    <a href="{{ route('compost.index', ['farm' => $farm, 'q' => $search ?: null]) }}" class="ac-filter {{ $status ? '' : 'is-active' }}">
                        Tous <b>{{ $total }}</b>
                    </a>
                    @foreach ($filterStatuses as $s)
                        <a href="{{ route('compost.index', ['farm' => $farm, 'status' => $s->value, 'q' => $search ?: null]) }}"
                           class="ac-filter {{ $status === $s ? 'is-active' : '' }}">
                            <iconify-icon icon="{{ $s->icon() }}"></iconify-icon>{{ $s->label() }} <b>{{ $counts[$s->value] ?? 0 }}</b>
                        </a>
                    @endforeach
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                    <form method="GET" action="{{ route('compost.index', $farm) }}" class="ac-search">
                        @if ($status)<input type="hidden" name="status" value="{{ $status->value }}">@endif
                        <div class="ac-input-wrap">
                            <iconify-icon icon="lucide:search"></iconify-icon>
                            <input type="search" name="q" value="{{ $search }}" class="ac-input" placeholder="Rechercher un code de lot">
                        </div>
                    </form>

                    @if ($createData)
                        <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-batch')">
                            <iconify-icon icon="lucide:plus"></iconify-icon> Nouveau lot
                        </button>
                    @endif
                </div>
            </div>
        </section>

        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            @if ($batches->isEmpty())
                <div class="ac-empty">
                    <iconify-icon icon="lucide:recycle"></iconify-icon>
                    Aucun lot ne correspond à cette recherche.
                </div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead>
                            <tr><th>Lot</th><th>Statut</th><th>Disponible</th><th>Maturité prévue</th><th></th></tr>
                        </thead>
                        <tbody>
                        @foreach ($batches as $batch)
                            @php
                                $available = (float) $batch->stockItem->current_quantity;
                                $produced = max((float) $batch->produced_quantity, 0.001);
                                $percent = (int) min(100, round($available / $produced * 100));
                                $stocked = in_array($batch->status, [\App\Enums\CompostStatus::Approved, \App\Enums\CompostStatus::Depleted], true);
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('compost.show', [$farm, $batch->id]) }}" class="ac-cell" style="text-decoration:none;color:inherit">
                                        <span class="ac-chip-icon tone-{{ $batch->status->tone() }}" style="width:40px;height:40px;font-size:20px;border-radius:13px">
                                            <iconify-icon icon="{{ $batch->status->icon() }}"></iconify-icon>
                                        </span>
                                        <div><strong>{{ $batch->code }}</strong><small>{{ $qty($batch->produced_quantity) }} kg produits</small></div>
                                    </a>
                                </td>
                                <td><span class="ac-badge tone-{{ $batch->status->tone() }}">{{ $batch->status->label() }}</span></td>
                                <td style="min-width:150px">
                                    @if ($stocked)
                                        <strong>{{ $qty($available) }} kg</strong>
                                        <div class="ac-progress" style="margin-top:6px"><span style="--w:{{ $percent }}%"></span></div>
                                    @else
                                        <span class="ac-muted">En attente de validation</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $batch->expected_maturity_date->format('d/m/Y') }}
                                    <small class="ac-muted" style="display:block">{{ $batch->expected_maturity_date->diffForHumans() }}</small>
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ route('compost.show', [$farm, $batch->id]) }}" class="ac-btn ac-btn--ghost ac-btn--sm">
                                        Ouvrir <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($batches->hasPages())
                    <div class="ac-pager">
                        <span class="ac-muted">Page {{ $batches->currentPage() }} sur {{ $batches->lastPage() }}</span>
                        <div style="display:flex;gap:8px">
                            <a href="{{ $batches->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $batches->onFirstPage() ? 'is-disabled' : '' }}">
                                <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                            </a>
                            <a href="{{ $batches->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $batches->hasMorePages() ? '' : 'is-disabled' }}">
                                Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                            </a>
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>

    @if ($createData)
        <x-dialog name="create-batch" title="Nouveau lot de compost" subtitle="Créé en maturation, utilisable après validation du responsable."
                  icon="lucide:flask-conical" size="lg" :open="$openCreate">
            @include('compost._form', ['farm' => $farm, 'suggestedCode' => $createData['suggestedCode'], 'sources' => $createData['sources'], 'bare' => true])
        </x-dialog>
    @endif
</x-app-layout>