<?php

namespace App\Enums;

enum FreeSource: string
{
    /** Bonus units received together with purchased products. */
    case FromPurchase = 'FROM_PURCHASE';

    /** Free units from suppliers, brands, promotions or other sources. */
    case External = 'EXTERNAL';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
