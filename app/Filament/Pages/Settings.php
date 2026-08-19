<?php

namespace App\Filament\Pages;

use App\Services\SettingsService;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->load());
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Pengaturan Umum')
                    ->schema([
                        Forms\Components\TextInput::make('site.name')->label('Nama Website'),
                        Forms\Components\TextInput::make('site.meta_title')->label('Meta Title'),
                        Forms\Components\Textarea::make('site.description')->label('Deskripsi')->rows(3),
                        Forms\Components\TextInput::make('site.logo')->label('URL Logo'),
                        Forms\Components\TextInput::make('site.favicon')->label('URL Favicon'),
                        Forms\Components\TextInput::make('site.contact_email')->label('Email Kontak')->email(),
                        Forms\Components\TextInput::make('site.contact_phone')->label('Telepon Kontak'),
                    ])->columns(2),
                Forms\Components\Section::make('Pengaturan Pembayaran')
                    ->schema([
                        Forms\Components\Select::make('payment.fee_type')
                            ->label('Tipe Fee Admin')
                            ->options([
                                'percentage' => 'Persentase',
                                'fixed' => 'Nominal Tetap',
                            ])
                            ->default('percentage')
                            ->required(),
                        Forms\Components\TextInput::make('payment.fee_value')
                            ->label('Nilai Fee')
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Forms\Components\TextInput::make('settlement.schedule_time')
                            ->label('Jam Settlement (HH:MM)')
                            ->placeholder('01:00')
                            ->default('01:00'),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $service = app(SettingsService::class);

        foreach ($this->form->getState() as $group) {
            foreach ($group as $key => $value) {
                $service->set($key, $value);
            }
        }

        Notification::make()->title('Pengaturan disimpan')->success()->send();
    }

    protected function load(): array
    {
        $service = app(SettingsService::class);

        return [
            'site' => [
                'name' => $service->get('site.name'),
                'meta_title' => $service->get('site.meta_title'),
                'description' => $service->get('site.description'),
                'logo' => $service->get('site.logo'),
                'favicon' => $service->get('site.favicon'),
                'contact_email' => $service->get('site.contact_email'),
                'contact_phone' => $service->get('site.contact_phone'),
            ],
            'payment' => [
                'fee_type' => $service->get('payment.fee_type', config('payment.fee.type', 'percentage')),
                'fee_value' => $service->get('payment.fee_value', config('payment.fee.value', 0)),
            ],
            'settlement' => [
                'schedule_time' => $service->get('settlement.schedule_time', config('payment.settlement.schedule_time', '01:00')),
            ],
        ];
    }
}
