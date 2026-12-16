<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class ChangeMemberStatusRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageMembers', $this->route('farm'));
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['active', 'inactive'])]];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'in' => 'La valeur choisie pour :attribute est invalide.',
        ]);
    }

    public function attributes(): array
    {
        return ['status' => 'statut'];
    }
}
