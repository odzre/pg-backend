<?php

namespace App\Http\Middleware;

use App\Services\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates API requests using EITHER:
 *  - the X-API-KEY header (server-to-server integrations), or
 *  - a Sanctum bearer token (the merchant frontend login session).
 *
 * Resolves the authenticated user on the request in both cases.
 */
class AuthenticateApi
{
    public function __construct(protected ApiKeyService $apiKeys)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasHeader('X-API-KEY')) {
            return app(VerifyApiKey::class)->handle($request, $next);
        }

        $user = Auth::guard('sanctum')->user();

        if ($user && $user->isActive()) {
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Tidak terautentikasi.',
            'errors' => null,
        ], 401);
    }
}
