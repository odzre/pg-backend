<?php

namespace App\Filament\Resources\ProviderSettingResource\Pages;

use App\Filament\Resources\ProviderSettingResource;
use App\Services\ProviderSettingsService;
use Filament\Resources\Pages\CreateRecord;

class CreateProviderSetting extends CreateRecord
{
    protected static string $resource = ProviderSettingResource::class;

    protected function afterCreate(): void
    {
        app(ProviderSettingsService::class)->clearCache();
    }
}
