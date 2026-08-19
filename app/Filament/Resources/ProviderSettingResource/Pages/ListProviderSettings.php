<?php

namespace App\Filament\Resources\ProviderSettingResource\Pages;

use App\Filament\Resources\ProviderSettingResource;
use App\Services\ProviderSettingsService;
use Filament\Resources\Pages\ListRecords;

class ListProviderSettings extends ListRecords
{
    protected static string $resource = ProviderSettingResource::class;
}
