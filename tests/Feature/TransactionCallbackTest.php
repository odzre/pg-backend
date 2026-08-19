<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function makePendingTransaction(User $user): Transaction
    {
        return Transaction::create([
            'user_id' => $user->id,
            'reference' => 'TXN-TEST',
            'partner_reference_no' => 'PREF-123',
            'payment_method' => 'qris',
            'amount' => '10000.00',
            'fee' => '100.00',
            'net_amount' => '9900.00',
            'status' => TransactionStatus::Pending->value,
        ]);
    }

    public function test_success_callback_marks_success_and_credits_balance(): void
    {
        $user = User::factory()->create();
        $transaction = $this->makePendingTransaction($user);

        app(TransactionService::class)->processCallback('qris', [
            'partnerReferenceNo' => 'PREF-123',
            'transactionStatus' => 'SUCCESS',
        ]);

        $transaction->refresh();

        $this->assertSame(TransactionStatus::Success, $transaction->status);
        $this->assertNotNull($transaction->paid_at);
        $this->assertSame('9900.00', $user->wallet()->first()->balance);
    }

    public function test_callback_is_idempotent(): void
    {
        $user = User::factory()->create();
        $this->makePendingTransaction($user);

        $service = app(TransactionService::class);
        $payload = ['partnerReferenceNo' => 'PREF-123', 'transactionStatus' => 'SUCCESS'];

        // Provider retries up to 3 times for the same partner reference.
        $service->processCallback('qris', $payload);
        $service->processCallback('qris', $payload);
        $service->processCallback('qris', $payload);

        $this->assertSame('9900.00', $user->wallet()->first()->balance);
        $this->assertSame(1, $user->balanceMutations()->count());
    }

    public function test_failed_callback_marks_failed_without_credit(): void
    {
        $user = User::factory()->create();
        $transaction = $this->makePendingTransaction($user);

        app(TransactionService::class)->processCallback('qris', [
            'partnerReferenceNo' => 'PREF-123',
            'transactionStatus' => 'FAILED',
        ]);

        $transaction->refresh();

        $this->assertSame(TransactionStatus::Failed, $transaction->status);
        $this->assertSame('0.00', $user->wallet()->first()->balance);
    }

    public function test_callback_with_unknown_reference_throws(): void
    {
        $this->expectException(\RuntimeException::class);

        app(TransactionService::class)->processCallback('qris', [
            'partnerReferenceNo' => 'UNKNOWN-REF',
            'transactionStatus' => 'SUCCESS',
        ]);
    }
}
