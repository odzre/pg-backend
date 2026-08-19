<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Reads and writes application settings stored in the key-value `settings`
 * table. Values are cached in Redis and invalidated on write.
 */
class SettingsService
{
    public function all(): array
    {
        return Cache::remember('app:settings', 300, function () {
            return Setting::query()->pluck('value', 'key')
                ->map(fn ($value) => json_decode($value ?? '', true) ?? $value)
                ->all();
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => json_encode($value)],
        );

        Cache::forget('app:settings');
    }

    public function flush(): void
    {
        Cache::forget('app:settings');
    }
}
