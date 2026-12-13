<?php

namespace Database\Seeders;

use App\Models\ProductUnit;
use App\Models\ReportSchedule;
use Illuminate\Database\Seeder;

/** Reference data required for the system to operate (not business data). */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Piece', 'name_km' => 'ដុំ', 'symbol' => 'pcs'],
            ['name' => 'Box', 'name_km' => 'ប្រអប់', 'symbol' => 'box'],
            ['name' => 'Set', 'name_km' => 'ឈុត', 'symbol' => 'set'],
            ['name' => 'Pack', 'name_km' => 'កញ្ចប់', 'symbol' => 'pack'],
        ] as $unit) {
            ProductUnit::firstOrCreate(['name' => $unit['name']], $unit);
        }

        ReportSchedule::firstOrCreate(['type' => ReportSchedule::DAILY], [
            'name' => 'Daily Telegram report', 'run_time' => '21:00', 'timezone' => 'Asia/Phnom_Penh', 'is_active' => true,
        ]);
        ReportSchedule::firstOrCreate(['type' => ReportSchedule::MONTHLY], [
            'name' => 'Monthly branch Telegram report (last day of month)', 'run_time' => '21:30',
            'timezone' => 'Asia/Phnom_Penh', 'is_active' => true,
        ]);
    }
}
