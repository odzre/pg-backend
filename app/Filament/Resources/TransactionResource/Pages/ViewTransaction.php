<?php

namespace App\Filament\Resources\TransactionResource\Pages;

use App\Filament\Resources\TransactionResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewTransaction extends ViewRecord
{
    protected static string $resource = TransactionResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Informasi Transaksi')
                ->schema([
                    Infolists\Components\TextEntry::make('reference'),
                    Infolists\Components\TextEntry::make('partner_reference_no'),
                    Infolists\Components\TextEntry::make('user.email')->label('User'),
                    Infolists\Components\TextEntry::make('payment_method'),
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('amount')->money('IDR'),
                    Infolists\Components\TextEntry::make('fee')->money('IDR'),
                    Infolists\Components\TextEntry::make('net_amount')->money('IDR'),
                    Infolists\Components\TextEntry::make('paid_at')->dateTime(),
                    Infolists\Components\TextEntry::make('expired_at')->dateTime(),
                ])->columns(3),
            Infolists\Components\Section::make('QR / VA')
                ->schema([
                    Infolists\Components\TextEntry::make('qr_content')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('qr_url')->url(fn (?string $state) => $state)->columnSpanFull(),
                    Infolists\Components\TextEntry::make('virtual_account_no')->placeholder('-'),
                ])->columns(2),
            Infolists\Components\Section::make('Raw Response Provider')
                ->schema([
                    Infolists\Components\TextEntry::make('raw_response')
                        ->state(fn ($record) => $record->raw_response ? json_encode($record->raw_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '-')
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
