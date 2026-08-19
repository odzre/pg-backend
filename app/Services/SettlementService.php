<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Models\Settlement;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates successful transactions and performs the T+1 payout (settlement)
 * to each user. Batched via the scheduler + queue jobs.
 *
 * A transaction becomes eligible once it is paid (callback success) and the
 * day has rolled over (T+1). The payout debits the user's wallet by the net
 * amount (amount - fee) and records a `settlements` history row.
 */
class SettlementService
{
    public function __construct(protected WalletService $wallet)
    {
    }

    public function eligibleUserIds(): array
    {
        return Transaction::query()
            ->where('status', TransactionStatus::Success->value)
            ->whereNull('settled_at')
            ->whereDate('paid_at', '<', today())
            ->distinct()
            ->pluck('user_id')
            ->all();
    }

    public function settleUser(int $userId): ?Settlement
    {
        return DB::transaction(function () use ($userId) {
            $transactions = Transaction::query()
                ->where('user_id', $userId)
                ->where('status', TransactionStatus::Success->value)
                ->whereNull('settled_at')
                ->whereDate('paid_at', '<', today())
                ->lockForUpdate()
                ->get();

            if ($transactions->isEmpty()) {
                return null;
            }

            $totalAmount = $this->sumCents($transactions, 'amount');
            $totalFee = $this->sumCents($transactions, 'fee');
            $net = $this->sumCents($transactions, 'net_amount');

            $settlement = Settlement::create([
                'user_id' => $userId,
                'total_transaction' => $transactions->count(),
                'total_amount' => $this->fromCents($totalAmount),
                'total_fee' => $this->fromCents($totalFee),
                'net_settlement' => $this->fromCents($net),
                'status' => SettlementStatus::Processing->value,
                'scheduled_at' => now(),
            ]);

            try {
                $this->wallet->debit(
                    $userId,
                    $this->fromCents($net),
                    Settlement::class,
                    $settlement->id,
                    'Pencairan dana (settlement)',
                );

                Transaction::query()->whereIn('id', $transactions->pluck('id'))
                    ->update(['settled_at' => now()]);

                $settlement->update([
                    'status' => SettlementStatus::Success->value,
                    'processed_at' => now(),
                ]);
            } catch (\Throwable $e) {
                $settlement->update(['status' => SettlementStatus::Failed->value]);

                throw $e;
            }

            return $settlement;
        });
    }

    protected function sumCents($collection, string $field): int
    {
        return (int) $collection->sum(fn ($item) => (int) round(((float) $item->{$field}) * 100));
    }

    protected function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
