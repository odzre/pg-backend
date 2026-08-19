<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\User;
use App\Support\GeneratedApiKey;
use Illuminate\Support\Str;

/**
 * Generates, validates and revokes public API keys.
 *
 * Keys are stored hashed (SHA-256); the plain text is only shown once at
 * generation time. An optional secret key is generated for HMAC request
 * signing and stored encrypted.
 */
class ApiKeyService
{
    public const KEY_LENGTH = 16;

    public const SECRET_LENGTH = 32;

    public function generate(User $user): GeneratedApiKey
    {
        $plainKey = Str::random(self::KEY_LENGTH);
        $plainSecret = Str::random(self::SECRET_LENGTH);

        $apiKey = ApiKey::create([
            'user_id' => $user->id,
            'key_hash' => $this->hash($plainKey),
            'key_preview' => $this->preview($plainKey),
            'secret_key' => $plainSecret,
            'is_active' => true,
        ]);

        return new GeneratedApiKey($apiKey, $plainKey, $plainSecret);
    }

    public function regenerate(ApiKey $apiKey): GeneratedApiKey
    {
        $plainKey = Str::random(self::KEY_LENGTH);
        $plainSecret = Str::random(self::SECRET_LENGTH);

        $apiKey->update([
            'key_hash' => $this->hash($plainKey),
            'key_preview' => $this->preview($plainKey),
            'secret_key' => $plainSecret,
            'is_active' => true,
            'last_used_at' => null,
        ]);

        return new GeneratedApiKey($apiKey, $plainKey, $plainSecret);
    }

    public function revoke(ApiKey $apiKey): ApiKey
    {
        $apiKey->update(['is_active' => false]);

        return $apiKey;
    }

    public function findValid(string $plainKey): ?ApiKey
    {
        return ApiKey::query()
            ->where('key_hash', $this->hash($plainKey))
            ->where('is_active', true)
            ->first();
    }

    public function markUsed(ApiKey $apiKey): void
    {
        $apiKey->forceFill(['last_used_at' => now()])->save();
    }

    public function hash(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    public function preview(string $plainKey): string
    {
        return substr($plainKey, 0, 4).'...'.substr($plainKey, -4);
    }
}
