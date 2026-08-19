<?php

namespace Tests\Feature;

use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettlementServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function makePaidTransaction(User $user, string $amount, string $fee, string $net): Transaction
    {
        return Transaction::create([
            'user_id' => $user->id,
            'reference' => 'TXN-'.uniqid(),
            'partner_reference_no' => 'PREF-'.uniqid(),
            'payment_method' => 'qris',
            'amount' => $amount,
            'fee' => $fee,
            'net_amount' => $net,
            'status' => TransactionStatus::Success->value,
            'paid_at' => now()->subDay(),
        ]);
    }

    public function test_settlement_aggregates_transactions_and_pays_out(): void
    {
        $user = User::factory()->create();
        $user->wallet()->create(['balance' => '19800.00']);

        $this->makePaidTransaction($user, '10000.00', '100.00', '9900.00');
        $this->makePaidTransaction($user, '10000.00', '100.00', '9900.00');

        app(SettlementService::class)->settleUser($user->id);

        $settlement = Settlement::first();

        $this->assertSame(SettlementStatus::Success, $settlement->status);
        $this->assertSame(2, $settlement->total_transaction);
        $this->assertSame('20000.00', $settlement->total_amount);
        $this->assertSame('200.00', $settlement->total_fee);
        $this->assertSame('19800.00', $settlement->net_settlement);

        // Wallet debited by net_settlement.
        $this->assertSame('0.00', $user->wallet()->first()->balance);

        // Transactions are marked as settled.
        $this->assertSame(2, Transaction::whereNotNull('settled_at')->count());
    }

    public function test_todays_transactions_are_not_settled_yet(): void
    {
        $user = User::factory()->create();
        $user->wallet()->create(['balance' => '9900.00']);

        // Paid today — should NOT be eligible for settlement (T+1).
        Transaction::create([
            'user_id' => $user->id,
            'reference' => 'TXN-TODAY',
            'partner_reference_no' => 'PREF-TODAY',
            'payment_method' => 'qris',
            'amount' => '10000.00',
            'fee' => '100.00',
            'net_amount' => '9900.00',
            'status' => TransactionStatus::Success->value,
            'paid_at' => now(),
        ]);

        app(SettlementService::class)->settleUser($user->id);

        $this->assertNull(Settlement::first());
        $this->assertSame(0, Transaction::whereNotNull('settled_at')->count());
    }

    public function test_insufficient_balance_marks_settlement_failed(): void
    {
        $user = User::factory()->create();
        $user->wallet()->create(['balance' => '0.00']);

        $this->makePaidTransaction($user, '10000.00', '100.00', '9900.00');

        try {
            app(SettlementService::class)->settleUser($user->id);
        } catch (\Throwable) {
            // expected
        }

        $settlement = Settlement::first();

        $this->assertSame(SettlementStatus::Failed, $settlement->status);

        // Not marked settled, so a retry can re-process them.
        $this->assertSame(0, Transaction::whereNotNull('settled_at')->count());
    }
}
