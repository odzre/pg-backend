<?php

namespace App\Support;

use App\Models\ApiKey;

/**
 * Value object returned when an API key is generated/regenerated.
 * The plain key and secret are only available in-memory at generation time.
 */
class GeneratedApiKey
{
    public function __construct(
        public readonly ApiKey $apiKey,
        public readonly string $plainKey,
        public readonly string $plainSecret,
    ) {
    }
}
