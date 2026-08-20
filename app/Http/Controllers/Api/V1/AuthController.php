<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\WalletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(protected WalletService $wallet)
    {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'status' => 'active',
        ]);

        $this->wallet->getOrCreate($user->id);

        $token = $this->issueToken($user);

        return $this->success([
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 'Registrasi berhasil', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            return $this->error('Email atau password salah.', 401);
        }

        if (! $user->isActive()) {
            return $this->error('Akun tidak aktif.', 403);
        }

        $token = $this->issueToken($user);

        return $this->success([
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 'Login berhasil');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success(null, 'Logout berhasil');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success($this->userPayload($request->user()), 'OK');
    }

    /**
     * Terbitkan token Sanctum dengan masa berlaku sesuai config
     * (AUTH_TOKEN_TTL_DAYS, default 7 hari). Setelah itu token ditolak
     * otomatis oleh Sanctum dan user harus login ulang.
     */
    protected function issueToken(User $user): string
    {
        $ttlDays = max(1, (int) config('auth.token_ttl_days', 7));

        return $user->createToken('api', ['*'], now()->addDays($ttlDays))->plainTextToken;
    }

    protected function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status?->value,
        ];
    }
}
