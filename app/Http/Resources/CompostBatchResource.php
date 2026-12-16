<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompostBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'start_date' => $this->start_date->toDateString(),
            'expected_maturity_date' => $this->expected_maturity_date->toDateString(),
            'is_mature' => $this->isMature(),
            'can_be_used' => $this->canBeUsed(),
            'produced_quantity' => $this->produced_quantity,
            'available_quantity' => $this->whenLoaded('stockItem', fn () => $this->stockItem->current_quantity),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->name),
            'components' => CompostComponentResource::collection($this->whenLoaded('components')),
            'checks' => CompostCheckResource::collection($this->whenLoaded('checks')),
        ];
    }
}
