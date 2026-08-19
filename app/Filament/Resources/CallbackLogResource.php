<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CallbackLogResource\Pages;
use App\Models\CallbackLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CallbackLogResource extends Resource
{
    protected static ?string $model = CallbackLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Log';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('provider'),
                Tables\Columns\TextColumn::make('endpoint')->searchable(),
                Tables\Columns\IconColumn::make('signature_valid')
                    ->label('Signature')
                    ->boolean()
                    ->trueIcon('heroicon-o-shield-check')
                    ->falseIcon('heroicon-o-shield-exclamation'),
                Tables\Columns\TextColumn::make('status_code'),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('signature_valid')
                    ->options([
                        1 => 'Valid',
                        0 => 'Invalid',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCallbackLogs::route('/'),
            'view' => Pages\ViewCallbackLog::route('/{record}'),
        ];
    }
}
