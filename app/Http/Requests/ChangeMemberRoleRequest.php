<?php

namespace App\Http\Requests;

use App\Enums\FarmRole;
use Illuminate\Validation\Rule;

class ChangeMemberRoleRequest extends FarmFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageMembers', $this->route('farm'));
    }

    public function rules(): array
    {
        return ['role' => ['required', Rule::enum(FarmRole::class)]];
    }

    public function attributes(): array
    {
        return ['role' => 'rôle'];
    }
}
