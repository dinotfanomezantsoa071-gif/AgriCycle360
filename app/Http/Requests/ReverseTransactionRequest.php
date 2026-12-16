<?php

namespace App\Http\Requests;

class ReverseTransactionRequest extends FarmFormRequest
{
    // Les droits (responsable) sont vérifiés par FinanceService via la Policy
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:300']];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'reason.required' => 'Un motif est obligatoire pour annuler une transaction.',
            'reason.min' => 'Le motif doit faire au moins 3 caractères.',
        ]);
    }

    public function attributes(): array
    {
        return ['reason' => 'motif'];
    }
}
