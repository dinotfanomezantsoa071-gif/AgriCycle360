@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $first = \Illuminate\Support\Str::before(auth()->user()->name, ' ');
    $ringStatuses = [
        [\App\Enums\CompostStatus::Maturing, 'var(--info)'],
        [\App\Enums\CompostStatus::ToCheck, 'var(--warn)'],
        [\App\Enums\CompostStatus::Approved, 'var(--brand)'],
        [\App\Enums\CompostStatus::Rejected, 'var(--danger)'],
        [\App\Enums\CompostStatus::Depleted, 'var(--muted)'],
    ];
    $ringTotal = collect($ringStatuses)->sum(fn ($s) => (int) ($pipeline[$s[0]->value] ?? 0));
    $circ = 2 * M_PI * 54;
    $offset = 0;
    $alerts = $lowStock->count() + $stats['to_check'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title"><h1>Tableau de bord</h1></div>
    </x-slot>

    <div class="nx-bento">

        {{-- Titre éditorial + anneau du cycle --}}
        <section class="nx-hero ac-rise" style="--i:0">
            <div>
                <span class="nx-eyebrow">{{ now()->translatedFormat('l j F Y') }} · {{ $farm->location }} · {{ $role?->label() }}</span>
                <h2>{{ $farm->name }}</h2>
                <p>
                    Bonjour {{ $first }}.
                    @if ($stats['to_check'] > 0)
                        {{ $stats['to_check'] }} lot{{ $stats['to_check'] > 1 ? 's attendent' : ' attend' }} votre contrôle.
                    @else
                        Aucun lot n'attend de contrôle.
                    @endif
                </p>
                <div class="nx-legend">
                    @foreach ($ringStatuses as [$st, $color])
                        <span><i class="nx-dot" style="background:{{ $color }}"></i>{{ $st->label() }} · {{ $pipeline[$st->value] ?? 0 }}</span>
                    @endforeach
                </div>
            </div>
            <div class="nx-ring">
                <svg viewBox="0 0 140 140">
                    <circle class="track" cx="70" cy="70" r="54"/>
                    @foreach ($ringStatuses as [$st, $color])
                        @php $n = (int) ($pipeline[$st->value] ?? 0); $len = $ringTotal ? $circ * $n / $ringTotal : 0; @endphp
                        @if ($n > 0)
                            <circle cx="70" cy="70" r="54" stroke="{{ $color }}" stroke-dasharray="{{ max($len - 3, 0.1) }} {{ $circ }}" stroke-dashoffset="{{ -$offset }}"/>
                        @endif
                        @php $offset += $len; @endphp
                    @endforeach
                </svg>
                <div class="nx-ring-c"><b>{{ $ringTotal }}</b><span>lots</span></div>
            </div>
        </section>

        {{-- Registre de chiffres --}}
        <section class="nx-ledger ac-rise" style="--i:1">
            @foreach ([
                ['Campagnes en cours', $stats['campaigns_active'], ''],
                ['Unités de production', $stats['units'], ''],
                ['Compost disponible', round((float) $stats['compost_available']), 'kg'],
                ['À contrôler', $stats['to_check'], ''],
            ] as [$label, $value, $unit])
                <div class="nx-cell">
                    <small>{{ $label }}</small>
                    <strong><span x-data="counter({{ (int) $value }})" x-text="display">{{ $fmt($value) }}</span>@if ($unit)<em>{{ $unit }}</em>@endif</strong>
                </div>
            @endforeach
        </section>

        {{-- Derniers lots --}}
        <section class="ac-card ac-card-pad nx-s8 ac-rise" style="--i:2">
            <div class="ac-card-head">
                <div><h3 class="ac-card-title">Derniers lots</h3><p class="ac-card-sub">Maturation et stock disponible</p></div>
                <a href="{{ route('compost.index', $farm) }}" class="ac-link">Tout voir</a>
            </div>
            @if ($batches->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:recycle"></iconify-icon>Aucun lot pour le moment.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead><tr><th>Lot</th><th>Statut</th><th>Disponible</th><th>Maturité</th></tr></thead>
                        <tbody>
                        @foreach ($batches as $batch)
                            @php
                                $stocked = in_array($batch->status, [\App\Enums\CompostStatus::Approved, \App\Enums\CompostStatus::Depleted], true);
                                $percent = (int) min(100, round((float) $batch->stockItem->current_quantity / max((float) $batch->produced_quantity, 0.001) * 100));
                            @endphp
                            <tr>
                                <td><a href="{{ route('compost.show', [$farm, $batch->id]) }}" class="ac-cell" style="text-decoration:none;color:inherit"><div><strong>{{ $batch->code }}</strong><small>{{ $qty($batch->produced_quantity) }} kg produits</small></div></a></td>
                                <td><span class="ac-badge tone-{{ $batch->status->tone() }}">{{ $batch->status->label() }}</span></td>
                                <td style="min-width:140px">
                                    @if ($stocked)
                                        <strong>{{ $qty($batch->stockItem->current_quantity) }} kg</strong>
                                        <div class="ac-progress" style="margin-top:6px"><span style="--w:{{ $percent }}%"></span></div>
                                    @else
                                        <span class="ac-muted">En attente</span>
                                    @endif
                                </td>
                                <td>{{ $batch->expected_maturity_date->format('d/m/Y') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="nx-s4" style="display:grid;gap:16px;align-content:start">
            @if ($summary)
                <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                    <span class="nx-eyebrow" style="color:var(--muted)">Marge</span>
                    <div class="ac-kpi-value" style="font-size:2.4rem;margin-top:8px;{{ bccomp($summary['margin'], '0', 2) < 0 ? 'color:var(--danger)' : '' }}">
                        <span x-data="counter({{ (int) round((float) $summary['margin']) }})" x-text="display">{{ $fmt($summary['margin']) }}</span><span class="ac-kpi-unit">Ar</span>
                    </div>
                    <div class="ac-progress ac-progress--warn" style="margin:14px 0 10px"><span style="--w:{{ $expenseRatio }}%"></span></div>
                    <div class="ac-fin-row">
                        <div><small>Recettes</small><span style="color:var(--success)">+ {{ $fmt($summary['income']) }}</span></div>
                        <div style="text-align:right"><small>Dépenses</small><span style="color:var(--danger)">− {{ $fmt($summary['expense']) }}</span></div>
                    </div>
                </section>
            @endif

            <section class="ac-card ac-card-pad ac-rise" style="--i:4">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Dinot Machine</h3>
                        <p class="ac-card-sub">Prédictions et analyses de l'exploitation</p>
                    </div>
                    <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:brain-circuit"></iconify-icon></span>
                </div>
                <a href="{{ route('ml.index', $farm) }}" class="ac-btn ac-btn--primary ac-btn--block">
                    <iconify-icon icon="lucide:sparkles"></iconify-icon> Ouvrir Dinot Machine
                </a>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:5">
                <div class="ac-card-head" style="margin-bottom:6px">
                    <h3 class="ac-card-title">À traiter</h3>
                    <span class="ac-badge {{ $alerts > 0 ? 'tone-warn' : 'tone-success' }}">{{ $alerts }}</span>
                </div>
                @foreach ($lowStock as $item)
                    <div class="nx-row"><i class="nx-dot" style="background:var(--warn);margin-top:6px"></i>
                        <div><strong>Stock bas : {{ $item->name }}</strong><small>{{ $qty($item->current_quantity) }} {{ $item->unit }} (seuil {{ $qty($item->minimum_threshold) }})</small></div></div>
                @endforeach
                @if ($stats['to_check'] > 0)
                    <div class="nx-row"><i class="nx-dot" style="background:var(--info);margin-top:6px"></i>
                        <div><strong>{{ $stats['to_check'] }} lot{{ $stats['to_check'] > 1 ? 's' : '' }} à contrôler</strong><small>Maturation atteinte</small></div></div>
                @endif
                @foreach ($notifications as $notification)
                    <div class="nx-row"><i class="nx-dot" style="background:var(--brand);margin-top:6px"></i>
                        <div><strong>{{ $notification->data['message'] ?? 'Notification' }}</strong><small>{{ $notification->created_at->diffForHumans() }}</small></div></div>
                @endforeach
                @if ($alerts === 0 && $notifications->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:circle-check"></iconify-icon>Rien à signaler.</div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>