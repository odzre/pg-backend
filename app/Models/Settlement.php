<?php

namespace App\Models;

use App\Enums\SettlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Settlement extends Model
{
    protected $fillable = [
        'user_id',
        'total_transaction',
        'total_amount',
        'total_fee',
        'net_settlement',
        'status',
        'scheduled_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SettlementStatus::class,
            'total_amount' => 'decimal:2',
            'total_fee' => 'decimal:2',
            'net_settlement' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
