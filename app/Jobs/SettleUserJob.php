<?php

namespace App\Jobs;

use App\Services\SettlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Settles a single user: aggregates their eligible transactions, debits the
 * wallet for the payout and records a settlement history row.
 */
class SettleUserJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $userId)
    {
    }

    public function handle(SettlementService $settlements): void
    {
        $settlements->settleUser($this->userId);
    }
}
