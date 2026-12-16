<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UseCompostRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('useCompost', $this->batch());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['quantity' => $this->normalizeDecimal($this->input('quantity'))]);
    }

    public function rules(): array
    {
        return [
            // RM06 : la campagne doit appartenir à CETTE exploitation
            'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('farm_id', $this->route('farm')->id)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['campaign_id' => 'campagne', 'quantity' => 'quantité', 'notes' => 'remarque'];
    }
}
