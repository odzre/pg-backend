<?php

namespace App\Console\Commands;

use App\Jobs\SettleUserJob;
use App\Services\SettlementService;
use Illuminate\Console\Command;

class RunSettlementCommand extends Command
{
    protected $signature = 'settlement:run {--user= : ID user tertentu (opsional)}';

    protected $description = 'Jalankan proses settlement T+1 (batch atau per user)';

    public function handle(SettlementService $settlements): int
    {
        $userId = $this->option('user');

        if ($userId !== null && $userId !== '') {
            $settlements->settleUser((int) $userId);
            $this->info("Settlement user #{$userId} selesai.");

            return self::SUCCESS;
        }

        $ids = $settlements->eligibleUserIds();

        foreach ($ids as $id) {
            SettleUserJob::dispatch($id);
        }

        $this->info('Settlement dijadwalkan untuk '.count($ids).' user.');

        return self::SUCCESS;
    }
}
