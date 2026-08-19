<?php

namespace App\Jobs;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Generates the payment QR via the provider for a pending transaction.
 */
class GenerateQrisJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public function __construct(public int $transactionId)
    {
    }

    public function handle(TransactionService $service): void
    {
        $transaction = Transaction::find($this->transactionId);

        if (! $transaction || ! $transaction->isPending()) {
            return;
        }

        $service->generateQr($transaction);
    }

    public function failed(?\Throwable $exception): void
    {
        Transaction::query()
            ->whereKey($this->transactionId)
            ->where('status', TransactionStatus::Pending->value)
            ->update(['status' => TransactionStatus::Failed->value]);
    }
}
