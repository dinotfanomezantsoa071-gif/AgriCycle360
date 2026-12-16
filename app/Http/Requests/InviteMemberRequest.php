<?php

namespace App\Http\Requests;

use App\Enums\FarmRole;
use Illuminate\Validation\Rule;

class InviteMemberRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageMembers', $this->route('farm'));
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $name = $this->input('name');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'name' => is_string($name) ? (trim($name) !== '' ? trim($name) : null) : $name,
        ]);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:180'],
            // Obligatoire seulement pour un nouveau compte : le service le vérifie
            'name' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::enum(FarmRole::class)],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'email' => "L'adresse e-mail est invalide.",
        ]);
    }

    public function attributes(): array
    {
        return ['email' => 'adresse e-mail', 'name' => 'nom', 'role' => 'rôle'];
    }
}
