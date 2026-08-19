<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Models\User;
use App\Services\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates public API requests via the X-API-KEY header.
 *
 * - Matches the provided key against the hashed value in the database.
 * - Rejects invalid/inactive keys with 401.
 * - Applies per-key rate limiting (60 requests/minute) via Redis.
 * - Logs every attempt (success/failure) to the activity_logs table.
 */
class VerifyApiKey
{
    protected const MAX_ATTEMPTS = 60;

    protected const DECAY_SECONDS = 60;

    public function __construct(protected ApiKeyService $apiKeys)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $plainKey = (string) $request->header('X-API-KEY', '');

        $limiterKey = $plainKey !== ''
            ? 'api-key:'.hash('sha256', $plainKey)
            : 'api-key:ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS)) {
            $this->log($request, null, null, 429);

            return $this->fail('Terlalu banyak permintaan, coba lagi nanti.', 429);
        }

        $apiKey = $plainKey !== '' ? $this->apiKeys->findValid($plainKey) : null;

        if (! $apiKey) {
            RateLimiter::hit($limiterKey, self::DECAY_SECONDS);
            $this->log($request, null, null, 401);

            return $this->fail('API key tidak valid.', 401);
        }

        $user = $apiKey->user;

        if (! $user || ! $user->isActive()) {
            RateLimiter::hit($limiterKey, self::DECAY_SECONDS);
            $this->log($request, $user, $apiKey, 401);

            return $this->fail('Akun tidak aktif.', 401);
        }

        RateLimiter::hit($limiterKey, self::DECAY_SECONDS);
        $this->apiKeys->markUsed($apiKey);
        $this->log($request, $user, $apiKey, 200);

        $request->setUserResolver(fn (): ?User => $user);
        $request->attributes->set('api_key', $apiKey);

        return $next($request);
    }

    protected function fail(string $message, int $status): Response
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => null,
        ], $status);
    }

    protected function log(Request $request, ?User $user, ?ApiKey $apiKey, int $status): void
    {
        ActivityLog::create([
            'user_id' => $user?->id,
            'api_key_id' => $apiKey?->id,
            'endpoint' => $request->path(),
            'method' => $request->method(),
            'ip_address' => $request->ip(),
            'status_code' => $status,
            'payload' => ['route' => $request->route()?->getName()],
        ]);
    }
}
