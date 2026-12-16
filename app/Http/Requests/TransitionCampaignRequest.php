<?php

namespace App\Http\Requests;

use App\Enums\CampaignStatus;
use Illuminate\Validation\Rule;

class TransitionCampaignRequest extends FarmFormRequest
{
    // L'autorisation (responsable) est vérifiée par CampaignService via la Policy
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(CampaignStatus::class)]];
    }

    public function attributes(): array
    {
        return ['status' => 'statut'];
    }
}
