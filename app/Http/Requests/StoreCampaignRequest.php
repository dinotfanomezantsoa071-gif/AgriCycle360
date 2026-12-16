<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Validation\Rule;

class StoreCampaignRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Campaign::class, $this->route('farm')]);
    }

    public function rules(): array
    {
        return [
            // L'unité doit appartenir à CETTE exploitation (RM10)
            'production_unit_id' => ['required', 'integer', Rule::exists('production_units', 'id')->where('farm_id', $this->route('farm')->id)],
            'name' => ['required', 'string', 'max:150'],
            'production_name' => ['required', 'string', 'max:120'],
            'crop_family' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'expected_end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'expected_end_date.after_or_equal' => 'La date de fin prévue ne peut pas précéder la date de début.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'production_unit_id' => 'unité de production',
            'name' => 'nom de la campagne',
            'production_name' => 'production',
            'crop_family' => 'famille de culture',
            'start_date' => 'date de début',
            'expected_end_date' => 'date de fin prévue',
            'override_reason' => 'motif de la dérogation',
        ];
    }
}
