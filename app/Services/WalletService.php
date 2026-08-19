<?php

namespace App\Services;

use App\Enums\BalanceMutationType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\BalanceMutation;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

/**
 * Manages user wallets and balance mutations.
 *
 * Every credit/debit runs inside a database transaction and locks the wallet
 * row with `lockForUpdate` to prevent race conditions. A `balance_mutations`
 * record is always written as an audit trail (before/after balance).
 *
 * Monetary math is performed on integer cents to avoid floating point drift.
 */
class WalletService
{
    public function getOrCreate(int $userId): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $userId],
            ['balance' => '0.00'],
        );
    }

    public function balance(int $userId): string
    {
        return $this->getOrCreate($userId)->balance;
    }

    public function credit(
        int $userId,
        int|float|string $amount,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): BalanceMutation {
        return $this->apply($userId, BalanceMutationType::Credit, $amount, $referenceType, $referenceId, $note);
    }

    public function debit(
        int $userId,
        int|float|string $amount,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): BalanceMutation {
        return $this->apply($userId, BalanceMutationType::Debit, $amount, $referenceType, $referenceId, $note);
    }

    protected function apply(
        int $userId,
        BalanceMutationType $type,
        int|float|string $amount,
        ?string $referenceType,
        ?int $referenceId,
        ?string $note,
    ): BalanceMutation {
        $amountCents = $this->toCents($amount);

        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Jumlah harus lebih dari nol.');
        }

        return DB::transaction(function () use ($userId, $type, $amountCents, $referenceType, $referenceId, $note) {
            $wallet = $this->getOrCreate($userId);

            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $before = $this->toCents($locked->balance);
            $after = $type === BalanceMutationType::Credit
                ? $before + $amountCents
                : $before - $amountCents;

            if ($after < 0) {
                throw new InsufficientBalanceException('Saldo tidak mencukupi.');
            }

            $locked->balance = $this->fromCents($after);
            $locked->save();

            return BalanceMutation::create([
                'user_id' => $userId,
                'wallet_id' => $locked->id,
                'type' => $type->value,
                'amount' => $this->fromCents($amountCents),
                'balance_before' => $this->fromCents($before),
                'balance_after' => $this->fromCents($after),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'note' => $note,
            ]);
        });
    }

    protected function toCents(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    protected function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
