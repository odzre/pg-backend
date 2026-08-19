<?php

namespace Tests\Feature;

use App\Enums\BalanceMutationType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\BalanceMutation;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    protected WalletService $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = app(WalletService::class);
    }

    public function test_credit_increases_balance_and_records_mutation(): void
    {
        $user = User::factory()->create();

        $this->wallet->credit($user->id, 10000, 'App\Models\Transaction', 1, 'Pembayaran');

        $this->assertSame('10000.00', $user->wallet()->first()->balance);

        $mutation = BalanceMutation::first();

        $this->assertSame(BalanceMutationType::Credit, $mutation->type);
        $this->assertSame('10000.00', $mutation->amount);
        $this->assertSame('0.00', $mutation->balance_before);
        $this->assertSame('10000.00', $mutation->balance_after);
        $this->assertSame('Pembayaran', $mutation->note);
    }

    public function test_debit_decreases_balance(): void
    {
        $user = User::factory()->create();
        $this->wallet->credit($user->id, 10000);

        $this->wallet->debit($user->id, 4000);

        $this->assertSame('6000.00', $user->wallet()->first()->balance);
    }

    public function test_debit_beyond_balance_throws(): void
    {
        $user = User::factory()->create();
        $this->wallet->credit($user->id, 100);

        $this->expectException(InsufficientBalanceException::class);

        $this->wallet->debit($user->id, 500);
    }

    public function test_cent_precision_is_preserved(): void
    {
        $user = User::factory()->create();

        $this->wallet->credit($user->id, '0.29');
        $this->wallet->credit($user->id, '0.01');

        $this->assertSame('0.30', $user->wallet()->first()->balance);
    }
}
