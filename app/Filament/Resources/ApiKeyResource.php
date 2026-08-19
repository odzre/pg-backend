<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ApiKeyResource\Pages;
use App\Models\ApiKey;
use App\Services\ApiKeyService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationGroup = 'Manajemen';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->label('User')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('key_preview')->label('Preview'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                Tables\Columns\TextColumn::make('last_used_at')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('is_active')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Nonaktif',
                    ]),
            ])
            ->headerActions([
                Tables\Actions\Action::make('generate')
                    ->label('Generate Key')
                    ->icon('heroicon-o-plus')
                    ->form([
                        Forms\Components\Select::make('user_id')
                            ->label('User')
                            ->relationship('user', 'email')
                            ->searchable()
                            ->preload()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $user = \App\Models\User::findOrFail($data['user_id']);
                        $generated = app(ApiKeyService::class)->generate($user);

                        Notification::make()
                            ->title('API key dibuat')
                            ->body("Key: {$generated->plainKey}\nSecret: {$generated->plainSecret}")
                            ->persistent()
                            ->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('regenerate')
                    ->label('Regenerate')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->action(function (ApiKey $record): void {
                        $generated = app(ApiKeyService::class)->regenerate($record);

                        Notification::make()
                            ->title('API key diperbarui')
                            ->body("Key: {$generated->plainKey}\nSecret: {$generated->plainSecret}")
                            ->persistent()
                            ->send();
                    }),
                Tables\Actions\Action::make('toggle')
                    ->label(fn (ApiKey $record): string => $record->is_active ? 'Revoke' : 'Activate')
                    ->icon(fn (ApiKey $record): string => $record->is_active ? 'heroicon-o-lock-closed' : 'heroicon-o-lock-open')
                    ->color(fn (ApiKey $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(function (ApiKey $record): void {
                        $record->update(['is_active' => ! $record->is_active]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApiKeys::route('/'),
        ];
    }
}
