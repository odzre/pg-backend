<?php

namespace App\Models;

use App\Enums\ProviderEnvironment;
use Illuminate\Database\Eloquent\Model;

class ProviderSetting extends Model
{
    protected $fillable = [
        'environment',
        'base_url',
        'client_id',
        'client_secret',
        'partner_id',
        'channel_id',
        'private_key',
        'public_key',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'environment' => ProviderEnvironment::class,
            'is_active' => 'boolean',
            'client_secret' => 'encrypted',
            'private_key' => 'encrypted',
            'public_key' => 'encrypted',
        ];
    }
}
