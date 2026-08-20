<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Services\WalletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use ApiResponse;

    public function __construct(protected WalletService $wallet)
    {
    }

    /**
     * GET /api/v2/profile — profil user + saldo.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->wallet->getOrCreate($user->id);

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status?->value,
            'balance' => $wallet->balance,
        ], 'OK');
    }
}
