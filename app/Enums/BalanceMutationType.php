<?php

namespace App\Enums;

enum BalanceMutationType: string
{
    case Credit = 'credit';
    case Debit = 'debit';
}
