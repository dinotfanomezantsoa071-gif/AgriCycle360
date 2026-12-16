<?php

namespace App\Http\Requests;

use App\Models\CompostBatch;
use Illuminate\Foundation\Http\FormRequest;

abstract class FarmFormRequest extends FormRequest
{
    private ?CompostBatch $resolvedBatch = null;

    // Le lot de l'URL, cherché DANS l'exploitation de l'URL (sinon 404 : isolation RM01)
    protected function batch(): CompostBatch
    {
        return $this->resolvedBatch ??= CompostBatch::where('farm_id', $this->route('farm')->id)
            ->findOrFail($this->route('batch'));
    }

    // "20,5" (saisie française) devient "20.5"
    protected function normalizeDecimal(mixed $value): mixed
    {
        return is_string($value) ? str_replace(',', '.', trim($value)) : $value;
    }

    public function messages(): array
    {
        return [
            'required' => 'Le champ :attribute est obligatoire.',
            'string' => 'Le champ :attribute doit être du texte.',
            'numeric' => 'Le champ :attribute doit être un nombre.',
            'integer' => 'Le champ :attribute est invalide.',
            'gt' => 'Le champ :attribute doit être supérieur à zéro.',
            'decimal' => 'Le champ :attribute accepte au maximum :decimal décimales.',
            'between' => 'Le champ :attribute est hors limites.',
            'max' => 'Le champ :attribute est trop long ou trop grand.',
            'date' => 'Le champ :attribute doit être une date valide.',
            'after' => 'Le champ :attribute doit être une date future.',
            'after_or_equal' => 'Le champ :attribute est trop ancien.',
            'before_or_equal' => 'Le champ :attribute ne peut pas être dans le futur.',
            'array' => 'Le champ :attribute est invalide.',
            'exists' => 'La valeur choisie pour :attribute est invalide.',
            'regex' => 'Le format du champ :attribute est invalide.',
            'enum' => 'La valeur choisie pour :attribute est invalide.',
        ];
    }
}
