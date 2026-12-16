<?php

namespace App\Http\Requests;

use App\Models\CompostBatch;
use App\Models\StockItem;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCompostBatchRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [CompostBatch::class, $this->route('farm')]);
    }

    protected function prepareForValidation(): void
    {
        $components = $this->input('components');
        if (is_array($components)) {
            foreach ($components as $i => $c) {
                if (is_array($c) && isset($c['quantity'])) {
                    $components[$i]['quantity'] = $this->normalizeDecimal($c['quantity']);
                }
            }
        }

        $code = $this->input('code');

        $this->merge([
            'code' => is_string($code) ? trim($code) : $code,
            'produced_quantity' => $this->normalizeDecimal($this->input('produced_quantity')),
            'components' => $components,
        ]);
    }

    public function rules(): array
    {
        $farm = $this->route('farm');

        return [
            // 50 caractères max : le code sert aussi à fabriquer le SKU (60 caractères en base)
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'start_date' => ['required', 'date'],
            'expected_maturity_date' => ['required', 'date', 'after_or_equal:start_date'],
            'produced_quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'components' => ['required', 'array', 'min:1', 'max:20'],
            'components.*.material_name' => ['required', 'string', 'max:120'],
            'components.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'components.*.unit' => ['required', 'string', 'max:20'],
            // Le stock source doit appartenir à CETTE exploitation
            'components.*.stock_item_id' => ['nullable', 'integer', Rule::exists('stock_items', 'id')->where('farm_id', $farm->id)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Une matière prise dans le stock doit utiliser l'unité de ce stock
            foreach ((array) $this->input('components', []) as $i => $c) {
                if (empty($c['stock_item_id'])) {
                    continue;
                }
                $unit = StockItem::where('farm_id', $this->route('farm')->id)->whereKey($c['stock_item_id'])->value('unit');
                if ($unit !== null && $unit !== ($c['unit'] ?? null)) {
                    $validator->errors()->add("components.$i.unit", "L'unité doit être « {$unit} » pour une matière prise dans le stock.");
                }
            }
        }];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'code.regex' => 'Le code ne peut contenir que des lettres, chiffres, points, tirets et underscores.',
            'expected_maturity_date.after_or_equal' => 'La date de maturation ne peut pas précéder la date de début.',
            'components.min' => 'Ajoutez au moins une matière.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'code' => 'code du lot',
            'start_date' => 'date de début',
            'expected_maturity_date' => 'date de maturation',
            'produced_quantity' => 'quantité produite',
            'components' => 'matières',
            'components.*.material_name' => 'nom de la matière',
            'components.*.quantity' => 'quantité de la matière',
            'components.*.unit' => 'unité',
            'components.*.stock_item_id' => 'stock source',
        ];
    }
}
