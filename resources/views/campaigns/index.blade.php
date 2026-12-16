@php
    $total = $counts->sum();
    $span = fn ($c) => max(abs($c->start_date->diffInDays($c->expected_end_date)), 1);
    $openCreate = old('name') !== null || session('needs_override'); // se rouvre après une erreur
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Campagnes</h1>
            <p>{{ $farm->name }} · cycles de production</p>
        </div>
    </x-slot>

    <div class="ac-stack">
        <section class="ac-card ac-card-pad ac-rise" style="--i:0">
            <div class="ac-toolbar">
                <div class="ac-filters">
                    <a href="{{ route('campaigns.index', ['farm' => $farm, 'q' => $search ?: null]) }}" class="ac-filter {{ $status ? '' : 'is-active' }}">
                        Toutes <b>{{ $total }}</b>
                    </a>
                    @foreach (\App\Enums\CampaignStatus::cases() as $s)
                        <a href="{{ route('campaigns.index', ['farm' => $farm, 'status' => $s->value, 'q' => $search ?: null]) }}"
                           class="ac-filter {{ $status === $s ? 'is-active' : '' }}">
                            <iconify-icon icon="{{ $s->icon() }}"></iconify-icon>{{ $s->label() }} <b>{{ $counts[$s->value] ?? 0 }}</b>
                        </a>
                    @endforeach
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                    <form method="GET" action="{{ route('campaigns.index', $farm) }}" class="ac-search">
                        @if ($status)<input type="hidden" name="status" value="{{ $status->value }}">@endif
                        <div class="ac-input-wrap">
                            <iconify-icon icon="lucide:search"></iconify-icon>
                            <input type="search" name="q" value="{{ $search }}" class="ac-input" placeholder="Rechercher une campagne">
                        </div>
                    </form>

                    @can('create', [\App\Models\Campaign::class, $farm])
                        <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-campaign')">
                            <iconify-icon icon="lucide:plus"></iconify-icon> Nouvelle campagne
                        </button>
                    @endcan
                </div>
            </div>
        </section>

        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            @if ($campaigns->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:sprout"></iconify-icon>Aucune campagne ne correspond à cette recherche.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead>
                            <tr><th>Campagne</th><th>Parcelle</th><th>Famille</th><th>Période</th><th>Statut</th><th></th></tr>
                        </thead>
                        <tbody>
                        @foreach ($campaigns as $campaign)
                            @php
                                $elapsed = $campaign->start_date->diffInDays(today());
                                $percent = $campaign->status === \App\Enums\CampaignStatus::Completed
                                    ? 100 : (int) min(100, max(0, round($elapsed / $span($campaign) * 100)));
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('campaigns.show', [$farm, $campaign->id]) }}" class="ac-cell" style="text-decoration:none;color:inherit">
                                        <span class="ac-chip-icon tone-{{ $campaign->status->tone() }}" style="width:40px;height:40px;font-size:20px;border-radius:10px">
                                            <iconify-icon icon="{{ $campaign->status->icon() }}"></iconify-icon>
                                        </span>
                                        <div><strong>{{ $campaign->name }}</strong><small>{{ $campaign->production_name }}</small></div>
                                    </a>
                                </td>
                                <td>{{ $campaign->productionUnit->code }}<small class="ac-muted" style="display:block">{{ $campaign->productionUnit->name }}</small></td>
                                <td>{{ $campaign->crop_family ?? '—' }}</td>
                                <td style="min-width:170px">
                                    {{ $campaign->start_date->format('d/m/Y') }} au {{ $campaign->expected_end_date->format('d/m/Y') }}
                                    @if ($campaign->status === \App\Enums\CampaignStatus::InProgress)
                                        <div class="ac-progress" style="margin-top:6px"><span style="--w:{{ $percent }}%"></span></div>
                                    @endif
                                </td>
                                <td><span class="ac-badge tone-{{ $campaign->status->tone() }}">{{ $campaign->status->label() }}</span></td>
                                <td style="text-align:right">
                                    <a href="{{ route('campaigns.show', [$farm, $campaign->id]) }}" class="ac-btn ac-btn--ghost ac-btn--sm">
                                        Ouvrir <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($campaigns->hasPages())
                    <div class="ac-pager">
                        <span class="ac-muted">Page {{ $campaigns->currentPage() }} sur {{ $campaigns->lastPage() }}</span>
                        <div style="display:flex;gap:8px">
                            <a href="{{ $campaigns->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $campaigns->onFirstPage() ? 'is-disabled' : '' }}">
                                <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                            </a>
                            <a href="{{ $campaigns->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $campaigns->hasMorePages() ? '' : 'is-disabled' }}">
                                Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                            </a>
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>

    @can('create', [\App\Models\Campaign::class, $farm])
        <x-dialog name="create-campaign" title="Nouvelle campagne" subtitle="La rotation est vérifiée en direct avant l'envoi."
                  icon="lucide:sprout" size="lg" :open="$openCreate">
            @include('campaigns._form', ['farm' => $farm, 'units' => $units, 'families' => $families, 'bare' => true])
        </x-dialog>
    @endcan
</x-app-layout>