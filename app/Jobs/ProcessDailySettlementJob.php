<?php

namespace App\Jobs;

use App\Services\SettlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily T+1 settlement entry point. Finds all users with eligible (paid, not
 * yet settled) transactions and dispatches a per-user settlement job.
 */
class ProcessDailySettlementJob implements ShouldQueue
{
    use Queueable;

    public function handle(SettlementService $settlements): void
    {
        foreach ($settlements->eligibleUserIds() as $userId) {
            SettleUserJob::dispatch($userId);
        }
    }
}
