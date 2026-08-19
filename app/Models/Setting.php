<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public function getValueAttribute(?string $value): mixed
    {
        return json_decode($value ?? '', true) ?? $value;
    }
}
