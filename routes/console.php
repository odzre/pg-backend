<?php

use App\Jobs\InquiryPendingTransactionJob;
use App\Jobs\ProcessDailySettlementJob;
use App\Services\SettingsService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled jobs
|--------------------------------------------------------------------------
|
| - Inquiry status: polls pending QRIS transactions whose callback never
|   arrived (fallback), every 5 minutes.
| - Settlement: T+1 payout, once a day at the configured time. The time is
|   read from the admin settings (default 01:00 Asia/Jakarta); restart the
|   scheduler after changing it.
|
*/

Schedule::job(new InquiryPendingTransactionJob())->everyFiveMinutes();

$settlementTime = (string) config('payment.settlement.schedule_time', '01:00');

try {
    $settlementTime = (string) app(SettingsService::class)->get('settlement.schedule_time', $settlementTime);
} catch (\Throwable) {
    // fall back to the config default above
}

Schedule::job(new ProcessDailySettlementJob())
    ->dailyAt($settlementTime)
    ->timezone('Asia/Jakarta');

// Bersihkan token login (Sanctum) yang sudah kedaluwarsa — harian.
Schedule::command('sanctum:prune-expired')->daily();
