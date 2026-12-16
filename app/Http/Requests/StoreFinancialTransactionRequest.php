<?php

namespace App\Http\Requests;

use App\Enums\TransactionType;
use App\Models\FinancialTransaction;
use Illuminate\Validation\Rule;

class StoreFinancialTransactionRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', [FinancialTransaction::class, $this->route('farm')]);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // "500 000,50" (saisie malgache ou française) devient "500000.50"
            'amount' => is_string($this->input('amount'))
                ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($this->input('amount')))
                : $this->input('amount'),
            'campaign_id' => $this->input('campaign_id') ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'transaction_type' => ['required', Rule::enum(TransactionType::class)],
            'category' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            // La campagne doit appartenir à CETTE exploitation (RM10)
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('farm_id', $this->route('farm')->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'before_or_equal' => 'La date ne peut pas être dans le futur.',
            'amount.decimal' => 'Le montant accepte au maximum 2 décimales.',
        ]);
    }

    public function attributes(): array
    {
        return [
            'transaction_type' => 'type',
            'category' => 'catégorie',
            'amount' => 'montant',
            'transaction_date' => 'date',
            'campaign_id' => 'campagne',
            'description' => 'description',
        ];
    }
}
