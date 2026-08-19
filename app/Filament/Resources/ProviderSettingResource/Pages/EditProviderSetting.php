<?php

namespace App\Filament\Resources\ProviderSettingResource\Pages;

use App\Filament\Resources\ProviderSettingResource;
use App\Services\ProviderSettingsService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProviderSetting extends EditRecord
{
    protected static string $resource = ProviderSettingResource::class;

    protected function afterSave(): void
    {
        app(ProviderSettingsService::class)->clearCache();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
