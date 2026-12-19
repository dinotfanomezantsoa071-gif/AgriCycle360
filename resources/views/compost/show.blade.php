@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $dash = fn ($v, $suffix = '') => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . $suffix;

    $status = $batch->status;
    $isMature = $batch->isMature();
    $stocked = in_array($status, [\App\Enums\CompostStatus::Approved, \App\Enums\CompostStatus::Depleted], true);
    $hasChecks = $batch->checks->isNotEmpty();
    $checks = $batch->checks->sortByDesc('checked_at');
    $latestCheck = $checks->first();
    $mlResult = session('ml_result');

    $stepIndex = match ($status) {
        \App\Enums\CompostStatus::Preparing => 0,
        \App\Enums\CompostStatus::Maturing => 1,
        \App\Enums\CompostStatus::ToCheck, \App\Enums\CompostStatus::Rejected => 2,
        \App\Enums\CompostStatus::Approved => 4,
        \App\Enums\CompostStatus::Depleted => 5,
    };
    $steps = [
        ['Création', 'lucide:flask-conical'],
        ['Maturation', 'lucide:hourglass'],
        ['Contrôle', 'lucide:clipboard-check'],
        ['Validation', 'lucide:badge-check'],
        ['Utilisation', 'lucide:sprout'],
    ];

    $details = [
        ['Quantité produite', $qty($batch->produced_quantity) . ' kg'],
        ['Disponible en stock', $stocked ? $qty($batch->stockItem->current_quantity) . ' kg' : 'Après validation'],
        ['Début', $batch->start_date->format('d/m/Y')],
        ['Maturité prévue', $batch->expected_maturity_date->format('d/m/Y')],
        ['Créé par', $batch->creator?->name ?? '—'],
        ['Validé par', $batch->approver ? $batch->approver->name . ' le ' . $batch->approved_at->format('d/m/Y') : '—'],
    ];
@endphp

 <x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Lot {{ $batch->code }}</h1>
            <p><a href="{{ route('compost.index', $farm) }}" class="ac-link">Lots de compost</a> / {{ $batch->code }}</p>
        </div>
    </x-slot>

    <div class="ac-dash">

        {{-- ===== Colonne principale ===== --}}
        <div class="ac-stack">

            <section class="ac-card ac-card-pad ac-rise" style="--i:0">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Cycle de vie</h3>
                        <p class="ac-card-sub">De la fabrication à l'utilisation sur une parcelle</p>
                    </div>
                    <span class="ac-badge tone-{{ $status->tone() }}">
                        <iconify-icon icon="{{ $status->icon() }}"></iconify-icon>{{ $status->label() }}
                    </span>
                </div>

                <div class="ac-stepper">
                    @foreach ($steps as $i => [$label, $icon])
                        @php
                            $cls = $i < $stepIndex ? 'is-done'
                                : ($i === $stepIndex ? ($status === \App\Enums\CompostStatus::Rejected ? 'is-stop' : 'is-current') : '');
                        @endphp
                        <div class="ac-stepper-item {{ $cls }}">
                            <span class="dot"><iconify-icon icon="{{ $i < $stepIndex ? 'lucide:check' : $icon }}"></iconify-icon></span>
                            {{ $label }}
                        </div>
                    @endforeach
                </div>

                <div class="ac-detail-grid">
                    @foreach ($details as [$label, $value])
                        <div class="ac-detail"><small>{{ $label }}</small><strong>{{ $value }}</strong></div>
                    @endforeach
                </div>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Matières utilisées</h3>
                        <p class="ac-card-sub">Composition du lot</p>
                    </div>
                </div>
                @if ($batch->components->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:layers"></iconify-icon>Aucune matière enregistrée.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Matière</th><th>Quantité</th><th>Origine</th></tr></thead>
                            <tbody>
                            @foreach ($batch->components as $component)
                                <tr>
                                    <td><strong>{{ $component->material_name }}</strong></td>
                                    <td>{{ $qty($component->quantity) }} {{ $component->unit }}</td>
                                    <td>
                                        @if ($component->stock_item_id)
                                            <span class="ac-badge tone-info"><iconify-icon icon="lucide:package"></iconify-icon>Prélevé en stock</span>
                                        @else
                                            <span class="ac-badge tone-muted">Hors stock</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Contrôles</h3>
                        <p class="ac-card-sub">Mesures relevées sur le lot (utilisées par Dinot Machine)</p>
                    </div>
                </div>
                @if ($checks->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:clipboard-check"></iconify-icon>Aucun contrôle enregistré pour le moment.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Résultat</th><th>Température</th><th>Humidité</th><th>pH</th><th>Par</th><th>Observation</th></tr></thead>
                            <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td>{{ $check->checked_at->format('d/m/Y H:i') }}</td>
                                    <td>
                                        <span class="ac-badge tone-{{ $check->result->tone() }}">
                                            <iconify-icon icon="{{ $check->result->icon() }}"></iconify-icon>{{ $check->result->label() }}
                                        </span>
                                    </td>
                                    <td>{{ $dash($check->temperature_c, ' °C') }}</td>
                                    <td>{{ $dash($check->humidity_pct, ' %') }}</td>
                                    <td>{{ $dash($check->ph) }}</td>
                                    <td>{{ $check->checker?->name }}</td>
                                    <td>{{ $check->observation ? \Illuminate\Support\Str::limit($check->observation, 60) : '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Mouvements de stock</h3>
                        <p class="ac-card-sub">Chaque entrée et sortie est tracée</p>
                    </div>
                </div>
                @if ($movements->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:package"></iconify-icon>Aucun mouvement : le stock apparaît après la validation.</div>
                @else
                    <div class="ac-table-wrap">
                        <table class="ac-table">
                            <thead><tr><th>Date</th><th>Type</th><th>Quantité</th><th>Campagne</th><th>Par</th></tr></thead>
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
                                    <td><strong>{{ $isIn ? '+' : '−' }} {{ $qty($movement->quantity) }} kg</strong></td>
                                    <td>{{ $movement->campaign?->name ?? '—' }}</td>
                                    <td>{{ $movement->performer?->name }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- ===== Colonne des actions ===== --}}
        <div class="ac-stack">

            {{-- Prochaine étape --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <div class="ac-card-head" style="margin-bottom:10px">
                    <h3 class="ac-card-title">Prochaine étape</h3>
                    <span class="ac-chip-icon tone-{{ $status->tone() }}" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="{{ $status->icon() }}"></iconify-icon></span>
                </div>

                @if ($status === \App\Enums\CompostStatus::Maturing && ! $isMature)
                    <p class="ac-card-sub">Maturation en cours. Date prévue : <strong>{{ $batch->expected_maturity_date->format('d/m/Y') }}</strong> ({{ $batch->expected_maturity_date->diffForHumans() }}). Le lot passera tout seul à « à contrôler ».</p>
                @elseif ($status === \App\Enums\CompostStatus::Maturing)
                    <p class="ac-card-sub">La date de maturation est atteinte. Le contrôle quotidien (06:00) va passer le lot à « à contrôler ». Vous pouvez aussi le faire maintenant.</p>
                    @can('recordCheck', $batch)
                        <form method="POST" action="{{ route('compost.to-check', [$farm, $batch->id]) }}" style="margin-top:14px">
                            @csrf
                            <button type="submit" class="ac-btn ac-btn--ghost ac-btn--block">
                                <iconify-icon icon="lucide:clipboard-check"></iconify-icon> Passer le lot à contrôler
                            </button>
                        </form>
                    @endcan
                @elseif ($status === \App\Enums\CompostStatus::ToCheck)
                    <p class="ac-card-sub">La maturation est terminée. Enregistrez les mesures, puis le responsable examine le lot et décide.</p>
                @elseif ($status === \App\Enums\CompostStatus::Approved)
                    <p class="ac-card-sub">Le lot est validé. Il peut être utilisé sur une campagne tant qu'il reste du stock.</p>
                @elseif ($status === \App\Enums\CompostStatus::Rejected)
                    <p class="ac-card-sub">Ce lot a été refusé définitivement. Il ne peut plus être utilisé.</p>
                @elseif ($status === \App\Enums\CompostStatus::Depleted)
                    <p class="ac-card-sub">Ce lot est épuisé : tout le compost a été utilisé.</p>
                @else
                    <p class="ac-card-sub">Lot en préparation.</p>
                @endif
            </section>

            {{-- Prédictions Dinot Machine adaptées au lot --}}
            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Dinot Machine</h3>
                        <p class="ac-card-sub">Analyse de qualité et maturation pour ce lot</p>
                    </div>
                    <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:brain-circuit"></iconify-icon></span>
                </div>

                @if ($mlResult)
                    <div class="ac-alert ac-alert--success">
                        <strong>Résultat : {{ is_array($mlResult['prediction'] ?? null) ? json_encode($mlResult['prediction']) : ($mlResult['prediction'] ?? '—') }}</strong>
                        @if (!empty($mlResult['probabilities']))
                            <small>{{ collect($mlResult['probabilities'])->map(fn ($v, $k) => $k.'='.round($v * 100, 1).'%' )->implode(' · ') }}</small>
                        @endif
                    </div>
                @endif

                <div class="ac-form-grid ac-form-grid--2">
                    <form method="POST" action="{{ route('ml.compost', $farm) }}" class="ac-form">
                        @csrf
                        <input name="temperature_c" type="hidden" value="{{ $latestCheck?->temperature_c ?? '' }}">
                        <input name="humidity_pct" type="hidden" value="{{ $latestCheck?->humidity_pct ?? '' }}">
                        <input name="ph" type="hidden" value="{{ $latestCheck?->ph ?? '' }}">
                        <input name="duration_days" type="hidden" value="{{ max(1, (int) $batch->start_date->diffInDays(now())) }}">
                        <input name="material_type" type="hidden" value="mixed">
                        <button type="submit" class="ac-btn ac-btn--primary ac-btn--block" @disabled(! $latestCheck)>
                            <iconify-icon icon="lucide:brain-circuit"></iconify-icon> Prédire la qualité
                        </button>
                        @unless ($latestCheck)<p class="ac-hint">Enregistrez d'abord un contrôle.</p>@endunless
                    </form>

                    <form method="POST" action="{{ route('ml.maturation', $farm) }}" class="ac-form">
                        @csrf
                        <input name="temperature_c" type="hidden" value="{{ $latestCheck?->temperature_c ?? '' }}">
                        <input name="humidity_pct" type="hidden" value="{{ $latestCheck?->humidity_pct ?? '' }}">
                        <input name="ph" type="hidden" value="{{ $latestCheck?->ph ?? '' }}">
                        <input name="material_type" type="hidden" value="mixed">
                        <button type="submit" class="ac-btn ac-btn--ghost ac-btn--block" @disabled(! $latestCheck)>
                            <iconify-icon icon="lucide:hourglass"></iconify-icon> Estimer la maturation
                        </button>
                        @unless ($latestCheck)<p class="ac-hint">Enregistrez d'abord un contrôle.</p>@endunless
                    </form>
                </div>
            </section>

            {{-- Enregistrer un contrôle --}}
            @if (in_array($status, [\App\Enums\CompostStatus::Maturing, \App\Enums\CompostStatus::ToCheck], true))
                @can('recordCheck', $batch)
                    <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                        <div class="ac-card-head">
                            <div>
                                <h3 class="ac-card-title">Enregistrer un contrôle</h3>
                                <p class="ac-card-sub">Mesures et observation</p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('compost.checks.store', [$farm, $batch->id]) }}" class="ac-form">
                            @csrf
                            <div class="ac-form-grid ac-form-grid--2">
                                <div>
                                    <label class="ac-label" for="temperature_c">Température (°C)</label>
                                    <input id="temperature_c" name="temperature_c" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('temperature_c') }}" placeholder="30">
                                </div>
                                <div>
                                    <label class="ac-label" for="humidity_pct">Humidité (%)</label>
                                    <input id="humidity_pct" name="humidity_pct" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('humidity_pct') }}" placeholder="45">
                                </div>
                                <div>
                                    <label class="ac-label" for="ph">pH</label>
                                    <input id="ph" name="ph" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('ph') }}" placeholder="7,1">
                                </div>
                                <div>
                                    <label class="ac-label" for="result">Résultat</label>
                                    <select id="result" name="result" class="ac-input ac-input--plain" required>
                                        @foreach (\App\Enums\CheckResult::cases() as $result)
                                            <option value="{{ $result->value }}" @selected(old('result') === $result->value)>{{ $result->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="ac-label" for="checked_at">Date du contrôle</label>
                                <input id="checked_at" name="checked_at" type="datetime-local" class="ac-input ac-input--plain" value="{{ old('checked_at', now()->format('Y-m-d\TH:i')) }}">
                            </div>
                            <div>
                                <label class="ac-label" for="observation">Observation</label>
                                <textarea id="observation" name="observation" class="ac-input" placeholder="Aspect, odeur, texture...">{{ old('observation') }}</textarea>
                            </div>
                            <button type="submit" class="ac-btn ac-btn--primary ac-btn--block">
                                <iconify-icon icon="lucide:save"></iconify-icon> Enregistrer le contrôle
                            </button>
                        </form>
                    </section>
                @endcan
            @endif

            {{-- Décision du responsable --}}
            @if ($status === \App\Enums\CompostStatus::ToCheck)
                <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                    <div class="ac-card-head">
                        <div>
                            <h3 class="ac-card-title">Décision</h3>
                            <p class="ac-card-sub">Réservée au responsable de l'exploitation</p>
                        </div>
                        <span class="ac-chip-icon tone-warn"><iconify-icon icon="lucide:shield-check"></iconify-icon></span>
                    </div>

                    @can('approve', $batch)
                        @unless ($hasChecks)
                            <div class="ac-alert">
                                <span class="ac-chip-icon tone-warn"><iconify-icon icon="lucide:triangle-alert"></iconify-icon></span>
                                <div><strong>Aucun contrôle</strong><small>Un contrôle doit être enregistré avant la validation.</small></div>
                            </div>
                        @endunless

                        <form method="POST" action="{{ route('compost.approve', [$farm, $batch->id]) }}">
                            @csrf
                            <button type="submit" class="ac-btn ac-btn--primary ac-btn--block" @disabled(! $hasChecks)>
                                <iconify-icon icon="lucide:badge-check"></iconify-icon> Valider le lot
                            </button>
                        </form>

                        <form method="POST" action="{{ route('compost.reject', [$farm, $batch->id]) }}" class="ac-form" style="margin-top:18px;padding-top:18px;border-top:1px solid var(--border)">
                            @csrf
                            <div>
                                <label class="ac-label" for="new_maturity_date">Poursuivre la maturation jusqu'au (facultatif)</label>
                                <input id="new_maturity_date" name="new_maturity_date" type="date" class="ac-input ac-input--plain" value="{{ old('new_maturity_date') }}" min="{{ now()->addDay()->toDateString() }}">
                                <p class="ac-hint">Laissez vide pour refuser définitivement ce lot.</p>
                            </div>
                            <button type="submit" class="ac-btn ac-btn--danger ac-btn--block">
                                <iconify-icon icon="lucide:circle-x"></iconify-icon> Refuser le lot
                            </button>
                        </form>
                    @else
                        <div class="ac-alert">
                            <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:lock"></iconify-icon></span>
                            <div><strong>En attente du responsable</strong><small>Seul le responsable peut accepter ou refuser ce lot.</small></div>
                        </div>
                    @endcan
                </section>
            @endif

            {{-- Utiliser le compost --}}
            @if ($status === \App\Enums\CompostStatus::Approved)
                @can('useCompost', $batch)
                    <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                        <div class="ac-card-head">
                            <div>
                                <h3 class="ac-card-title">Utiliser le compost</h3>
                                <p class="ac-card-sub">Disponible : <strong>{{ $qty($batch->stockItem->current_quantity) }} kg</strong></p>
                            </div>
                            <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:sprout"></iconify-icon></span>
                        </div>

                        @unless ($isMature)
                            <div class="ac-alert">
                                <span class="ac-chip-icon tone-warn"><iconify-icon icon="lucide:hourglass"></iconify-icon></span>
                                <div><strong>Maturité non atteinte</strong><small>Utilisation possible à partir du {{ $batch->expected_maturity_date->format('d/m/Y') }}.</small></div>
                            </div>
                        @endunless

                        @if ($campaigns->isEmpty())
                            <div class="ac-empty"><iconify-icon icon="lucide:sprout"></iconify-icon>Aucune campagne ouverte : créez-en une d'abord.</div>
                        @else
                            <form method="POST" action="{{ route('compost.use', [$farm, $batch->id]) }}" class="ac-form">
                                @csrf
                                <div>
                                    <label class="ac-label" for="campaign_id">Campagne</label>
                                    <select id="campaign_id" name="campaign_id" class="ac-input ac-input--plain" required>
                                        <option value="">Choisir une campagne</option>
                                        @foreach ($campaigns as $campaign)
                                            <option value="{{ $campaign->id }}" @selected((string) old('campaign_id') === (string) $campaign->id)>
                                                {{ $campaign->name }} ({{ $campaign->productionUnit->code }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="ac-label" for="quantity">Quantité (kg)</label>
                                    <input id="quantity" name="quantity" type="text" inputmode="decimal" class="ac-input ac-input--plain" value="{{ old('quantity') }}" placeholder="20" required>
                                </div>
                                <div>
                                    <label class="ac-label" for="notes">Remarque</label>
                                    <input id="notes" name="notes" type="text" class="ac-input ac-input--plain" value="{{ old('notes') }}" placeholder="Fertilisation des tomates" maxlength="500">
                                </div>
                                <button type="submit" class="ac-btn ac-btn--primary ac-btn--block" @disabled(! $isMature)>
                                    <iconify-icon icon="lucide:sprout"></iconify-icon> Utiliser le compost
                                </button>
                            </form>
                        @endif
                    </section>
                @endcan
            @endif
        </div>
    </div>
</x-app-layout>