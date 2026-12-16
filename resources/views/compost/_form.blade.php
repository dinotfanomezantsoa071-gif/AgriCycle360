@php
    $bare = $bare ?? false;
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $initialRows = old('components', [['material_name' => '', 'quantity' => '', 'unit' => 'kg', 'stock_item_id' => '']]);
    $sec = $bare ? 'md-sec' : 'ac-card ac-card-pad ac-rise';
@endphp

<form method="POST" action="{{ route('compost.store', $farm) }}" class="{{ $bare ? '' : 'ac-stack' }}"
      x-data="{
          sending: false,
          rows: @js($initialRows),
          add() { this.rows.push({ material_name: '', quantity: '', unit: 'kg', stock_item_id: '' }); },
          remove(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
          pick(row, e) { const o = e.target.selectedOptions[0]; if (o && o.value) { row.material_name = o.dataset.name; row.unit = o.dataset.unit; } },
          get total() { return this.rows.reduce((s, r) => s + (parseFloat(String(r.quantity).replace(',', '.')) || 0), 0); }
      }"
      @submit="sending = true">
    @csrf

    @if ($bare) @include('layouts.partials.form-errors') @endif

    <section class="{{ $sec }}">
        @if ($bare)
            <p class="md-sec-title">Informations du lot</p>
        @else
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Informations du lot</h3>
                    <p class="ac-card-sub">Le lot est créé en maturation. Il ne sera utilisable qu'après validation du responsable.</p>
                </div>
                <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:flask-conical"></iconify-icon></span>
            </div>
        @endif

        <div class="ac-form-grid ac-form-grid--2">
            <div>
                <label for="code" class="ac-label">Code du lot</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:hash"></iconify-icon>
                    <input id="code" name="code" type="text" class="ac-input" value="{{ old('code', $suggestedCode) }}" required maxlength="50">
                </div>
                <p class="ac-hint">Lettres, chiffres, points et tirets. Unique dans l'exploitation.</p>
            </div>
            <div>
                <label for="produced_quantity" class="ac-label">Quantité de compost attendue (kg)</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:scale"></iconify-icon>
                    <input id="produced_quantity" name="produced_quantity" type="text" inputmode="decimal" class="ac-input"
                           value="{{ old('produced_quantity') }}" placeholder="75" required>
                </div>
                <p class="ac-hint">Elle entrera en stock à la validation du lot.</p>
            </div>
            <div>
                <label for="start_date" class="ac-label">Date de début</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:calendar-plus"></iconify-icon>
                    <input id="start_date" name="start_date" type="date" class="ac-input" value="{{ old('start_date', now()->toDateString()) }}" required>
                </div>
            </div>
            <div>
                <label for="expected_maturity_date" class="ac-label">Date de maturation prévue</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:calendar-check"></iconify-icon>
                    <input id="expected_maturity_date" name="expected_maturity_date" type="date" class="ac-input"
                           value="{{ old('expected_maturity_date', now()->addDays(45)->toDateString()) }}" required>
                </div>
                <p class="ac-hint">À cette date, le lot passera automatiquement à « à contrôler ».</p>
            </div>
        </div>
    </section>

    <section class="{{ $sec }}">
        @if ($bare)
            <p class="md-sec-title">Matières utilisées</p>
        @else
            <div class="ac-card-head">
                <div>
                    <h3 class="ac-card-title">Matières utilisées</h3>
                    <p class="ac-card-sub">Une matière prise dans le stock est consommée automatiquement et tracée.</p>
                </div>
                <span class="ac-chip-icon tone-info"><iconify-icon icon="lucide:layers"></iconify-icon></span>
            </div>
        @endif

        <template x-for="(row, i) in rows" :key="i">
            <div class="ac-row">
                <div>
                    <label class="ac-label">Matière</label>
                    <input type="text" class="ac-input ac-input--plain" :name="'components[' + i + '][material_name]'"
                           x-model="row.material_name" placeholder="Fumier, feuilles, résidus..." required maxlength="120">
                </div>
                <div>
                    <label class="ac-label">Quantité</label>
                    <input type="text" inputmode="decimal" class="ac-input ac-input--plain" :name="'components[' + i + '][quantity]'"
                           x-model="row.quantity" placeholder="40" required>
                </div>
                <div>
                    <label class="ac-label">Unité</label>
                    <input type="text" class="ac-input ac-input--plain" :name="'components[' + i + '][unit]'"
                           x-model="row.unit" :readonly="row.stock_item_id !== '' && row.stock_item_id !== null" required maxlength="20">
                </div>
                <div>
                    <label class="ac-label">Prélever dans le stock</label>
                    <select class="ac-input ac-input--plain" :name="'components[' + i + '][stock_item_id]'" x-model="row.stock_item_id" @change="pick(row, $event)">
                        <option value="">Aucun (matière non suivie)</option>
                        @foreach ($sources as $source)
                            <option value="{{ $source->id }}" data-name="{{ $source->name }}" data-unit="{{ $source->unit }}">
                                {{ $source->name }} ({{ $qty($source->current_quantity) }} {{ $source->unit }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="ac-btn ac-btn--ghost ac-btn--icon" @click="remove(i)" :disabled="rows.length === 1" aria-label="Retirer cette matière">
                    <iconify-icon icon="lucide:trash-2"></iconify-icon>
                </button>
            </div>
        </template>

        <div class="ac-total">
            <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm" @click="add()">
                <iconify-icon icon="lucide:plus"></iconify-icon> Ajouter une matière
            </button>
            <span>Total des matières : <span x-text="total.toLocaleString('fr-FR', { maximumFractionDigits: 3 })"></span> kg</span>
        </div>

        @if ($sources->isEmpty())
            <p class="ac-hint" style="margin-top:12px">Aucun déchet organique n'est enregistré dans le stock : les matières seront simplement listées.</p>
        @endif
    </section>

    <div class="{{ $bare ? 'md-foot' : '' }}" style="{{ $bare ? '' : 'display:flex;flex-wrap:wrap;gap:12px;justify-content:flex-end' }}">
        @if ($bare)
            <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'create-batch')">Annuler</button>
        @else
            <a href="{{ route('compost.index', $farm) }}" class="ac-btn ac-btn--ghost">Annuler</a>
        @endif
        <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending">
            <iconify-icon icon="lucide:check"></iconify-icon> Créer le lot
        </button>
    </div>
</form>