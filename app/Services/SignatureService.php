<?php

namespace App\Services;

use App\Exceptions\SignatureException;

/**
 * Handles SNAP-compliant request signing and verification.
 *
 * Asymmetric signature (RSA-SHA256) is used only for the access-token request.
 * Symmetric signature (HMAC-SHA512) is used for all transaction requests and
 * for verifying incoming callback signatures.
 *
 * String-to-sign format (SNAP standard):
 *   {HTTP_METHOD}:{ENDPOINT_URL}:{ACCESS_TOKEN}:{SHA256_HEX_LOWERCASE_OF_BODY}:{TIMESTAMP}
 *
 * For callback verification the ACCESS_TOKEN component is an empty string.
 */
class SignatureService
{
    /**
     * Build the string-to-sign used by both signature schemes.
     */
    public function generateStringToSign(
        string $httpMethod,
        string $endpointPath,
        string $accessToken,
        string $jsonBody,
        string $timestamp,
    ): string {
        $bodyHash = strtolower(hash('sha256', $jsonBody));

        return implode(':', [
            strtoupper($httpMethod),
            $endpointPath,
            $accessToken,
            $bodyHash,
            $timestamp,
        ]);
    }

    /**
     * Generate the asymmetric signature (RSA-SHA256 + base64).
     */
    public function signAsymmetric(string $stringToSign, string $privateKey): string
    {
        $key = openssl_pkey_get_private($privateKey);

        if ($key === false) {
            throw new SignatureException('Unable to parse the private key.');
        }

        if (! openssl_sign($stringToSign, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new SignatureException('Failed to generate the asymmetric signature.');
        }

        return base64_encode($signature);
    }

    /**
     * Generate the symmetric signature (HMAC-SHA512 + base64).
     */
    public function signSymmetric(string $stringToSign, string $clientSecret): string
    {
        return base64_encode(hash_hmac('sha512', $stringToSign, $clientSecret, true));
    }

    /**
     * Verify a symmetric signature in constant time.
     */
    public function verifySymmetric(string $stringToSign, string $clientSecret, string $signature): bool
    {
        $expected = $this->signSymmetric($stringToSign, $clientSecret);

        return hash_equals($expected, $signature);
    }
}
