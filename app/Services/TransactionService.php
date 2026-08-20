<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Jobs\GenerateQrisJob;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orchestrates payment transactions end-to-end:
 * creation + async QR generation, and (idempotent) callback processing.
 */
class TransactionService
{
    public function __construct(
        protected PaymentGatewayService $gateway,
        protected FeeService $fee,
        protected WalletService $wallet,
    ) {
    }

    /**
     * Create a new transaction and queue the QR generation job.
     * The transaction is returned in `pending` state; the client polls the
     * status endpoint until the QR is available.
     */
    public function create(int $userId, float|int|string $amount, string $paymentMethod = 'qris'): Transaction
    {
        $method = PaymentMethod::from($paymentMethod);

        $transaction = Transaction::create([
            'user_id' => $userId,
            'reference' => $this->newReference(),
            'partner_reference_no' => $this->newPartnerReference(),
            'payment_method' => $method->value,
            'amount' => $this->gateway->formatAmount($amount),
            'fee' => $this->fee->calculate($amount),
            'net_amount' => $this->fee->netAmount($amount),
            'status' => TransactionStatus::Pending->value,
            'expired_at' => now()->addMinutes((int) config('payment.qris.expiry_minutes', 15)),
        ]);

        GenerateQrisJob::dispatch($transaction->id);

        return $transaction;
    }

    /**
     * Generate the QR via the provider and store the result. Called by the
     * GenerateQrisJob queue worker.
     */
    public function generateQr(Transaction $transaction): Transaction
    {
        if (! $transaction->isPending()) {
            return $transaction;
        }

        $response = $this->gateway->generateQris($this->buildQrisPayload($transaction));

        $transaction->update([
            'qr_content' => $response['qrContent'] ?? null,
            'qr_url' => $response['qrUrl'] ?? null,
            'expired_at' => $this->parseExpiredAt($response),
            'raw_response' => $response,
        ]);

        return $transaction->refresh();
    }

    /**
     * Process an incoming callback (idempotent — safe against provider retries).
     */
    public function processCallback(string $channel, array $payload): Transaction
    {
        $partnerReferenceNo = (string) ($payload['partnerReferenceNo'] ?? '');

        if ($partnerReferenceNo === '') {
            throw new \RuntimeException('partnerReferenceNo tidak ditemukan pada callback.');
        }

        $transaction = Transaction::query()
            ->where('partner_reference_no', $partnerReferenceNo)
            ->first();

        if (! $transaction) {
            throw new \RuntimeException("Transaksi tidak ditemukan: {$partnerReferenceNo}");
        }

        return $this->syncStatusFromProvider($transaction, $payload);
    }

    /**
     * Apply a provider status result (from a callback or an inquiry) to a
     * transaction. Credits the wallet exactly once thanks to the row lock and
     * the success guard.
     */
    public function syncStatusFromProvider(Transaction $transaction, array $result): Transaction
    {
        $status = strtoupper((string) ($result['transactionStatus'] ?? $result['status'] ?? ''));

        return DB::transaction(function () use ($transaction, $status, $result) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->first();

            if (! $locked || $locked->status === TransactionStatus::Success) {
                return $locked ?? $transaction;
            }

            if (in_array($status, ['SUCCESS', 'PAID', 'COMPLETED'], true)) {
                $locked->update([
                    'status' => TransactionStatus::Success->value,
                    'paid_at' => now(),
                    'raw_response' => $result,
                ]);

                $this->wallet->credit(
                    $locked->user_id,
                    $locked->net_amount,
                    Transaction::class,
                    $locked->id,
                    'Pembayaran '.$locked->reference,
                );
            } elseif (in_array($status, ['EXPIRED', 'TIMEOUT'], true)) {
                $locked->update([
                    'status' => TransactionStatus::Expired->value,
                    'raw_response' => $result,
                ]);
            } else {
                $locked->update([
                    'status' => TransactionStatus::Failed->value,
                    'raw_response' => $result,
                ]);
            }

            return $locked;
        });
    }

    protected function buildQrisPayload(Transaction $transaction): array
    {
        $callbackUrl = rtrim((string) config('payment.callback.base_url', ''), '/')
            .config('payment.callback.path', '/api/v2/webhook');

        return [
            'partnerReferenceNo' => $transaction->partner_reference_no,
            'amount' => [
                'value' => $transaction->amount,
                'currency' => 'IDR',
            ],
            'additionalInfo' => [
                'callbackUrl' => $callbackUrl,
                'validityPeriod' => $transaction->expired_at?->format('Y-m-d\TH:i:sP'),
            ],
        ];
    }

    protected function parseExpiredAt(array $response): mixed
    {
        $expired = $response['expiredDate'] ?? $response['expiredAt'] ?? null;

        return $expired ? now()->parse($expired) : now()->addMinutes((int) config('payment.qris.expiry_minutes', 15));
    }

    protected function newReference(): string
    {
        return 'TXN-'.Str::upper(Str::random(24));
    }

    protected function newPartnerReference(): string
    {
        return now()->format('YmdHis').Str::upper(Str::random(10));
    }
}
