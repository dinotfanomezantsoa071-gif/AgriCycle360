<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompostCheckResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'checked_at' => $this->checked_at->toIso8601String(),
            'result' => $this->result->value,
            'result_label' => $this->result->label(),
            'temperature_c' => $this->temperature_c,
            'humidity_pct' => $this->humidity_pct,
            'ph' => $this->ph,
            'observation' => $this->observation,
            'checked_by' => $this->whenLoaded('checker', fn () => $this->checker?->name),
        ];
    }
}
