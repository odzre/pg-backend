<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'payment_method' => $this->payment_method?->value,
            'amount' => $this->amount,
            'fee' => $this->fee,
            'net_amount' => $this->net_amount,
            'status' => $this->status?->value,
            'qr_content' => $this->qr_content,
            'qr_url' => $this->qr_url,
            'virtual_account_no' => $this->virtual_account_no,
            'expired_at' => $this->expired_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
