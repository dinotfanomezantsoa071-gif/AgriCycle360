<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StockMovementRequest extends FarmFormRequest
{
    // Les droits (membre, ou responsable pour un ajustement) sont vérifiés par StockService via la Policy
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['quantity' => $this->normalizeDecimal($this->input('quantity'))]);
    }

    public function rules(): array
    {
        return [
            'movement_type' => ['required', Rule::in(['entry', 'exit', 'consumption', 'adjustment'])],
            'direction' => ['nullable', 'required_if:movement_type,adjustment', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'notes' => ['nullable', 'required_if:movement_type,adjustment', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'in' => 'La valeur choisie pour :attribute est invalide.',
            'direction.required_if' => "Précisez si l'ajustement ajoute ou retire du stock.",
            'notes.required_if' => 'Un motif est obligatoire pour un ajustement.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'movement_type' => 'type de mouvement',
            'direction' => 'sens',
            'quantity' => 'quantité',
            'notes' => 'motif',
        ];
    }
}
