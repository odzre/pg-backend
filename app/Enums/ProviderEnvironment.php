<?php

namespace App\Enums;

enum ProviderEnvironment: string
{
    case Sandbox = 'sandbox';
    case Production = 'production';
}
