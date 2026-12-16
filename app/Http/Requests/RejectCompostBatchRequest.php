<?php

namespace App\Http\Requests;

class RejectCompostBatchRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reject', $this->batch());
    }

    public function rules(): array
    {
        return [
            // Vide = refus définitif ; une date = le lot continue sa maturation
            'new_maturity_date' => ['nullable', 'date', 'after:today'],
        ];
    }

    public function attributes(): array
    {
        return ['new_maturity_date' => 'nouvelle date de maturation'];
    }
}
