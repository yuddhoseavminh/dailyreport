<?php

namespace App\Enums;

enum TelegramGroupType: string
{
    case Management = 'MANAGEMENT';
    case Branch = 'BRANCH';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
