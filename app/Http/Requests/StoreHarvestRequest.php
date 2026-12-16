<?php

namespace App\Http\Requests;

use App\Models\ProductionOutput;
use Illuminate\Validation\Rule;

class StoreHarvestRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', [ProductionOutput::class, $this->route('farm')]);
    }

    protected function prepareForValidation(): void
    {
        $quantity = $this->input('quantity');

        // "1 250,5" devient "1250.5"
        $this->merge([
            'quantity' => is_string($quantity) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($quantity)) : $quantity,
        ]);
    }

    public function rules(): array
    {
        return [
            // La campagne doit appartenir à CETTE exploitation (RM10)
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('farm_id', $this->route('farm')->id)],
            'product_name' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'unit' => ['required', 'string', 'max:20'],
            'produced_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'quantity.decimal' => 'La quantité accepte au maximum 3 décimales.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'campaign_id' => 'campagne',
            'product_name' => 'produit',
            'quantity' => 'quantité',
            'unit' => 'unité',
            'produced_at' => 'date',
        ];
    }
}
