@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $status = $campaign->status;
    $span = max(abs($campaign->start_date->diffInDays($campaign->expected_end_date)), 1);
    $elapsed = $campaign->start_date->diffInDays(today());
    $percent = $status === \App\Enums\CampaignStatus::Completed ? 100 : (int) min(100, max(0, round($elapsed / $span * 100)));

    $details = [
        ['Parcelle', $campaign->productionUnit->code . ' · ' . $campaign->productionUnit->name],
        ['Production', $campaign->production_name],
        ['Famille', $campaign->crop_family ?? 'Sans famille (animale)'],
        ['Début', $campaign->start_date->format('d/m/Y')],
        ['Fin prévue', $campaign->expected_end_date->format('d/m/Y')],
        ['Fin réelle', $campaign->end_date?->format('d/m/Y') ?? '—'],
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>{{ $campaign->name }}</h1>
            <p><a href="{{ route('campaigns.index', $farm) }}" class="ac-link">Campagnes</a> / {{ $campaign->name }}</p>
        </div>
    </x-slot>

    <div class="ac-dash">

        {{-- ===== Colonne principale ===== --}}
        <div class="ac-stack">

            <section class="ac-card ac-card-pad ac-rise" style="--i:0">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Vue d'ensemble</h3>
                        <p class="ac-card-sub">Créée par {{ $campaign->creator?->name ?? '—' }}</p>
                    </div>
                    <span class="ac-badge tone-{{ $status->tone() }}"><iconify-icon icon="{{ $status->icon() }}"></iconify-icon>{{ $status->label() }}</span>
                </div>

                <div class="ac-detail-grid">
                    @foreach ($details as [$label, $value])
                        <div class="ac-detail"><small>{{ $label }}</small><strong>{{ $value }}</strong></div>
                    @endforeach
                </div>

                @if ($status === \App\Enums\CampaignStatus::InProgress)
                    <div style="margin-top:18px">
                        <div style="display:flex;justify-content:space-between;font-size:.8rem;font-weight:600" class="ac-muted">
                            <span>Avancement dans le temps</span><span>{{ $percent }} %</span>
                        </div>
                        <div class="ac-progress" style="margin-top:8px"><span style="--w:{{ $percent }}%"></span></div>
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Historique de la parcelle</h3>
                        <p class="ac-card-sub">Les campagnes successives sur {{ $campaign->productionUnit->code }}, base de la rotation</p>
                    </div>
                </div>
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead><tr><th>Campagne</th><th>Famille</th><th>Période</th><th>Statut</th></tr></thead>
                        <tbody>
                        @foreach ($history as $item)
                            <tr>
                                <td>
                                    <strong>{{ $item->name }}</strong>
                                    @if ($item->id === $campaign->id)<span class="ac-badge tone-info" style="margin-left:6px">Cette campagne</span>@endif
                                </td>
                                <td>{{ $item->crop_family ?? '—' }}</td>
                                <td>{{ $item->start_date->format('d/m/Y') }} au {{ ($item->end_date ?? $item->expected_end_date)->format('d/m/Y') }}</td>
                                <td><span class="ac-badge tone-{{ $item->status->tone() }}">{{ $item->status->label() }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div><h3 class="ac-card-title">Compost utilisé</h3><p class="ac-card-sub">Chaque utilisation est liée à un lot validé</p></div>
                </div>
                @if ($compostUses->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:recycle"></iconify-icon>Aucun compost utilisé sur cette campagne.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Lot</th><th>Quantité</th><th>Par</th></tr></thead>
                            <tbody>
                            @foreach ($compostUses as $use)
                                <tr>
                                    <td>{{ $use->movement_date->format('d/m/Y H:i') }}</td>
                                    <td><a href="{{ route('compost.show', [$farm, $use->compost_batch_id]) }}" class="ac-link">{{ $use->compostBatch?->code }}</a></td>
                                    <td><strong>{{ $qty($use->quantity) }} kg</strong></td>
                                    <td>{{ $use->performer?->name }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                <div class="ac-card-head"><h3 class="ac-card-title">Activités</h3></div>
                @if ($activities->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:clipboard-list"></iconify-icon>Aucune activité enregistrée.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Par</th></tr></thead>
                            <tbody>
                            @foreach ($activities as $activity)
                                <tr>
                                    <td>{{ $activity->activity_date->format('d/m/Y') }}</td>
                                    <td><strong>{{ $activity->activity_type }}</strong></td>
                                    <td>{{ $activity->description ? \Illuminate\Support\Str::limit($activity->description, 70) : '—' }}</td>
                                    <td>{{ $activity->performer?->name }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:4">
                <div class="ac-card-head"><h3 class="ac-card-title">Récoltes et productions</h3></div>
                @if ($outputs->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:wheat"></iconify-icon>Aucune production enregistrée.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Produit</th><th>Quantité</th></tr></thead>
                            <tbody>
                            @foreach ($outputs as $output)
                                <tr>
                                    <td>{{ $output->produced_at->format('d/m/Y') }}</td>
                                    <td><strong>{{ $output->product_name }}</strong></td>
                                    <td>{{ $qty($output->quantity) }} {{ $output->unit }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- ===== Colonne latérale ===== --}}
        <div class="ac-stack">

            @can('update', $campaign)
                @if (in_array($status, [\App\Enums\CampaignStatus::Planned, \App\Enums\CampaignStatus::InProgress], true))
                    <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                        <div class="ac-card-head" style="margin-bottom:12px">
                            <h3 class="ac-card-title">Actions</h3>
                            <span class="ac-chip-icon tone-success" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="lucide:settings-2"></iconify-icon></span>
                        </div>

                        <div style="display:grid;gap:10px">
                            @if ($status === \App\Enums\CampaignStatus::Planned)
                                <form method="POST" action="{{ route('campaigns.transition', [$farm, $campaign->id]) }}">
                                    @csrf <input type="hidden" name="status" value="in_progress">
                                    <button type="submit" class="ac-btn ac-btn--primary ac-btn--block"><iconify-icon icon="lucide:play"></iconify-icon> Démarrer la campagne</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('campaigns.transition', [$farm, $campaign->id]) }}">
                                    @csrf <input type="hidden" name="status" value="completed">
                                    <button type="submit" class="ac-btn ac-btn--primary ac-btn--block"><iconify-icon icon="lucide:flag"></iconify-icon> Terminer la campagne</button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('campaigns.transition', [$farm, $campaign->id]) }}"
                                  onsubmit="return confirm('Annuler cette campagne ? Cette action est définitive.')">
                                @csrf <input type="hidden" name="status" value="cancelled">
                                <button type="submit" class="ac-btn ac-btn--ghost ac-btn--block"><iconify-icon icon="lucide:ban"></iconify-icon> Annuler la campagne</button>
                            </form>
                        </div>
                    </section>
                @endif
            @endcan

            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head" style="margin-bottom:0">
                    <div>
                        <h3 class="ac-card-title">Rotation</h3>
                        <p class="ac-card-sub">Selon les règles de l'exploitation</p>
                    </div>
                    <span class="ac-chip-icon tone-info" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="lucide:repeat"></iconify-icon></span>
                </div>

                @if (! $campaign->crop_family)
                    <div class="nx-viol"><iconify-icon icon="lucide:info"></iconify-icon><div><strong>Production animale</strong><span>Aucune rotation à vérifier.</span></div></div>
                @elseif (count($rotation) === 0)
                    <div class="nx-viol is-ok"><iconify-icon icon="lucide:circle-check"></iconify-icon><div><strong>Rotation conforme</strong><span>Aucune règle n'est enfreinte.</span></div></div>
                @else
                    @foreach ($rotation as $violation)
                        <div class="nx-viol {{ $violation['blocking'] ? 'is-blocking' : 'is-warn' }}">
                            <iconify-icon icon="{{ $violation['blocking'] ? 'lucide:octagon-alert' : 'lucide:triangle-alert' }}"></iconify-icon>
                            <div><strong>{{ $violation['blocking'] ? 'Règle bloquante' : 'Avertissement' }}</strong><span>{{ $violation['message'] }}</span></div>
                        </div>
                    @endforeach
                @endif

                @if ($override)
                    <div class="nx-viol is-warn">
                        <iconify-icon icon="lucide:shield-alert"></iconify-icon>
                        <div>
                            <strong>Dérogation accordée</strong>
                            <span>{{ $override->new_values['reason'] ?? '' }} · {{ $override->occurred_at->format('d/m/Y') }}</span>
                        </div>
                    </div>
                @endif
            </section>

            @if ($summary)
                <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                    <span class="nx-eyebrow" style="color:var(--muted)">Résultat financier</span>
                    <div class="ac-kpi-value" style="font-size:2.2rem;margin-top:8px;{{ bccomp($summary['margin'], '0', 2) < 0 ? 'color:var(--danger)' : '' }}">
                        {{ $fmt($summary['margin']) }}<span class="ac-kpi-unit">Ar</span>
                    </div>
                    <div class="ac-fin-row">
                        <div><small>Recettes</small><span style="color:var(--success)">+ {{ $fmt($summary['income']) }}</span></div>
                        <div style="text-align:right"><small>Dépenses</small><span style="color:var(--danger)">− {{ $fmt($summary['expense']) }}</span></div>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>