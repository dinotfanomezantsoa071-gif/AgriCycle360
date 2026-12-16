<?php

namespace App\Http\Requests;

use App\Enums\CheckResult;
use Illuminate\Validation\Rule;

class StoreCompostCheckRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recordCheck', $this->batch());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'temperature_c' => $this->normalizeDecimal($this->input('temperature_c')),
            'humidity_pct' => $this->normalizeDecimal($this->input('humidity_pct')),
            'ph' => $this->normalizeDecimal($this->input('ph')),
        ]);
    }

    public function rules(): array
    {
        return [
            'result' => ['required', Rule::enum(CheckResult::class)],
            'temperature_c' => ['nullable', 'numeric', 'between:-50,150', 'decimal:0,2'],
            'humidity_pct' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'ph' => ['nullable', 'numeric', 'between:0,14', 'decimal:0,2'],
            'checked_at' => ['nullable', 'date', 'before_or_equal:now'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'result' => 'résultat',
            'temperature_c' => 'température',
            'humidity_pct' => 'humidité',
            'ph' => 'pH',
            'checked_at' => 'date du contrôle',
            'observation' => 'observation',
        ];
    }
}
