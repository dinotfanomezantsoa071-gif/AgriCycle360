<?php

namespace App\Http\Requests;

use App\Models\Activity;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', [Activity::class, $this->route('farm')]);
    }

    protected function prepareForValidation(): void
    {
        $cost = $this->input('cost');

        // "15 000,50" (saisie malgache ou française) devient "15000.50"
        $this->merge([
            'cost' => is_string($cost) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($cost)) : $cost,
        ]);
    }

    public function rules(): array
    {
        return [
            // La campagne doit appartenir à CETTE exploitation (RM10)
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('farm_id', $this->route('farm')->id)],
            'activity_type' => ['required', 'string', 'max:80'],
            'activity_date' => ['required', 'date', 'before_or_equal:now'],
            'description' => ['nullable', 'string', 'max:1000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'min' => 'Le champ :attribute ne peut pas être négatif.',
            'cost.decimal' => 'Le coût accepte au maximum 2 décimales.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'campaign_id' => 'campagne',
            'activity_type' => "type d'activité",
            'activity_date' => 'date',
            'description' => 'description',
            'cost' => 'coût',
        ];
    }
}
