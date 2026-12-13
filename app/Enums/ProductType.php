<?php

namespace App\Enums;

enum ProductType: string
{
    case Purchased = 'PURCHASED';
    case Free = 'FREE';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
