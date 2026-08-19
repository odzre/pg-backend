<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CallbackLog;
use App\Services\PaymentGatewayService;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives payment callbacks from the provider.
 *
 * Callbacks are authenticated by validating the symmetric signature before
 * any data is processed. Processing is idempotent (the provider retries up to
 * 3 times for the same partner reference).
 */
class WebhookController extends Controller
{
    public function __construct(
        protected PaymentGatewayService $gateway,
        protected TransactionService $transactions,
    ) {
    }

    public function qris(Request $request): JsonResponse
    {
        return $this->handle($request, 'qris');
    }

    public function va(Request $request): JsonResponse
    {
        return $this->handle($request, 'va');
    }

    public function emoney(Request $request): JsonResponse
    {
        return $this->handle($request, 'emoney');
    }

    protected function handle(Request $request, string $channel): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = $request->all();
        $endpoint = (string) config("payment.callback.{$channel}_path");

        $timestamp = (string) $request->header('X-TIMESTAMP', '');
        $signature = (string) $request->header('X-SIGNATURE', '');

        $valid = $this->gateway->verifyCallbackSignature($endpoint, $rawBody, $timestamp, $signature);

        CallbackLog::create([
            'provider' => 'snap',
            'endpoint' => $endpoint,
            'payload' => $payload,
            'signature_valid' => $valid,
            'status_code' => $valid ? 200 : 401,
        ]);

        if (! $valid) {
            Log::warning('Callback signature tidak valid.', ['endpoint' => $endpoint]);

            return response()->json([
                'success' => false,
                'message' => 'Signature tidak valid.',
                'errors' => null,
            ], 401);
        }

        try {
            $this->transactions->processCallback($channel, $payload);
        } catch (\Throwable $e) {
            Log::error('Gagal memproses callback.', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses callback.',
                'errors' => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => null,
        ]);
    }
}
