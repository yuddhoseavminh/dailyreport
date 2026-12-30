<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\SalesReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SalesReport> */
class SalesReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'created_by' => User::factory(),
            'report_date' => today()->format('Y-m-d'),
            'sales_revenue' => '125.50',
            'revenue_currency' => 'USD',
            'total_receipts' => 20,
            'online_receipts' => 5,
        ];
    }
}
