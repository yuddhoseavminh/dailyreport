<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'name', 'run_time', 'timezone', 'is_active', 'last_period', 'last_run_at', 'last_status', 'last_message'])]
class ReportSchedule extends Model
{
    public const DAILY = 'DAILY';

    public const MONTHLY = 'MONTHLY';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }
}
