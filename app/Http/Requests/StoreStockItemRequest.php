<?php

namespace App\Http\Requests;

use App\Enums\StockCategory;
use App\Models\StockItem;
use Illuminate\Validation\Rule;

class StoreStockItemRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [StockItem::class, $this->route('farm')]);
    }

    protected function prepareForValidation(): void
    {
        $sku = $this->input('sku');

        $this->merge([
            'sku' => is_string($sku) ? trim($sku) : $sku,
            'minimum_threshold' => $this->normalizeDecimal($this->input('minimum_threshold')),
            'initial_quantity' => $this->normalizeDecimal($this->input('initial_quantity')),
        ]);
    }

    public function rules(): array
    {
        $farm = $this->route('farm');

        return [
            // Un code unique PAR exploitation (la même référence peut exister ailleurs)
            'sku' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('stock_items', 'sku')->where('farm_id', $farm->id)],
            'name' => ['required', 'string', 'max:120'],
            // Le compost n'est pas proposé : il se crée avec son lot
            'category' => ['required', Rule::in(array_map(fn (StockCategory $c) => $c->value, StockCategory::manual()))],
            'unit' => ['required', 'string', 'max:20'],
            'minimum_threshold' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,3'],
            'initial_quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,3'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'min' => 'Le champ :attribute ne peut pas être négatif.',
            'in' => 'La valeur choisie pour :attribute est invalide.',
            'sku.unique' => 'Ce code existe déjà dans cette exploitation.',
            'sku.regex' => 'Le code ne peut contenir que des lettres, chiffres, points, tirets et underscores.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'sku' => 'code article',
            'name' => 'nom',
            'category' => 'catégorie',
            'unit' => 'unité',
            'minimum_threshold' => 'seuil minimal',
            'initial_quantity' => 'stock initial',
        ];
    }
}
