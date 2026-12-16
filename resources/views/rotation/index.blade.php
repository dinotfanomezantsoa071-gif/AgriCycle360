@php
    $openCreate = old('previous_family') !== null; // le modal se rouvre après une erreur
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Rotation des cultures</h1>
            <p>{{ $farm->name }} · règles de succession des familles</p>
        </div>
    </x-slot>

    <div class="ac-dash">

        <section class="ac-card ac-card-pad ac-rise" style="--i:0">
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Règles configurées</h3>
                    <p class="ac-card-sub">Vérifiées à chaque création de campagne · {{ $rules->where('is_active', true)->count() }} active(s)</p>
                </div>
                @can('manage', [\App\Models\CropRotationRule::class, $farm])
                    <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'create-rule')">
                        <iconify-icon icon="lucide:plus"></iconify-icon> Nouvelle règle
                    </button>
                @endcan
            </div>

            @if ($rules->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:repeat"></iconify-icon>Aucune règle : toute succession de cultures est acceptée.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead><tr><th>Succession</th><th>Intervalle</th><th>Risque</th><th>Effet</th><th>État</th></tr></thead>
                        <tbody>
                        @foreach ($rules as $rule)
                            @php $severity = \App\Enums\RuleSeverity::tryFrom($rule->severity); @endphp
                            <tr style="{{ $rule->is_active ? '' : 'opacity:.5' }}">
                                <td>
                                    <span class="nx-arrow">
                                        {{ $rule->previous_family }}
                                        <iconify-icon icon="lucide:arrow-right"></iconify-icon>
                                        {{ $rule->next_family }}
                                    </span>
                                </td>
                                <td><strong>{{ $rule->minimum_interval_days }}</strong> jours minimum</td>
                                <td><span class="ac-badge tone-{{ $severity?->tone() ?? 'muted' }}">{{ $severity?->label() ?? $rule->severity }}</span></td>
                                <td>
                                    @if ($rule->is_blocking)
                                        <span class="ac-badge tone-danger"><iconify-icon icon="lucide:octagon-alert"></iconify-icon>Bloquante</span>
                                    @else
                                        <span class="ac-badge tone-warn"><iconify-icon icon="lucide:triangle-alert"></iconify-icon>Avertissement</span>
                                    @endif
                                </td>
                                <td>
                                    @can('manage', [\App\Models\CropRotationRule::class, $farm])
                                        <form method="POST" action="{{ route('rotation.toggle', [$farm, $rule->id]) }}">
                                            @csrf
                                            <button type="submit" class="ac-btn ac-btn--ghost ac-btn--sm">
                                                <iconify-icon icon="{{ $rule->is_active ? 'lucide:pause' : 'lucide:play' }}"></iconify-icon>
                                                {{ $rule->is_active ? 'Désactiver' : 'Activer' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="ac-badge tone-{{ $rule->is_active ? 'success' : 'muted' }}">{{ $rule->is_active ? 'Active' : 'Désactivée' }}</span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="ac-stack">
            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <h3 class="ac-card-title" style="margin-bottom:10px">Comment ça marche</h3>
                <div class="nx-row"><iconify-icon icon="lucide:history" style="font-size:20px"></iconify-icon><div><strong>L'historique compte</strong><small>On compare avec les campagnes précédentes de la même parcelle.</small></div></div>
                <div class="nx-row"><iconify-icon icon="lucide:octagon-alert" style="font-size:20px"></iconify-icon><div><strong>Bloquante</strong><small>La campagne est refusée, sauf dérogation motivée du responsable.</small></div></div>
                <div class="nx-row"><iconify-icon icon="lucide:triangle-alert" style="font-size:20px"></iconify-icon><div><strong>Avertissement</strong><small>La campagne est créée, avec un message de prudence.</small></div></div>
            </section>
        </div>
    </div>

    @can('manage', [\App\Models\CropRotationRule::class, $farm])
        <x-dialog name="create-rule" title="Nouvelle règle de rotation" subtitle="Une règle par succession de familles."
                  icon="lucide:repeat" size="md" :open="$openCreate">
            <form method="POST" action="{{ route('rotation.store', $farm) }}" class="ac-form">
                @csrf
                @include('layouts.partials.form-errors')

                <datalist id="families">
                    @foreach ($families as $family)<option value="{{ $family }}">@endforeach
                </datalist>
                <div>
                    <label class="ac-label" for="previous_family">Famille précédente</label>
                    <input id="previous_family" name="previous_family" type="text" list="families" class="ac-input ac-input--plain" value="{{ old('previous_family') }}" maxlength="100" placeholder="Solanacées" required>
                </div>
                <div>
                    <label class="ac-label" for="next_family">Famille suivante</label>
                    <input id="next_family" name="next_family" type="text" list="families" class="ac-input ac-input--plain" value="{{ old('next_family') }}" maxlength="100" placeholder="Solanacées" required>
                </div>
                <div class="ac-form-grid ac-form-grid--2">
                    <div>
                        <label class="ac-label" for="minimum_interval_days">Intervalle (jours)</label>
                        <input id="minimum_interval_days" name="minimum_interval_days" type="number" min="1" max="3650" class="ac-input ac-input--plain" value="{{ old('minimum_interval_days', 365) }}" required>
                    </div>
                    <div>
                        <label class="ac-label" for="severity">Niveau de risque</label>
                        <select id="severity" name="severity" class="ac-input ac-input--plain" required>
                            @foreach (\App\Enums\RuleSeverity::cases() as $level)
                                <option value="{{ $level->value }}" @selected(old('severity', 'medium') === $level->value)>{{ $level->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="ac-check">
                    <input type="checkbox" name="is_blocking" value="1" @checked(old('is_blocking'))>
                    Bloquer la création (sinon : simple avertissement)
                </label>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-rule')">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:save"></iconify-icon> Ajouter la règle</button>
                </div>
            </form>
        </x-dialog>
    @endcan
</x-app-layout>