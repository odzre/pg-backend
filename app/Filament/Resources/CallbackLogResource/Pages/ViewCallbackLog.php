<?php

namespace App\Filament\Resources\CallbackLogResource\Pages;

use App\Filament\Resources\CallbackLogResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewCallbackLog extends ViewRecord
{
    protected static string $resource = CallbackLogResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\TextEntry::make('provider'),
            Infolists\Components\TextEntry::make('endpoint'),
            Infolists\Components\TextEntry::make('signature_valid')->badge(),
            Infolists\Components\TextEntry::make('status_code'),
            Infolists\Components\TextEntry::make('created_at')->dateTime(),
            Infolists\Components\TextEntry::make('payload')
                ->state(fn ($record) => $record->payload ? json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '-')
                ->columnSpanFull(),
        ]);
    }
}
