<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Wallet;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        Wallet::query()->firstOrCreate(
            ['user_id' => $this->record->id],
            ['balance' => '0.00'],
        );
    }
}
