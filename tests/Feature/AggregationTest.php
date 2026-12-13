<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Report;
use App\Services\ReportAggregator;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AggregationTest extends TestCase
{
    public function test_daily_free_source_calculations_use_approved_reports_only(): void
    {
        $branch = Branch::factory()->create();
        $brand = Brand::factory()->create(['name' => 'Acme']);
        $cable = $this->product($brand);
        $date = '2026-12-01';

        $this->makeReport($branch, [
            $this->item($cable, 'PURCHASED', null, 10),
            $this->item($cable, 'FREE', 'FROM_PURCHASE', 2),
            $this->item($cable, 'FREE', 'EXTERNAL', 3),
        ], $date);
        $this->makeReport($branch, [$this->item($cable, 'PURCHASED', null, 5)], $date);
        // Pending report: must not count in official totals but is shown as pending quantity.
        $this->makeReport($branch, [$this->item($cable, 'PURCHASED', null, 100)], $date, approve: false);

        $summary = app(ReportAggregator::class)->daily(CarbonImmutable::parse($date));
        $row = $summary['branches'][0]['rows'][0];

        $this->assertEquals(15, $row['purchased']);
        $this->assertEquals(2, $row['free_from_purchase']);
        $this->assertEquals(3, $row['free_external']);
        $this->assertEquals(5, $row['total_free']);
        $this->assertEquals(20, $row['total']);
        $this->assertSame('PARTIAL', $summary['branches'][0]['status']);
        $this->assertEquals(100, $summary['branches'][0]['pending_quantity']);
        $this->assertEquals(['approved' => 2, 'pending' => 1, 'rejected' => 0, 'draft' => 0], $summary['branches'][0]['report_counts']);
    }

    public function test_branch_without_reports_is_marked_missing_not_zero(): void
    {
        $reporting = Branch::factory()->create(['name' => 'Reporting']);
        $silent = Branch::factory()->create(['name' => 'Silent']);
        Branch::factory()->create(['name' => 'Closed', 'is_active' => false]);
        $this->makeReport($reporting, [$this->item($this->product())], '2026-12-01');

        $summary = app(ReportAggregator::class)->daily(CarbonImmutable::parse('2026-12-01'));
        $statuses = collect($summary['branches'])->pluck('status', 'branch_name')->all();

        $this->assertSame(['Reporting' => 'APPROVED', 'Silent' => 'MISSING'], $statuses);
        $this->assertSame(['Silent'], $summary['status_summary']['missing_branches']);
    }

    public function test_monthly_aggregation_groups_by_brand_and_product_and_counts_missing_days(): void
    {
        $this->travelTo('2026-11-30 22:00:00');
        $branch = Branch::factory()->create();
        $brandA = Brand::factory()->create(['name' => 'A-Brand']);
        $brandB = Brand::factory()->create(['name' => 'B-Brand']);
        $p1 = $this->product($brandA);
        $p2 = $this->product($brandB);

        $this->makeReport($branch, [$this->item($p1, qty: 4), $this->item($p2, 'FREE', 'EXTERNAL', 1)], '2026-11-03');
        $this->makeReport($branch, [$this->item($p1, qty: 6), $this->item($p1, 'FREE', 'FROM_PURCHASE', 2)], '2026-11-20');
        $this->makeReport($branch, [$this->item($p1, qty: 999)], '2026-10-31'); // other month

        $summary = app(ReportAggregator::class)->monthly(CarbonImmutable::parse('2026-11-01'), [$branch->id]);
        $b = $summary['branches'][0];

        $this->assertCount(2, $b['rows']);
        $this->assertSame(['A-Brand', 'B-Brand'], array_column($b['rows'], 'brand_name'));
        $this->assertEquals(10, $b['rows'][0]['purchased']);
        $this->assertEquals(2, $b['rows'][0]['free_from_purchase']);
        $this->assertEquals(1, $b['rows'][1]['free_external']);
        $this->assertEquals(['purchased' => 10, 'free_from_purchase' => 2, 'free_external' => 1, 'total_free' => 3, 'total' => 13], $b['totals']);
        $this->assertSame(2, $b['reported_days']);
        $this->assertSame(30, $b['expected_days']);
        $this->assertCount(28, $b['missing_days']);
    }

    public function test_products_without_brand_can_be_reported_and_are_grouped_as_no_brand(): void
    {
        $branch = Branch::factory()->create();
        // Brand assignments on the branch must not block brandless products.
        $branch->brands()->attach(Brand::factory()->create());
        $unbranded = Product::factory()->create(['brand_id' => null, 'name' => 'Imported Cable']);
        $staff = $this->userWithRole('staff', [$branch]);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => '2026-12-01',
            'branch_id' => $branch->id,
            'items' => [['brand_id' => null] + $this->item($unbranded, qty: 4)],
        ])->assertCreated()->assertJsonPath('data.items.0.brand_id', null);

        $report = Report::first();
        app(ReportService::class)->submit($report, $staff);
        app(ReportService::class)->approve($report, $this->userWithRole('report_approver'));

        $summary = app(ReportAggregator::class)->daily(CarbonImmutable::parse('2026-12-01'));
        $row = $summary['branches'][0]['rows'][0];
        $this->assertSame(ReportAggregator::NO_BRAND, $row['brand_name']);
        $this->assertNull($row['brand_id']);
        $this->assertEquals(4, $row['purchased']);
        $this->assertSame(ReportAggregator::NO_BRAND, $summary['brand_totals'][0]['brand_name']);
    }

    public function test_daily_and_monthly_exports_download(): void
    {
        $branch = Branch::factory()->create();
        $this->makeReport($branch, [$this->item($this->product())], today()->format('Y-m-d'));
        $gm = $this->userWithRole('general_manager');

        $this->actingAs($gm)->get('/api/summaries/daily/export?format=xlsx')->assertOk()->assertDownload();
        $this->actingAs($gm)->get('/api/summaries/monthly/export?format=pdf')->assertOk()->assertDownload();
        $this->actingAs($gm)->get('/api/report-items/export?product_type=FREE')->assertOk();

        $staff = $this->userWithRole('staff', [$branch]);
        $this->actingAs($staff)->get('/api/summaries/daily/export?format=xlsx')->assertForbidden();
    }
}
