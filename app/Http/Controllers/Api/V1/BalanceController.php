<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BalanceMutationResource;
use App\Http\Resources\BalanceResource;
use App\Models\BalanceMutation;
use App\Services\WalletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BalanceController extends Controller
{
    use ApiResponse;

    public function __construct(protected WalletService $wallet)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $wallet = $this->wallet->getOrCreate($request->user()->id);

        return $this->success(new BalanceResource($wallet), 'OK');
    }

    public function mutations(Request $request): JsonResponse
    {
        $paginator = BalanceMutation::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return $this->success([
            'items' => BalanceMutationResource::collection($paginator->items()),
            'pagination' => $this->pagination($paginator),
        ], 'OK');
    }
}
