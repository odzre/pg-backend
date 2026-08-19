<?php

namespace Tests\Unit;

use App\Exceptions\SignatureException;
use App\Services\SignatureService;
use PHPUnit\Framework\TestCase;

class SignatureServiceTest extends TestCase
{
    private SignatureService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new SignatureService();
    }

    public function test_generate_string_to_sign(): void
    {
        $body = '{"grantType":"client_credentials"}';
        $timestamp = '2026-08-19T12:00:00+07:00';

        $stringToSign = $this->service->generateStringToSign(
            'POST',
            '/snap/v1.0/access-token/b2b',
            '',
            $body,
            $timestamp,
        );

        $expectedHash = strtolower(hash('sha256', $body));

        $this->assertSame(
            'POST:/snap/v1.0/access-token/b2b::'.$expectedHash.':'.$timestamp,
            $stringToSign,
        );
    }

    public function test_symmetric_signature_roundtrip(): void
    {
        $stringToSign = 'POST:/snap/v1.0/qr/qr-mpm-generate:token:abc123:2026-08-19T12:00:00+07:00';
        $secret = 'client-secret';

        $signature = $this->service->signSymmetric($stringToSign, $secret);

        $this->assertTrue($this->service->verifySymmetric($stringToSign, $secret, $signature));
        $this->assertFalse($this->service->verifySymmetric($stringToSign, 'wrong-secret', $signature));
        $this->assertFalse($this->service->verifySymmetric('tampered-string', $secret, $signature));
    }

    public function test_asymmetric_signature_can_be_verified_with_public_key(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKeyPem);

        $stringToSign = 'POST:/snap/v1.0/access-token/b2b::hash:2026-08-19T12:00:00+07:00';

        $signature = $this->service->signAsymmetric($stringToSign, $privateKeyPem);

        $publicKey = openssl_pkey_get_details($key)['key'];

        $this->assertSame(
            1,
            openssl_verify($stringToSign, base64_decode($signature), $publicKey, OPENSSL_ALGO_SHA256),
        );
    }

    public function test_asymmetric_signature_rejects_invalid_private_key(): void
    {
        $this->expectException(SignatureException::class);

        $this->service->signAsymmetric('string-to-sign', 'not-a-valid-key');
    }
}
