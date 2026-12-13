<?php

namespace App\Enums;

enum NotificationType: string
{
    case DailyConsolidated = 'DAILY_CONSOLIDATED';
    case DailyBranch = 'DAILY_BRANCH';
    case MonthlyBranch = 'MONTHLY_BRANCH';

    /** The report type a Telegram group must subscribe to in order to receive this notification. */
    public function reportType(): string
    {
        return $this === self::MonthlyBranch ? 'MONTHLY' : 'DAILY';
    }
}
