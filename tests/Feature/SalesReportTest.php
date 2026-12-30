<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    public function test_staff_creates_sales_report_without_products_and_updates_receipts(): void
    {
        $branch = Branch::factory()->create();
        $staff = $this->userWithRole('staff', [$branch]);
        $payload = $this->payload($branch);

        $response = $this->actingAs($staff)->postJson('/api/sales-reports', $payload);

        $response->assertCreated()->assertJsonPath('data.sales_revenue', '150.75')
            ->assertJsonPath('data.total_receipts', 30)->assertJsonPath('data.online_receipts', 8)->assertJsonPath('data.in_store_receipts', 22)
            ->assertJsonPath('data.can_update', true);
        $id = $response->json('data.id');
        $this->assertDatabaseHas('sales_reports', ['id' => $id, 'created_by' => $staff->id, 'total_receipts' => 30, 'online_receipts' => 8]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sales_report.created', 'auditable_id' => $id]);
        $this->assertDatabaseCount('report_items', 0);

        unset($payload['branch_id']);
        $payload['total_receipts'] = 40;
        $payload['online_receipts'] = 10;
        $payload['sales_revenue'] = '200';
        $this->putJson("/api/sales-reports/{$id}", $payload)->assertOk()
            ->assertJsonPath('data.total_receipts', 40)->assertJsonPath('data.online_receipts', 10)->assertJsonPath('data.in_store_receipts', 30)
            ->assertJsonPath('data.sales_revenue', '200.00');
        $this->assertDatabaseHas('sales_reports', ['id' => $id, 'total_receipts' => 40, 'online_receipts' => 10]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sales_report.updated', 'auditable_id' => $id]);
    }

    public function test_duplicate_branch_and_day_are_rejected_but_other_branches_can_report(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $staff = $this->userWithRole('staff', [$branch, $other]);
        SalesReport::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($staff)->postJson('/api/sales-reports', $this->payload($branch))
            ->assertUnprocessable()->assertJsonValidationErrors('report_date');
        $this->assertDatabaseCount('sales_reports', 1);
        $this->postJson('/api/sales-reports', $this->payload($other))->assertCreated();
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidFields(): array
    {
        return [
            'negative revenue' => ['sales_revenue', '-1'],
            'excess revenue precision' => ['sales_revenue', '1.234'],
            'missing revenue' => ['sales_revenue', null],
            'revenue exceeds limit' => ['sales_revenue', '1000000000000'],
            'invalid currency' => ['revenue_currency', 'EUR'],
            'negative receipt count' => ['total_receipts', -1],
            'fractional receipt count' => ['total_receipts', 1.5],
            'negative online count' => ['online_receipts', -1],
            'online exceeds total' => ['online_receipts', 31],
            'fractional online count' => ['online_receipts', 1.5],
            'missing online count' => ['online_receipts', null],
            'invalid report date' => ['report_date', 'invalid'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_sales_fields_return_422_without_saving(string $field, mixed $value): void
    {
        $branch = Branch::factory()->create();
        $payload = $this->payload($branch);
        $payload[$field] = $value;

        $this->actingAs($this->userWithRole('staff', [$branch]))->postJson('/api/sales-reports', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('sales_reports', 0);
    }

    public function test_zero_sales_and_receipts_are_allowed_but_future_dates_are_not(): void
    {
        $this->freezeTime();
        $branch = Branch::factory()->create();
        $payload = $this->payload($branch);
        $payload['report_date'] = today()->addDay()->format('Y-m-d');
        $this->actingAs($this->userWithRole('staff', [$branch]))->postJson('/api/sales-reports', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('report_date');
        $this->assertDatabaseCount('sales_reports', 0);

        $payload = array_replace($this->payload($branch), ['sales_revenue' => '0', 'total_receipts' => 0, 'online_receipts' => 0, 'revenue_currency' => 'KHR']);
        $this->postJson('/api/sales-reports', $payload)->assertCreated()
            ->assertJsonPath('data.sales_revenue', '0.00')->assertJsonPath('data.revenue_currency', 'KHR')
            ->assertJsonPath('data.in_store_receipts', 0);
    }

    public function test_staff_only_sees_assigned_branches_and_cannot_write_other_branches(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $staff = $this->userWithRole('staff', [$branch]);
        $visible = SalesReport::factory()->create(['branch_id' => $branch->id]);
        $hidden = SalesReport::factory()->create(['branch_id' => $other->id]);

        $this->actingAs($staff)->getJson('/api/sales-reports')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)->assertJsonPath('data.0.can_update', false);
        $this->getJson('/api/sales-reports?branch_id='.$other->id)->assertForbidden();
        $this->postJson('/api/sales-reports', $this->payload($other, today()->subDay()->format('Y-m-d')))->assertForbidden();
        $this->putJson("/api/sales-reports/{$hidden->id}", [])->assertNotFound();
        $this->assertDatabaseCount('sales_reports', 2);
    }

    public function test_staff_cannot_edit_colleague_sales_but_branch_manager_can(): void
    {
        $branch = Branch::factory()->create();
        $author = $this->userWithRole('staff', [$branch]);
        $colleague = $this->userWithRole('staff', [$branch]);
        $manager = $this->userWithRole('branch_manager', [$branch]);
        $report = SalesReport::factory()->create(['branch_id' => $branch->id, 'created_by' => $author->id]);
        $payload = $this->payload($branch);
        unset($payload['branch_id']);

        $this->actingAs($colleague)->putJson("/api/sales-reports/{$report->id}", $payload)->assertForbidden();
        $this->assertDatabaseHas('sales_reports', ['id' => $report->id, 'total_receipts' => 20]);
        $this->actingAs($manager)->putJson("/api/sales-reports/{$report->id}", $payload)->assertOk();
        $this->assertDatabaseHas('sales_reports', ['id' => $report->id, 'total_receipts' => 30]);
    }

    public function test_guests_cannot_access_sales_and_viewers_cannot_create(): void
    {
        $this->getJson('/api/sales-reports')->assertUnauthorized();
        $this->postJson('/api/sales-reports', [])->assertUnauthorized();
        $viewer = $this->userWithRole('general_manager');
        $this->actingAs($viewer)->getJson('/api/sales-reports')->assertOk();
        $this->postJson('/api/sales-reports', [])->assertForbidden();
        $this->assertDatabaseCount('sales_reports', 0);
    }

    public function test_sales_history_filters_dates_and_branch(): void
    {
        $this->freezeTime();
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $date = today()->format('Y-m-d');
        $report = SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => $date]);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => today()->subDay()->format('Y-m-d')]);
        SalesReport::factory()->create(['branch_id' => $other->id, 'report_date' => $date]);

        $this->actingAs($this->userWithRole('general_manager'))
            ->getJson('/api/sales-reports?'.http_build_query(['branch_id' => $branch->id, 'from' => $date, 'to' => $date]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $report->id);
        $this->getJson('/api/sales-reports?to='.$date)->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_monthly_export_lists_every_day_and_calculates_totals_commission_and_three_month_changes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00:00'));
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $manager = $this->userWithRole('branch_manager', [$branch, $other]);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-10-01', 'total_receipts' => 10, 'online_receipts' => 2, 'sales_revenue' => '100']);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-11-01', 'total_receipts' => 20, 'online_receipts' => 4, 'sales_revenue' => '200']);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-12-01', 'total_receipts' => 8, 'online_receipts' => 3, 'sales_revenue' => '80.25']);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-12-02', 'total_receipts' => 7, 'online_receipts' => 2, 'sales_revenue' => '70.25']);
        SalesReport::factory()->create(['branch_id' => $other->id, 'report_date' => '2026-12-01', 'total_receipts' => 999]);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-09-01', 'total_receipts' => 999]);

        $response = $this->actingAs($manager)->get('/api/sales-reports/export?month=2026-12&branch_id='.$branch->id.'&page=2');

        $response->assertOk()->assertDownload('sales-reports-2026-12.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $sheets = $this->exportSheets($response);
        $rows = $sheets['Monthly sales'];
        $this->assertSame('ចំណូលប្រចាំខែ ធ្នូ ឆ្នាំ 2026', $rows[0][0]);
        $this->assertSame('សាខា: '.$branch->name, $rows[1][0]);
        $this->assertSame('ចំនួនប៊ុងសរុបប្រចាំថ្ងៃ', $this->rowNamed($rows, 'កាលបរិច្ឆេទ')[1]);
        $this->assertSame('ចំណូលលក់ប្រចាំថ្ងៃ (USD)', $this->rowNamed($rows, 'កាលបរិច្ឆេទ')[2]);
        $dates = array_values(array_filter($rows, fn (array $row): bool => preg_match('/^2026-12-\d{2}$/', (string) ($row[0] ?? '')) === 1));
        $this->assertCount(31, $dates);
        $this->assertSame(['2026-12-01', 8, 80.25, 3, 5], array_slice($dates[0], 0, 5));
        $this->assertSame('2026-12-31', $dates[30][0]);
        $this->assertCount(5, array_filter($this->rowNamed($rows, 'កាលបរិច្ឆេទ')));
        $this->assertSame(['2026-12-03'], array_values(array_filter($dates[2], fn ($value): bool => $value !== '')));
        $this->assertSame(['2026-12-31'], array_values(array_filter($dates[30], fn ($value): bool => $value !== '')));
        $this->assertSame(['Total / សរុប', 15, 150.5, 5, 10], array_slice($this->rowNamed($rows, 'Total / សរុប'), 0, 5));
        $this->assertSame(7.5, $this->rowNamed($rows, 'Commission = 15 × 0.5')[1]);

        $comparison = $sheets['Monthly sales'];
        $october = $this->rowNamed($comparison, 'តុលា ឆ្នាំ 2026');
        $november = $this->rowNamed($comparison, 'វិច្ឆិកា ឆ្នាំ 2026');
        $december = $this->rowNamed($comparison, 'ធ្នូ ឆ្នាំ 2026');
        $this->assertSame([10, '', '', 100, ''], array_slice($october, 1, 5));
        $this->assertSame([20, 10, 100, 200, 100], array_slice($november, 1, 5));
        $this->assertSame([15, -5, -25, 150.5, -49.5, 5, 10, 2], array_slice($december, 1, 8));
    }

    public function test_monthly_export_keeps_currencies_separate_and_handles_leap_year_and_missing_months(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2024-02-29', 'sales_revenue' => '12.25', 'total_receipts' => 10, 'online_receipts' => 4]);
        SalesReport::factory()->create(['branch_id' => $other->id, 'report_date' => '2024-02-29', 'revenue_currency' => 'KHR', 'sales_revenue' => '50000', 'total_receipts' => 30, 'online_receipts' => 6]);

        $response = $this->actingAs($this->userWithRole('general_manager'))->get('/api/sales-reports/export?month=2024-02');

        $response->assertOk();
        $sheets = $this->exportSheets($response);
        $this->assertSame('ចំណូលប្រចាំខែ កុម្ភៈ ឆ្នាំ 2024', $sheets['Monthly sales'][0][0]);
        $day = $this->rowNamed($sheets['Monthly sales'], '2024-02-29');
        $this->assertSame([40, 12.25, 50000, 10, 30], array_slice($day, 1, 5));
        $this->assertSame(20, $this->rowNamed($sheets['Monthly sales'], 'Commission = 40 × 0.5')[1]);
        $comparison = $sheets['Monthly sales'];
        $this->assertSame('មិនទាន់មានទិន្នន័យ', $this->rowNamed($comparison, 'ធ្នូ ឆ្នាំ 2023')[10]);
        $this->assertSame('', $this->rowNamed($comparison, 'កុម្ភៈ ឆ្នាំ 2024')[2]);
        $this->assertSame('', $this->rowNamed($comparison, 'កុម្ភៈ ឆ្នាំ 2024')[5]);
    }

    public function test_empty_month_export_and_zero_previous_month_do_not_invent_percentage_changes(): void
    {
        $branch = Branch::factory()->create();
        $manager = $this->userWithRole('branch_manager', [$branch]);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-10-01', 'total_receipts' => 0, 'online_receipts' => 0, 'sales_revenue' => '0']);
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => '2026-11-01', 'total_receipts' => 10, 'online_receipts' => 0, 'sales_revenue' => '100']);
        SalesReport::factory()->create(['report_date' => '2026-12-01', 'total_receipts' => 999]);

        $response = $this->actingAs($manager)->get('/api/sales-reports/export?month=2026-12');

        $response->assertOk();
        $sheets = $this->exportSheets($response);
        $this->assertSame(0, $this->rowNamed($sheets['Monthly sales'], 'Total / សរុប')[1]);
        $this->assertSame(0, $this->rowNamed($sheets['Monthly sales'], 'Commission = 0 × 0.5')[1]);
        $november = $this->rowNamed($sheets['Monthly sales'], 'វិច្ឆិកា ឆ្នាំ 2026');
        $this->assertSame(10, $november[2]);
        $this->assertSame('', $november[3]);
        $this->assertSame('', $this->rowNamed($sheets['Monthly sales'], 'ធ្នូ ឆ្នាំ 2026')[2]);
    }

    public function test_export_contains_one_worksheet_configured_to_print_on_one_a4_page(): void
    {
        $response = $this->actingAs($this->userWithRole('general_manager'))->get('/api/sales-reports/export?month=2026-12');
        $response->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'sales-a4-');
        $archive = new \ZipArchive;
        try {
            file_put_contents($path, $response->streamedContent());
            $this->assertTrue($archive->open($path));
            $workbook = simplexml_load_string($archive->getFromName('xl/workbook.xml'));
            $sheet = simplexml_load_string($archive->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertCount(1, $workbook->sheets->sheet);
            $this->assertSame('9', (string) $sheet->pageSetup['paperSize']);
            $this->assertSame('portrait', (string) $sheet->pageSetup['orientation']);
            $this->assertSame('1', (string) $sheet->pageSetup['fitToWidth']);
            $this->assertSame('1', (string) $sheet->pageSetup['fitToHeight']);
            $this->assertSame('true', (string) $sheet->sheetPr->pageSetUpPr['fitToPage']);
        } finally {
            $archive->close();
            unlink($path);
        }
    }

    public function test_excel_export_enforces_authentication_permissions_and_branch_scope(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $staff = $this->userWithRole('staff', [$branch]);
        $manager = $this->userWithRole('branch_manager', [$branch]);

        $this->getJson('/api/sales-reports/export')->assertUnauthorized();
        $this->actingAs($staff)->getJson('/api/sales-reports/export')->assertForbidden();
        $this->actingAs($manager)->getJson('/api/sales-reports/export?branch_id='.$other->id)->assertForbidden();
    }

    /** @return array<string, array{string, bool}> */
    public static function pdfMonths(): array
    {
        return [
            '31 days with both currencies' => ['2026-12', true],
            'February with one currency' => ['2026-02', false],
        ];
    }

    #[DataProvider('pdfMonths')]
    public function test_pdf_download_renders_a_single_a4_page_with_monthly_sales(string $month, bool $mixedCurrencies): void
    {
        $branch = Branch::factory()->create();
        SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => $month.'-01']);
        if ($mixedCurrencies) {
            SalesReport::factory()->create(['branch_id' => $branch->id, 'report_date' => $month.'-02', 'revenue_currency' => 'KHR', 'sales_revenue' => '50000']);
        }

        $response = $this->actingAs($this->userWithRole('general_manager'))
            ->get('/api/sales-reports/export?format=pdf&month='.$month.'&branch_id='.$branch->id);

        $response->assertOk()->assertDownload('sales-reports-'.$month.'.pdf')->assertHeader('content-type', 'application/pdf');
        $pdf = $response->streamedContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
        $this->assertMatchesRegularExpression('~/MediaBox\s*\[0 0 595\.28\d* 841\.89\d*\]~', $pdf);
    }

    public function test_pdf_export_requires_export_permission_and_rejects_unknown_formats(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAs($this->userWithRole('staff', [$branch]))
            ->getJson('/api/sales-reports/export?format=pdf')->assertForbidden();
        $this->actingAs($this->userWithRole('general_manager'))
            ->getJson('/api/sales-reports/export?format=html')->assertUnprocessable()->assertJsonValidationErrors('format');
    }

    public function test_excel_export_rejects_invalid_month(): void
    {
        $this->actingAs($this->userWithRole('general_manager'))
            ->getJson('/api/sales-reports/export?month=2026-13')
            ->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    /** @return array<string, list<array<int, mixed>>> */
    private function exportSheets(TestResponse $response): array
    {
        $path = tempnam(sys_get_temp_dir(), 'sales-export-');
        $reader = new Reader;
        try {
            file_put_contents($path, $response->streamedContent());
            $reader->open($path);
            $sheets = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheets[$sheet->getName()] = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $sheets[$sheet->getName()][] = $row->toArray();
                }
            }

            return $sheets;
        } finally {
            $reader->close();
            unlink($path);
        }
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     * @return array<int, mixed>
     */
    private function rowNamed(array $rows, string $label): array
    {
        foreach ($rows as $row) {
            if (($row[0] ?? null) === $label) {
                return $row;
            }
        }
        $this->fail('Missing exported row: '.$label);
    }

    /** @return array{branch_id: int, report_date: string, sales_revenue: string, revenue_currency: string, total_receipts: int, online_receipts: int} */
    private function payload(Branch $branch, ?string $date = null): array
    {
        return [
            'branch_id' => $branch->id,
            'report_date' => $date ?? today()->format('Y-m-d'),
            'sales_revenue' => '150.75',
            'revenue_currency' => 'USD',
            'total_receipts' => 30,
            'online_receipts' => 8,
        ];
    }
}
