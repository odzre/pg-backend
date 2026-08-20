<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\CallbackLog;
use App\Models\Transaction;
use App\Services\PaymentGatewayService;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook tunggal untuk seluruh channel pembayaran (qris, va, emoney).
 *
 * POST /api/v2/webhook — dipanggil oleh provider. Keabsahan diverifikasi
 * lewat signature (X-SIGNATURE + X-TIMESTAMP) sebelum data diproses, dan
 * pemrosesan bersifat idempotent (aman terhadap retry provider).
 */
class WebhookController extends Controller
{
    public function __construct(
        protected PaymentGatewayService $gateway,
        protected TransactionService $transactions,
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = $request->all();
        $endpoint = (string) config('payment.callback.path', '/api/v2/webhook');

        $timestamp = (string) $request->header('X-TIMESTAMP', '');
        $signature = (string) $request->header('X-SIGNATURE', '');

        $valid = $this->gateway->verifyCallbackSignature($endpoint, $rawBody, $timestamp, $signature);

        $channel = $this->detectChannel($payload);

        CallbackLog::create([
            'provider' => 'snap',
            'endpoint' => $endpoint.' ('.$channel.')',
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

    /**
     * Deteksi channel pembayaran dari payload; fallback ke metode
     * transaksi tersimpan, lalu default qris.
     */
    protected function detectChannel(array $payload): string
    {
        $explicit = strtolower((string) (
            $payload['paymentMethod']
            ?? $payload['payment_method']
            ?? $payload['channel']
            ?? ''
        ));

        if (in_array($explicit, ['qris', 'va', 'emoney'], true)) {
            return $explicit;
        }

        $partnerReferenceNo = (string) ($payload['partnerReferenceNo'] ?? '');

        if ($partnerReferenceNo !== '') {
            $method = Transaction::query()
                ->where('partner_reference_no', $partnerReferenceNo)
                ->value('payment_method');

            if ($method !== null) {
                return $method->value;
            }
        }

        return 'qris';
    }
}
