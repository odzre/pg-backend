<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProviderSettingResource\Pages;
use App\Models\ProviderSetting;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class ProviderSettingResource extends Resource
{
    protected static ?string $model = ProviderSetting::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Pengaturan';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('environment')
                ->options([
                    'sandbox' => 'Sandbox',
                    'production' => 'Production',
                ])
                ->default('sandbox')
                ->required(),
            Forms\Components\TextInput::make('base_url')
                ->url()
                ->required(),
            Forms\Components\TextInput::make('client_id')->required(),
            Forms\Components\TextInput::make('client_secret')
                ->password()
                ->revealable(),
            Forms\Components\TextInput::make('partner_id'),
            Forms\Components\TextInput::make('channel_id'),
            Forms\Components\Textarea::make('private_key')
                ->rows(6)
                ->helperText('Private key RSA (PEM) untuk signature asymmetric.'),
            Forms\Components\Textarea::make('public_key')
                ->rows(6)
                ->helperText('Public key RSA (PEM) yang didaftarkan ke provider.'),
            Forms\Components\Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('environment')->badge(),
                Tables\Columns\TextColumn::make('base_url')->searchable(),
                Tables\Columns\TextColumn::make('client_id'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('activate')
                    ->label('Jadikan Aktif')
                    ->icon('heroicon-o-check-circle')
                    ->requiresConfirmation()
                    ->visible(fn (ProviderSetting $record): bool => ! $record->is_active)
                    ->action(function (ProviderSetting $record): void {
                        DB::transaction(function () use ($record) {
                            ProviderSetting::query()->whereKeyNot($record->id)->update(['is_active' => false]);
                            $record->update(['is_active' => true]);
                        });

                        \App\Services\ProviderSettingsService::clearCache();

                        Notification::make()->title('Konfigurasi diaktifkan')->success()->send();
                    }),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProviderSettings::route('/'),
            'create' => Pages\CreateProviderSetting::route('/create'),
            'edit' => Pages\EditProviderSetting::route('/{record}/edit'),
        ];
    }
}
