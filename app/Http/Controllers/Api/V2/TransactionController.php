<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Services\TransactionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    use ApiResponse;

    public function __construct(protected TransactionService $service)
    {
    }

    /**
     * POST /api/v2/create-transaksi — buat transaksi baru.
     *
     * Transaksi dibuat dengan status `pending` dan QR digenerate lewat queue.
     * Lakukan polling `GET /api/v2/cek-status?reference=...` sampai
     * `qr_content` tersedia dan status berubah.
     */
    public function create(CreateTransactionRequest $request): JsonResponse
    {
        $transaction = $this->service->create(
            $request->user()->id,
            (string) $request->validated('amount'),
            (string) $request->validated('payment_method', 'qris'),
        );

        return $this->success(
            new TransactionResource($transaction),
            'Transaksi berhasil dibuat',
            201,
        );
    }

    /**
     * GET /api/v2/cek-status?reference=... — cek status transaksi.
     */
    public function status(Request $request): JsonResponse
    {
        $reference = trim((string) $request->query('reference', ''));

        if ($reference === '') {
            return $this->error('Parameter reference wajib diisi.', 422);
        }

        $transaction = Transaction::query()
            ->where('reference', $reference)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $transaction) {
            return $this->error('Transaksi tidak ditemukan.', 404);
        }

        return $this->success(new TransactionResource($transaction), 'OK');
    }
}
