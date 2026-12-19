@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $openCreate = old('product_name') !== null; // le modal se rouvre après une erreur
    $today = now()->toDateString();
    $names = $openCampaigns->pluck('production_name', 'id')->all();
    $mlResult = session('ml_result');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Récoltes</h1>
            <p>{{ $farm->name }} · productions enregistrées par campagne</p>
        </div>
    </x-slot>

    <div class="ac-stack">

        {{-- ===== Indicateurs du filtre actif (les annulées ne comptent pas) ===== --}}
        <section class="nx-ledger l3 ac-rise" style="--i:0">
            <div class="nx-cell">
                <small>Saisies</small>
                <strong>{{ $fmt($validCount) }}@if ($annulledCount > 0)<em>dont {{ $annulledCount }} annulée(s) à part</em>@endif</strong>
            </div>
            <div class="nx-cell">
                <small>Produits suivis</small>
                <strong>{{ $fmt($totals->count()) }}</strong>
            </div>
            <div class="nx-cell">
                <small>Dernière récolte</small>
                <strong style="font-size:1.8rem">{{ $latest ? $latest->format('d/m/Y') : '—' }}</strong>
            </div>
        </section>

        {{-- ===== Filtres et action ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:1">
            <div class="ac-toolbar">
                <form method="GET" action="{{ route('harvests.index', $farm) }}" class="fin-form" style="flex:1">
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
                        <label class="ac-label" for="product">Produit</label>
                        <select id="product" name="product" class="ac-input ac-input--plain">
                            <option value="">Tous</option>
                            @foreach ($usedProducts as $usedProduct)
                                <option value="{{ $usedProduct }}" @selected(($filters['product'] ?? '') === $usedProduct)>{{ $usedProduct }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="ac-btn ac-btn--ghost"><iconify-icon icon="lucide:filter"></iconify-icon> Filtrer</button>
                        @if ($hasFilter)
                            <a href="{{ route('harvests.index', $farm) }}" class="ac-btn ac-btn--ghost" aria-label="Effacer les filtres"><iconify-icon icon="lucide:x"></iconify-icon></a>
                        @endif
                    </div>
                </form>

                <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-harvest')">
                    <iconify-icon icon="lucide:plus"></iconify-icon> Nouvelle récolte
                </button>
            </div>

            @error('to') <p class="ac-error">{{ $message }}</p> @enderror
        </section>

        <div class="ac-dash">

            {{-- ===== Liste des récoltes ===== --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Récoltes enregistrées</h3>
                        <p class="ac-card-sub">Les plus récentes d'abord</p>
                    </div>
                    <span class="ac-badge tone-info">{{ $outputs->total() }}</span>
                </div>

                @if ($outputs->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:wheat"></iconify-icon>Aucune récolte ne correspond à ces filtres.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead>
                                <tr>
                                    <th>Date</th><th>Produit</th><th>Quantité</th><th>Campagne</th><th>Par</th>
                                    @if ($canAnnul)<th></th>@endif
                                </tr>
                            </thead>
                            <tbody>
                            @foreach ($outputs as $output)
                                @php $annulled = $output->annulled_at !== null; @endphp
                                <tr class="{{ $annulled ? 'entry-annulled' : '' }}">
                                    <td style="white-space:nowrap">{{ $output->produced_at->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="ac-cell">
                                            <span class="ac-chip-icon tone-{{ $annulled ? 'muted' : 'success' }}" style="width:36px;height:36px;font-size:18px;border-radius:10px">
                                                <iconify-icon icon="{{ $annulled ? 'lucide:undo-2' : 'lucide:wheat' }}"></iconify-icon>
                                            </span>
                                            <div>
                                                <strong>{{ $output->product_name }}</strong>
                                                @if ($annulled)
                                                    <span class="fin-note">Annulée le {{ $output->annulled_at->format('d/m/Y') }} par {{ $output->annuller?->name }} : {{ $output->annul_reason }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td><strong>{{ $qty($output->quantity) }} {{ $output->unit }}</strong></td>
                                    <td>
                                        @if ($output->campaign)
                                            <a href="{{ route('campaigns.show', [$farm, $output->campaign_id]) }}" class="ac-link">{{ $output->campaign->name }}</a>
                                        @else
                                            <span class="ac-muted">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $output->recorder?->name }}</td>
                                    @if ($canAnnul)
                                        <td style="text-align:right;min-width:128px">
                                            @if ($annulled)
                                                <span class="ac-badge tone-muted"><iconify-icon icon="lucide:undo-2"></iconify-icon>Annulée</span>
                                            @else
                                                <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm"
                                                        @click="$dispatch('open-annul', { id: {{ $output->id }}, label: @js($output->product_name . ' · ' . $qty($output->quantity) . ' ' . $output->unit . ' · ' . $output->produced_at->format('d/m/Y')) })">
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

                    @if ($outputs->hasPages())
                        <div class="ac-pager">
                            <span class="ac-muted">Page {{ $outputs->currentPage() }} sur {{ $outputs->lastPage() }}</span>
                            <div style="display:flex;gap:8px">
                                <a href="{{ $outputs->previousPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $outputs->onFirstPage() ? 'is-disabled' : '' }}">
                                    <iconify-icon icon="lucide:arrow-left"></iconify-icon> Précédent
                                </a>
                                <a href="{{ $outputs->nextPageUrl() ?? '#' }}" class="ac-btn ac-btn--ghost ac-btn--sm {{ $outputs->hasMorePages() ? '' : 'is-disabled' }}">
                                    Suivant <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                </a>
                            </div>
                        </div>
                    @endif
                @endif
            </section>

            {{-- ===== Prédiction Dinot Machine ===== --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Dinot Machine</h3>
                        <p class="ac-card-sub">Estimation du rendement agricole</p>
                    </div>
                    <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:wheat"></iconify-icon></span>
                </div>

                @if ($mlResult)
                    <div class="ac-alert ac-alert--success">
                        <strong>Résultat : {{ is_array($mlResult['prediction'] ?? null) ? json_encode($mlResult['prediction']) : ($mlResult['prediction'] ?? '—') }}</strong>
                    </div>
                @endif

                <form method="POST" action="{{ route('ml.yield', $farm) }}" class="ac-form">
                    @csrf
                    <div class="ac-form-grid ac-form-grid--2">
                        <label>Surface (ha)<input name="area_ha" type="number" step="0.01" min="0.0001" class="ac-input ac-input--plain" value="1" required></label>
                        <label>Culture<input name="crop" type="text" class="ac-input ac-input--plain" value="{{ $usedProducts->first() ?? 'tomato' }}" maxlength="100" required></label>
                        <label>Saison<select name="season" class="ac-input ac-input--plain"><option value="dry">Sèche</option><option value="rainy">Pluvieuse</option></select></label>
                        <label>Semences (kg)<input name="seeds_kg" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                        <label>Engrais (kg)<input name="fertilizer_kg" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                        <label>Indice irrigation<input name="irrigation_index" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                    </div>
                    <button type="submit" class="ac-btn ac-btn--primary ac-btn--block"><iconify-icon icon="lucide:brain-circuit"></iconify-icon> Estimer le rendement</button>
                </form>
            </section>

            {{-- ===== Totaux par produit et par unité ===== --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:4">
                <div class="ac-card-head" style="margin-bottom:6px">
                    <div>
                        <h3 class="ac-card-title">Production par produit</h3>
                        <p class="ac-card-sub">Selon les filtres choisis, par unité</p>
                    </div>
                    <span class="ac-chip-icon tone-success" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="lucide:wheat"></iconify-icon></span>
                </div>

                @forelse ($totals as $row)
                    <div class="fin-camp">
                        <strong>{{ $row['product'] }}</strong>
                        <span class="fin-amount">{{ $qty($row['total']) }} {{ $row['unit'] }}</span>
                        <small>{{ $row['entries'] }} {{ $row['entries'] > 1 ? 'saisies' : 'saisie' }}</small>
                    </div>
                @empty
                    <div class="ac-empty"><iconify-icon icon="lucide:wheat"></iconify-icon>Aucune production à totaliser.</div>
                @endforelse
            </section>
        </div>
    </div>

    {{-- ===== Modal : nouvelle récolte ===== --}}
    <x-dialog name="create-harvest" title="Nouvelle récolte" subtitle="Quantité produite sur une campagne."
              icon="lucide:wheat" size="md" :open="$openCreate">
        @if ($openCampaigns->isEmpty())
            <div class="ac-empty"><iconify-icon icon="lucide:sprout"></iconify-icon>Aucune campagne ouverte : créez d'abord une campagne.</div>
        @else
            <form method="POST" action="{{ route('harvests.store', $farm) }}" class="ac-form"
                  x-data="{ sending: false, names: @js($names), cid: @js((string) old('campaign_id', '')), product: @js((string) old('product_name', '')) }"
                  @submit="sending = true">
                @csrf
                @include('layouts.partials.form-errors')

                <div>
                    <label class="ac-label" for="har_campaign">Campagne</label>
                    <select id="har_campaign" name="campaign_id" class="ac-input ac-input--plain" x-model="cid"
                            @change="if (!product && names[cid]) product = names[cid]" required>
                        <option value="">Choisir une campagne</option>
                        @foreach ($openCampaigns as $campaign)
                            <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="ac-label" for="product_name">Produit</label>
                    <input id="product_name" name="product_name" type="text" list="harvest-products" class="ac-input ac-input--plain"
                           x-model="product" maxlength="120" placeholder="Tomates" required>
                    <datalist id="harvest-products">
                        @foreach ($productSuggestions as $suggestion)<option value="{{ $suggestion }}">@endforeach
                    </datalist>
                </div>

                <div class="ac-form-grid ac-form-grid--2">
                    <div>
                        <label class="ac-label" for="quantity">Quantité</label>
                        <input id="quantity" name="quantity" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('quantity') }}" placeholder="150" required>
                    </div>
                    <div>
                        <label class="ac-label" for="unit">Unité</label>
                        <input id="unit" name="unit" type="text" list="harvest-units" class="ac-input ac-input--plain" value="{{ old('unit', 'kg') }}" maxlength="20" required>
                        <datalist id="harvest-units">
                            @foreach ($unitSuggestions as $suggestion)<option value="{{ $suggestion }}">@endforeach
                        </datalist>
                    </div>
                </div>

                <div>
                    <label class="ac-label" for="produced_at">Date de la récolte</label>
                    <input id="produced_at" name="produced_at" type="date" class="ac-input ac-input--plain" value="{{ old('produced_at', $today) }}" max="{{ $today }}" required>
                </div>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-harvest')">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:save"></iconify-icon> Enregistrer</button>
                </div>
            </form>
        @endif
    </x-dialog>

    {{-- ===== Modal : annuler une récolte (responsable) ===== --}}
    @if ($canAnnul)
        <x-dialog name="annul-harvest" title="Annuler la récolte" subtitle="Elle reste dans l'historique mais ne compte plus dans les totaux."
                  icon="lucide:undo-2" size="md">
            <div x-data="{ id: null, label: '', sending: false }"
                 x-on:open-annul.window="id = $event.detail.id; label = $event.detail.label; sending = false; $dispatch('open-dialog', 'annul-harvest')">
                <form method="POST" class="ac-form" :action="id ? @js(url('/farms/' . $farm->id . '/harvests')) + '/' + id + '/annul' : '#'" @submit="sending = true">
                    @csrf

                    <div class="nx-viol" style="margin-top:0">
                        <iconify-icon icon="lucide:info"></iconify-icon>
                        <div><strong x-text="label"></strong><span>Cette saisie ne sera pas supprimée : elle sera barrée, avec votre motif.</span></div>
                    </div>

                    <div>
                        <label class="ac-label" for="annul_harvest_reason">Motif de l'annulation</label>
                        <textarea id="annul_harvest_reason" name="reason" class="ac-input" maxlength="300" required placeholder="Ex. quantité saisie deux fois, mauvaise campagne"></textarea>
                        <p class="ac-hint">Le motif est conservé dans le journal d'audit avec votre nom et la date.</p>
                    </div>

                    <div class="md-foot">
                        <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'annul-harvest')">Retour</button>
                        <button type="submit" class="ac-btn ac-btn--danger" :disabled="sending"><iconify-icon icon="lucide:undo-2"></iconify-icon> Annuler la récolte</button>
                    </div>
                </form>
            </div>
        </x-dialog>
    @endif
</x-app-layout>