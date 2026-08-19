<?php

namespace App\Jobs;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Services\PaymentGatewayService;
use App\Services\TransactionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Fallback inquiry for long-running pending transactions whose callback never
 * arrived. Scheduled periodically by the console scheduler.
 */
class InquiryPendingTransactionJob implements ShouldQueue
{
    use Queueable;

    public function handle(PaymentGatewayService $gateway, TransactionService $service): void
    {
        $cutoff = now()->subMinutes((int) config('payment.qris.inquiry_after_minutes', 5));

        $transactions = Transaction::query()
            ->where('status', TransactionStatus::Pending->value)
            ->where('payment_method', PaymentMethod::Qris->value)
            ->whereNotNull('partner_reference_no')
            ->where('created_at', '<', $cutoff)
            ->latest('created_at')
            ->limit(100)
            ->get();

        foreach ($transactions as $transaction) {
            try {
                $result = $gateway->inquiryQrisStatus(
                    $transaction->partner_reference_no,
                    null,
                    ['value' => $transaction->amount, 'currency' => 'IDR'],
                );

                $service->syncStatusFromProvider($transaction, $result);
            } catch (\Throwable $e) {
                Log::warning('Inquiry status gagal.', [
                    'transaction' => $transaction->reference,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
