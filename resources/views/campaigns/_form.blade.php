@php
    $bare = $bare ?? false;
    $sec = $bare ? 'md-sec' : 'ac-card ac-card-pad ac-rise';
    $state = [
        'url' => route('campaigns.rotation-check', $farm),
        'unit' => (string) old('production_unit_id', ''),
        'family' => (string) old('crop_family', ''),
        'start' => (string) old('start_date', now()->toDateString()),
        'needsOverride' => (bool) (session('needs_override') || old('override_reason')),
    ];
@endphp

@if ($units->isEmpty())
    <div class="ac-empty"><iconify-icon icon="lucide:warehouse"></iconify-icon>Aucune unité de production active : créez-en une avant de lancer une campagne.</div>
@else
<form method="POST" action="{{ route('campaigns.store', $farm) }}" class="{{ $bare ? '' : 'ac-stack' }}" x-data="campaignForm(@js($state))" @submit="sending = true">
    @csrf

    @if ($bare) @include('layouts.partials.form-errors') @endif

    <section class="{{ $sec }}">
        @if ($bare)
            <p class="md-sec-title">Cycle de production</p>
        @else
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Cycle de production</h3>
                    <p class="ac-card-sub">La rotation est vérifiée en direct, avant l'envoi du formulaire.</p>
                </div>
                <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:sprout"></iconify-icon></span>
            </div>
        @endif

        <div class="ac-form-grid ac-form-grid--2">
            <div>
                <label for="production_unit_id" class="ac-label">Unité de production</label>
                <select id="production_unit_id" name="production_unit_id" class="ac-input ac-input--plain" x-model="unit" @change="check()" required>
                    <option value="">Choisir une parcelle ou un poulailler</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}">{{ $unit->code }} · {{ $unit->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="crop_family" class="ac-label">Famille de culture</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:leaf"></iconify-icon>
                    <input id="crop_family" name="crop_family" type="text" class="ac-input" list="families" maxlength="100"
                           x-model="family" @input="check()" placeholder="Solanacées, Brassicacées...">
                </div>
                <datalist id="families">
                    @foreach ($families as $family)<option value="{{ $family }}">@endforeach
                </datalist>
                <p class="ac-hint">Laissez vide pour une production animale : aucune rotation n'est vérifiée.</p>
            </div>
            <div>
                <label for="name" class="ac-label">Nom de la campagne</label>
                <input id="name" name="name" type="text" class="ac-input ac-input--plain" value="{{ old('name') }}" maxlength="150" placeholder="Tomate saison 2027" required>
            </div>
            <div>
                <label for="production_name" class="ac-label">Production</label>
                <input id="production_name" name="production_name" type="text" class="ac-input ac-input--plain" value="{{ old('production_name') }}" maxlength="120" placeholder="Tomate" required>
            </div>
            <div>
                <label for="start_date" class="ac-label">Date de début</label>
                <input id="start_date" name="start_date" type="date" class="ac-input ac-input--plain" x-model="start" @change="check()" required>
            </div>
            <div>
                <label for="expected_end_date" class="ac-label">Date de fin prévue</label>
                <input id="expected_end_date" name="expected_end_date" type="date" class="ac-input ac-input--plain"
                       value="{{ old('expected_end_date', now()->addDays(90)->toDateString()) }}" required>
            </div>
        </div>
    </section>

    {{-- Assistant de rotation : résultat en direct --}}
    <section class="{{ $sec }}">
        @if ($bare)
            <p class="md-sec-title">Assistant de rotation</p>
        @else
            <div class="ac-card-head" style="margin-bottom:0">
                <div>
                    <h3 class="ac-card-title">Assistant de rotation</h3>
                    <p class="ac-card-sub">Applique les règles définies par l'exploitation. Il ne remplace pas un agronome.</p>
                </div>
                <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:repeat"></iconify-icon></span>
            </div>
        @endif

        <p class="ac-hint" x-show="loading">Vérification en cours...</p>

        <template x-for="v in violations" :key="v.rule_id + '-' + v.previous_campaign_id">
            <div class="nx-viol" :class="v.blocking ? 'is-blocking' : 'is-warn'">
                <iconify-icon :icon="v.blocking ? 'lucide:octagon-alert' : 'lucide:triangle-alert'"></iconify-icon>
                <div>
                    <strong x-text="v.blocking ? 'Règle bloquante' : 'Avertissement'"></strong>
                    <span x-text="v.message"></span>
                </div>
            </div>
        </template>

        <div class="nx-viol is-ok" x-show="checked && !loading && violations.length === 0" x-cloak>
            <iconify-icon icon="lucide:circle-check"></iconify-icon>
            <div><strong>Rotation conforme</strong><span>Aucune règle n'est enfreinte pour cette parcelle.</span></div>
        </div>

        <p class="ac-hint" style="margin-top:12px" x-show="!checked && !loading">Choisissez une parcelle, une famille et une date de début pour lancer la vérification.</p>
    </section>

    {{-- Dérogation : visible seulement si une règle bloque --}}
    <section class="{{ $sec }}" x-show="blocking || needsOverride" x-cloak>
        @if ($bare)
            <p class="md-sec-title">Dérogation du responsable</p>
        @else
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Dérogation du responsable</h3>
                    <p class="ac-card-sub">Une règle bloquante ne peut être contournée qu'avec un motif.</p>
                </div>
                <span class="ac-chip-icon tone-warn"><iconify-icon icon="lucide:shield-alert"></iconify-icon></span>
            </div>
        @endif
        <label for="override_reason" class="ac-label">Motif de la dérogation</label>
        <textarea id="override_reason" name="override_reason" class="ac-input" maxlength="500" :required="blocking"
                  placeholder="Ex. sol analysé et traité, aucune maladie détectée">{{ old('override_reason') }}</textarea>
        <p class="ac-hint">Enregistré dans le journal d'audit avec votre nom, la date et la règle concernée.</p>
    </section>

    <div class="{{ $bare ? 'md-foot' : '' }}" style="{{ $bare ? '' : 'display:flex;flex-wrap:wrap;gap:12px;justify-content:flex-end' }}">
        @if ($bare)
            <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-campaign')">Annuler</button>
        @else
            <a href="{{ route('campaigns.index', $farm) }}" class="ac-btn ac-btn--ghost">Annuler</a>
        @endif
        <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending">
            <iconify-icon icon="lucide:check"></iconify-icon> Créer la campagne
        </button>
    </div>
</form>

<script>
    document.addEventListener('alpine:init', function () {
        Alpine.data('campaignForm', function (state) {
            return {
                url: state.url, unit: state.unit, family: state.family, start: state.start,
                needsOverride: state.needsOverride,
                violations: [], blocking: false, loading: false, checked: false, sending: false, timer: null,
                init() { this.check(); },
                check() {
                    var self = this;
                    clearTimeout(this.timer);
                    if (!this.unit || !this.family.trim() || !this.start) {
                        this.violations = []; this.blocking = false; this.checked = false; this.loading = false;
                        return;
                    }
                    this.timer = setTimeout(function () {
                        self.loading = true;
                        var params = new URLSearchParams({ production_unit_id: self.unit, crop_family: self.family.trim(), start_date: self.start });
                        fetch(self.url + '?' + params.toString(), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        })
                            .then(function (r) { return r.ok ? r.json() : null; })
                            .then(function (d) {
                                if (d) { self.violations = d.violations; self.blocking = d.blocking; self.checked = true; }
                            })
                            .catch(function () {})
                            .then(function () { self.loading = false; });
                    }, 350);
                }
            };
        });
    });
</script>
@endif