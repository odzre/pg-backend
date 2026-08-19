<?php

namespace App\Filament\Resources\ActivityLogResource\Pages;

use App\Filament\Resources\ActivityLogResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewActivityLog extends ViewRecord
{
    protected static string $resource = ActivityLogResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\TextEntry::make('user.email')->label('User'),
            Infolists\Components\TextEntry::make('method'),
            Infolists\Components\TextEntry::make('endpoint'),
            Infolists\Components\TextEntry::make('ip_address'),
            Infolists\Components\TextEntry::make('status_code'),
            Infolists\Components\TextEntry::make('created_at')->dateTime(),
            Infolists\Components\TextEntry::make('payload')
                ->state(fn ($record) => $record->payload ? json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '-')
                ->columnSpanFull(),
        ]);
    }
}
