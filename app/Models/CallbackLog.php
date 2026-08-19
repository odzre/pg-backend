<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CallbackLog extends Model
{
    protected $fillable = [
        'provider',
        'endpoint',
        'payload',
        'signature_valid',
        'status_code',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'status_code' => 'integer',
        ];
    }
}
