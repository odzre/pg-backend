<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SettlementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'total_transaction' => $this->total_transaction,
            'total_amount' => $this->total_amount,
            'total_fee' => $this->total_fee,
            'net_settlement' => $this->net_settlement,
            'status' => $this->status?->value,
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'processed_at' => $this->processed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
