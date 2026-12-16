<?php

namespace App\Http\Requests;

use App\Models\CropRotationRule;
use Illuminate\Validation\Rule;

class StoreRotationRuleRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', [CropRotationRule::class, $this->route('farm')]);
    }

    public function rules(): array
    {
        $farm = $this->route('farm');

        return [
            'previous_family' => ['required', 'string', 'max:100'],
            // Une seule règle par couple (famille précédente, famille suivante) et par exploitation
            'next_family' => ['required', 'string', 'max:100',
                Rule::unique('crop_rotation_rules', 'next_family')->where(
                    fn ($q) => $q->where('farm_id', $farm->id)->where('previous_family', $this->input('previous_family'))
                ),
            ],
            'minimum_interval_days' => ['required', 'integer', 'between:1,3650'],
            'severity' => ['required', Rule::in(['low', 'medium', 'high'])],
            'is_blocking' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'next_family.unique' => 'Une règle existe déjà pour cette succession de familles.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'previous_family' => 'famille précédente',
            'next_family' => 'famille suivante',
            'minimum_interval_days' => 'intervalle minimal',
            'severity' => 'niveau de risque',
            'is_blocking' => 'blocage',
        ];
    }
}
