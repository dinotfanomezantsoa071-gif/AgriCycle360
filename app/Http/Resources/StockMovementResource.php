<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movement_type' => $this->movement_type->value,
            'movement_type_label' => $this->movement_type->label(),
            'direction' => $this->direction->value,
            'quantity' => $this->quantity,
            'movement_date' => $this->movement_date->toIso8601String(),
            'compost_batch_id' => $this->compost_batch_id,
            'campaign_id' => $this->campaign_id,
            'notes' => $this->notes,
        ];
    }
}
