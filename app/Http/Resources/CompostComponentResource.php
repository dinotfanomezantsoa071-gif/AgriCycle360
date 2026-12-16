<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompostComponentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'material_name' => $this->material_name,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'from_stock' => $this->stock_item_id !== null,
        ];
    }
}
