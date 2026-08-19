<?php

namespace App\Services;

use App\Models\ProviderSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves the active upstream provider configuration.
 *
 * Values stored in the `provider_settings` table (managed from the admin
 * panel) take precedence over the environment-based defaults in
 * `config/payment.php`. The resolved values are cached in Redis and must be
 * invalidated whenever the admin changes the settings.
 */
class ProviderSettingsService
{
    public function resolve(): array
    {
        $model = $this->model();
        $config = (array) config('payment.provider', []);

        return [
            'environment' => $model?->environment?->value ?? ($config['environment'] ?? 'sandbox'),
            'base_url' => $model?->base_url ?? ($config['base_url'] ?? ''),
            'client_id' => $model?->client_id ?? ($config['client_id'] ?? ''),
            'client_secret' => $model?->client_secret ?? ($config['client_secret'] ?? ''),
            'partner_id' => $model?->partner_id ?? ($config['partner_id'] ?? ''),
            'channel_id' => $model?->channel_id ?? ($config['channel_id'] ?? ''),
            'private_key' => $model?->private_key ?? ($config['private_key'] ?? ''),
            'public_key' => $model?->public_key ?? ($config['public_key'] ?? ''),
        ];
    }

    public function model(): ?ProviderSetting
    {
        return Cache::remember('payment:provider_settings', 300, function () {
            return ProviderSetting::where('is_active', true)->latest('id')->first();
        });
    }

    public function clearCache(): void
    {
        Cache::forget('payment:provider_settings');
    }
}
