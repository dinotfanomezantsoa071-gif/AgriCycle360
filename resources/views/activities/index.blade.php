@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $iconMap = collect($catalog)->mapWithKeys(fn ($icon, $label) => [mb_strtolower($label) => $icon]);
    $iconFor = fn ($type) => $iconMap->get(mb_strtolower($type), 'lucide:clipboard-list');
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $openCreate = old('activity_type') !== null; // le modal se rouvre après une erreur
    $now = now()->format('Y-m-d\TH:i');
    $cells = $canSeeCost ? 3 : 2;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Activités</h1>
            <p>{{ $farm->name }} · opérations réalisées sur les campagnes</p>
        </div>
    </x-slot>

    <div class="ac-stack">

        {{-- ===== Indicateurs du filtre actif (les annulées ne comptent pas) ===== --}}
        <section class="nx-ledger l{{ $cells }} ac-rise" style="--i:0">
            <div class="nx-cell">
                <small>Activités</small>
                <strong>{{ $fmt($validCount) }}@if ($annulledCount > 0)<em>dont {{ $annulledCount }} annulée(s) à part</em>@endif</strong>
            </div>
            @if ($canSeeCost)
                <div class="nx-cell">
                    <small>Coût total</small>
                    <strong>{{ $fmt($totalCost) }}<em>Ar</em></strong>
                </div>
            @endif
            <div class="nx-cell">
                <small>Dernière activité</small>
                <strong style="font-size:1.8rem">{{ $latest ? $latest->format('d/m/Y') : '—' }}</strong>
            </div>
        </section>

        {{-- ===== Filtres et action ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            <div class="ac-toolbar">
                <form method="GET" action="{{ route('activities.index', $farm) }}" class="fin-form" style="flex:1">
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
                            @foreach ($allCampaigns as $campaign)
                                <option value="{{ $campaign->id }}" @selected((string) ($filters['campaign_id'] ?? '') === (string) $campaign->id)>{{ $campaign->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ac-label" for="type">Type</label>
                        <select id="type" name="type" class="ac-input ac-input--plain">
                            <option value="">Tous</option>
                            @foreach ($usedTypes as $usedType)
                                <option value="{{ $usedType }}" @selected(($filters['type'] ?? '') === $usedType)>{{ $usedType }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="ac-btn ac-btn--ghost"><iconify-icon icon="lucide:filter"></iconify-icon> Filtrer</button>
                        @if ($hasFilter)
                            <a href="{{ route('activities.index', $farm) }}" class="ac-btn ac-btn--ghost" aria-label="Effacer les filtres"><iconify-icon icon="lucide:x"></iconify-icon></a>
                        @endif
                    </div>
                </form>

                <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-activity')">
                    <iconify-icon icon="lucide:plus"></iconify-icon> Nouvelle activité
                </button>
            </div>

            @error('to') <p class="ac-error">{{ $message }}</p> @enderror
        </section>

        {{-- ===== Liste ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:2">
            @if ($activities->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:clipboard-list"></iconify-icon>Aucune activité ne correspond à ces filtres.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead>
                            <tr>
                                <th>Date</th><th>Activité</th><th>Campagne</th><th>Par</th>
                                @if ($canSeeCost)<th style="text-align:right">Coût</th>@endif
                                @if ($canAnnul)<th></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($activities as $activity)
                            @php $annulled = $activity->annulled_at !== null; @endphp
                            <tr class="{{ $annulled ? 'entry-annulled' : '' }}">
                                <td style="white-space:nowrap">
                                    {{ $activity->activity_date->format('d/m/Y') }}
                                    <small class="ac-muted" style="display:block">{{ $activity->activity_date->format('H:i') }}</small>
                                </td>
                                <td>
                                    <div class="ac-cell">
                                        <span class="ac-chip-icon tone-{{ $annulled ? 'muted' : 'success' }}" style="width:36px;height:36px;font-size:18px;border-radius:10px">
                                            <iconify-icon icon="{{ $annulled ? 'lucide:undo-2' : $iconFor($activity->activity_type) }}"></iconify-icon>
                                        </span>
                                        <div>
                                            <strong>{{ $activity->activity_type }}</strong>
                                            @if ($activity->description)<small>{{ \Illuminate\Support\Str::limit($activity->description, 70) }}</small>@endif
                                            @if ($annulled)
                                                <span class="fin-note">Annulée le {{ $activity->annulled_at->format('d/m/Y') }} par {{ $activity->annuller?->name }} : {{ $activity->annul_reason }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($activity->campaign)
                                        <a href="{{ route('campaigns.show', [$farm, $activity->campaign_id]) }}" class="ac-link">{{ $activity->campaign->name }}</a>
                                    @else
                                        <span class="ac-muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $activity->performer?->name }}</td>
                                @if ($canSeeCost)
                                    <td style="text-align:right">
                                        <span class="fin-amount">{{ (float) $activity->cost > 0 ? $fmt($activity->cost) . ' Ar' : '—' }}</span>
                                    </td>
                                @endif
                                @if ($canAnnul)
                                    <td style="text-align:right;min-width:128px">
                                        @if ($annulled)
                                            <span class="ac-badge tone-muted"><iconify-icon icon="lucide:undo-2"></iconify-icon>Annulée</span>
                                        @else
                                            <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm"
                                                    @click="$dispatch('open-annul', { id: {{ $activity->id }}, label: @js($activity->activity_type . ' · ' . $activity->activity_date->format('d/m/Y')) })">
                                                <iconify-icon icon="lucide:undo-2"></iconify-icon> Annuler
                                            </button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($activities->hasPages())
                    <div class="ac-pager">
                        <span class="ac-muted">Page {{ $activities->currentPage() }} sur {{ $activities->lastPage() }}</span>
                        <div style="display:flex;gap:8px">
                            <a href="{{ $activities->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $activities->onFirstPage() ? 'is-disabled' : '' }}">
                                <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                            </a>
                            <a href="{{ $activities->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $activities->hasMorePages() ? '' : 'is-disabled' }}">
                                Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                            </a>
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>

    {{-- ===== Modal : nouvelle activité ===== --}}
    <x-dialog name="create-activity" title="Nouvelle activité" subtitle="Enregistrez une opération réalisée sur une campagne."
              icon="lucide:clipboard-list" size="md" :open="$openCreate">
        @if ($openCampaigns->isEmpty())
            <div class="ac-empty"><iconify-icon icon="lucide:sprout"></iconify-icon>Aucune campagne ouverte : créez d'abord une campagne.</div>
        @else
            <form method="POST" action="{{ route('activities.store', $farm) }}" class="ac-form" x-data="{ sending: false }" @submit="sending = true">
                @csrf
                @include('layouts.partials.form-errors')

                <div>
                    <label class="ac-label" for="act_campaign">Campagne</label>
                    <select id="act_campaign" name="campaign_id" class="ac-input ac-input--plain" required>
                        <option value="">Choisir une campagne</option>
                        @foreach ($openCampaigns as $campaign)
                            <option value="{{ $campaign->id }}" @selected((string) old('campaign_id') === (string) $campaign->id)>{{ $campaign->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ac-form-grid ac-form-grid--2">
                    <div>
                        <label class="ac-label" for="activity_type">Type d'activité</label>
                        <input id="activity_type" name="activity_type" type="text" list="activity-types" class="ac-input ac-input--plain" value="{{ old('activity_type') }}" maxlength="80" placeholder="Irrigation" required>
                        <datalist id="activity-types">
                            @foreach ($typeSuggestions as $suggestion)<option value="{{ $suggestion }}">@endforeach
                        </datalist>
                    </div>
                    <div>
                        <label class="ac-label" for="activity_date">Date et heure</label>
                        <input id="activity_date" name="activity_date" type="datetime-local" class="ac-input ac-input--plain" value="{{ old('activity_date', $now) }}" max="{{ $now }}" required>
                    </div>
                </div>

                <div>
                    <label class="ac-label" for="description">Description</label>
                    <textarea id="description" name="description" class="ac-input" maxlength="1000" placeholder="Ce qui a été fait, produit utilisé, observation...">{{ old('description') }}</textarea>
                </div>

                @if ($canSeeCost)
                    <div>
                        <label class="ac-label" for="cost">Coût (Ar)</label>
                        <input id="cost" name="cost" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('cost') }}" placeholder="0">
                        <p class="ac-hint">Facultatif. Cette donnée financière n'est visible que du responsable.</p>
                    </div>
                @endif

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-activity')">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:save"></iconify-icon> Enregistrer</button>
                </div>
            </form>
        @endif
    </x-dialog>

    {{-- ===== Modal : annuler une activité (responsable) ===== --}}
    @if ($canAnnul)
        <x-dialog name="annul-activity" title="Annuler l'activité" subtitle="Elle reste dans l'historique mais ne compte plus dans les totaux."
                  icon="lucide:undo-2" size="md">
            <div x-data="{ id: null, label: '', sending: false }"
                 x-on:open-annul.window="id = $event.detail.id; label = $event.detail.label; sending = false; $dispatch('open-dialog', 'annul-activity')">
                <form method="POST" class="ac-form" :action="id ? @js(url('/farms/' . $farm->id . '/activities')) + '/' + id + '/annul' : '#'" @submit="sending = true">
                    @csrf

                    <div class="nx-viol" style="margin-top:0">
                        <iconify-icon icon="lucide:info"></iconify-icon>
                        <div><strong x-text="label"></strong><span>Cette saisie ne sera pas supprimée : elle sera barrée, avec votre motif.</span></div>
                    </div>

                    <div>
                        <label class="ac-label" for="annul_activity_reason">Motif de l'annulation</label>
                        <textarea id="annul_activity_reason" name="reason" class="ac-input" maxlength="300" required placeholder="Ex. doublon de saisie, mauvaise campagne"></textarea>
                        <p class="ac-hint">Le motif est conservé dans le journal d'audit avec votre nom et la date.</p>
                    </div>

                    <div class="md-foot">
                        <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'annul-activity')">Retour</button>
                        <button type="submit" class="ac-btn ac-btn--danger" :disabled="sending"><iconify-icon icon="lucide:undo-2"></iconify-icon> Annuler l'activité</button>
                    </div>
                </form>
            </div>
        </x-dialog>
    @endif
</x-app-layout>