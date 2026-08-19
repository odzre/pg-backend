<?php

namespace App\Http\Controllers\Api\V1;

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

    public function index(Request $request): JsonResponse
    {
        $paginator = Transaction::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return $this->success([
            'items' => TransactionResource::collection($paginator->items()),
            'pagination' => $this->pagination($paginator),
        ], 'OK');
    }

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

    public function show(Request $request, string $reference): JsonResponse
    {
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
