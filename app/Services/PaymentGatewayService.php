<?php

namespace App\Services;

use App\Exceptions\GatewayException;
use App\Models\ProviderToken;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generic wrapper around the upstream SNAP payment provider.
 *
 * Responsibilities:
 *  - Access-token management (Redis cache with auto-refresh + DB backup).
 *  - Signature generation (delegated to SignatureService).
 *  - HTTP client wrapper for all provider endpoints with request/response logging.
 *  - QR MPM generate / status inquiry / callback signature verification.
 *
 * The provider's brand name is deliberately kept out of this class and out of
 * any client-facing surface.
 */
class PaymentGatewayService
{
    public function __construct(
        protected readonly SignatureService $signature,
        protected readonly ProviderSettingsService $settings,
    ) {
    }

    // ---------------------------------------------------------------------
    // Access token
    // ---------------------------------------------------------------------

    public function getAccessToken(): string
    {
        $cacheKey = (string) config('payment.provider.token_cache_key', 'payment:access_token');

        $token = Cache::get($cacheKey);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        return $this->refreshAccessToken();
    }

    public function refreshAccessToken(): string
    {
        $conf = $this->settings->resolve();
        $path = (string) config('payment.provider.endpoints.access_token');
        $timestamp = $this->timestamp();

        $body = json_encode(['grantType' => 'client_credentials']);

        $stringToSign = $this->signature->generateStringToSign('POST', $path, '', $body, $timestamp);
        $signature = $this->signature->signAsymmetric($stringToSign, (string) $conf['private_key']);

        $headers = [
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-CLIENT-KEY' => (string) $conf['client_id'],
            'X-SIGNATURE' => $signature,
        ];

        $response = $this->send('post', $path, $body, $headers);

        $accessToken = $response['accessToken'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new GatewayException('Unable to retrieve an access token from the payment gateway.', response: $response);
        }

        $expiresIn = (int) ($response['expiresIn'] ?? 900);
        $tokenType = (string) ($response['tokenType'] ?? 'Bearer');

        $this->cacheToken($accessToken, $expiresIn);
        $this->persistToken($accessToken, $tokenType, $expiresIn);

        return $accessToken;
    }

    protected function cacheToken(string $token, int $expiresIn): void
    {
        $buffer = (int) config('payment.provider.token_ttl_buffer', 60);
        $ttl = max(60, $expiresIn - $buffer);

        Cache::put(
            (string) config('payment.provider.token_cache_key', 'payment:access_token'),
            $token,
            $ttl,
        );
    }

    protected function persistToken(string $token, string $tokenType, int $expiresIn): void
    {
        ProviderToken::create([
            'access_token' => $token,
            'token_type' => $tokenType,
            'expires_at' => now()->addSeconds($expiresIn),
        ]);
    }

    // ---------------------------------------------------------------------
    // QR MPM (primary method)
    // ---------------------------------------------------------------------

    /**
     * Generate a QRIS payment QR.
     *
     * $payload must already contain the SNAP-shaped body, e.g.:
     *   ['partnerReferenceNo' => ..., 'amount' => ['value' => '10000.00', 'currency' => 'IDR'], 'additionalInfo' => [...]]
     */
    public function generateQris(array $payload): array
    {
        $path = (string) config('payment.provider.endpoints.generate_qris');
        $body = json_encode($payload);

        $response = $this->send('post', $path, $body, ['Content-Type' => 'application/json'], true);

        if (! $this->isSuccessful($response)) {
            throw new GatewayException('Failed to generate the payment QR.', response: $response);
        }

        return $response;
    }

    /**
     * Inquire the status of a QRIS transaction.
     */
    public function inquiryQrisStatus(string $partnerReferenceNo, ?string $originalReferenceNo = null, array $amount = []): array
    {
        $path = (string) config('payment.provider.endpoints.inquiry_qris');

        $payload = [
            'partnerReferenceNo' => $partnerReferenceNo,
            'originalReferenceNo' => $originalReferenceNo ?: $partnerReferenceNo,
            'serviceCode' => (string) config('payment.provider.service_codes.qris', '54'),
        ];

        if ($amount !== []) {
            $payload['amount'] = $amount;
        }

        $payload['additionalInfo'] = [];

        return $this->send('post', $path, json_encode($payload), ['Content-Type' => 'application/json'], true);
    }

    // ---------------------------------------------------------------------
    // Virtual Account (optional)
    // ---------------------------------------------------------------------

    public function createVirtualAccount(array $payload): array
    {
        $path = (string) config('payment.provider.endpoints.create_va');

        return $this->send('post', $path, json_encode($payload), ['Content-Type' => 'application/json'], true);
    }

    public function inquiryVaStatus(array $payload): array
    {
        $path = (string) config('payment.provider.endpoints.inquiry_va');

        return $this->send('post', $path, json_encode($payload), ['Content-Type' => 'application/json'], true);
    }

    // ---------------------------------------------------------------------
    // E-money (optional)
    // ---------------------------------------------------------------------

    public function createEmoney(array $payload): array
    {
        $path = (string) config('payment.provider.endpoints.create_emoney');

        return $this->send('post', $path, json_encode($payload), ['Content-Type' => 'application/json'], true);
    }

    public function inquiryEmoneyStatus(array $payload): array
    {
        $path = (string) config('payment.provider.endpoints.inquiry_emoney');

        return $this->send('post', $path, json_encode($payload), ['Content-Type' => 'application/json'], true);
    }

    // ---------------------------------------------------------------------
    // Callback verification
    // ---------------------------------------------------------------------

    /**
     * Verify an incoming callback's symmetric signature.
     *
     * $endpointPath is the callback path as registered with the provider
     * (e.g. /api/v1/webhook/qris/callback). The raw request body must be used
     * verbatim so the body hash matches what the provider signed.
     */
    public function verifyCallbackSignature(
        string $endpointPath,
        string $rawBody,
        string $timestamp,
        string $signature,
    ): bool {
        $secret = (string) $this->settings->resolve()['client_secret'];
        $stringToSign = $this->signature->generateStringToSign('POST', $endpointPath, '', $rawBody, $timestamp);

        return $this->signature->verifySymmetric($stringToSign, $secret, $signature);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Format an amount as a 2-decimal string as expected by SNAP.
     */
    public function formatAmount(float|int|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    /**
     * Timestamp in Jakarta timezone, ISO8601 with +07:00 offset.
     */
    public function timestamp(?Carbon $date = null): string
    {
        $date = $date ?: now();

        return $date->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }

    protected function isSuccessful(array $response): bool
    {
        $code = (string) ($response['responseCode'] ?? '');
        $successCodes = (array) config('payment.provider.success_codes', ['200']);

        foreach ($successCodes as $prefix) {
            if (str_starts_with($code, (string) $prefix)) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------------
    // HTTP transport
    // ---------------------------------------------------------------------

    protected function send(
        string $method,
        string $path,
        string $body,
        array $headers = [],
        bool $withAuth = false,
    ): array {
        $conf = $this->settings->resolve();
        $url = rtrim((string) $conf['base_url'], '/').$path;
        $timestamp = $this->timestamp();

        if ($withAuth) {
            $accessToken = $this->getAccessToken();

            $headers['Authorization'] = 'Bearer '.$accessToken;
            $headers['X-TIMESTAMP'] = $timestamp;
            $headers['X-PARTNER-ID'] = (string) $conf['partner_id'];
            $headers['CHANNEL-ID'] = (string) $conf['channel_id'];
            $headers['X-EXTERNAL-ID'] = (string) Str::uuid();

            $stringToSign = $this->signature->generateStringToSign($method, $path, $accessToken, $body, $timestamp);
            $headers['X-SIGNATURE'] = $this->signature->signSymmetric($stringToSign, (string) $conf['client_secret']);
        }

        $response = Http::timeout((int) config('payment.provider.timeout', 30))
            ->connectTimeout((int) config('payment.provider.connect_timeout', 10))
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->send($method, $url);

        $this->log($method, $url, $headers, $body, $response);

        if ($response->failed()) {
            throw new GatewayException(
                'The payment gateway returned an error.',
                $response->status(),
                $response->json(),
            );
        }

        return $response->json() ?? [];
    }

    protected function log(string $method, string $url, array $headers, string $body, Response $response): void
    {
        Log::channel('gateway')->debug('Payment gateway request', [
            'method' => $method,
            'url' => $url,
            'headers' => $this->redact($headers),
            'body' => $body,
            'status' => $response->status(),
            'response' => $response->json(),
        ]);
    }

    protected function redact(array $headers): array
    {
        foreach (['X-SIGNATURE', 'Authorization', 'X-CLIENT-KEY'] as $key) {
            if (isset($headers[$key])) {
                $headers[$key] = '[REDACTED]';
            }
        }

        return $headers;
    }
}
