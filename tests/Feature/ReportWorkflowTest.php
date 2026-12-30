<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Permission;
use App\Models\Report;
use App\Services\ReportService;
use Tests\TestCase;

class ReportWorkflowTest extends TestCase
{
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
    }

    public function test_staff_creates_report_with_multiple_products_and_submits(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $a = $this->product();
        $b = $this->product();

        $response = $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'submit' => true,
            'items' => [
                $this->item($a, 'PURCHASED', null, 12) + ['purchase_price' => 3.5],
                $this->item($a, 'FREE', 'FROM_PURCHASE', 2),
                $this->item($b, 'FREE', 'EXTERNAL', 5),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.purchase_price', 3.5)
            ->assertJsonPath('data.items.1.free_source', 'FROM_PURCHASE');
        $this->assertMatchesRegularExpression('/^RPT-'.$this->branch->code.'-\d{8}-\d{5}$/', $response->json('data.report_number'));
        $this->assertDatabaseCount('report_items', 3);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.created']);
    }

    public function test_staff_can_save_update_and_clear_daily_sales_revenue(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $items = [$this->item($this->product())];
        $response = $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'sales_revenue' => '1250.75',
            'revenue_currency' => 'USD',
            'items' => $items,
        ]);

        $response->assertCreated()->assertJsonPath('data.sales_revenue', '1250.75')
            ->assertJsonPath('data.revenue_currency', 'USD');
        $id = $response->json('data.id');
        $this->assertDatabaseHas('reports', ['id' => $id, 'sales_revenue' => '1250.75', 'revenue_currency' => 'USD']);
        $this->assertSame('1250.75', app(ReportService::class)->snapshot(Report::findOrFail($id))['sales_revenue']);

        $this->putJson("/api/reports/{$id}", ['items' => $items, 'sales_revenue' => '50000', 'revenue_currency' => 'KHR'])
            ->assertOk()->assertJsonPath('data.sales_revenue', '50000.00')->assertJsonPath('data.revenue_currency', 'KHR');
        $this->putJson("/api/reports/{$id}", ['items' => $items])
            ->assertOk()->assertJsonPath('data.sales_revenue', '50000.00');
        $this->getJson('/api/reports')->assertOk()->assertJsonPath('data.0.sales_revenue', '50000.00');
        $this->putJson("/api/reports/{$id}", ['items' => $items, 'sales_revenue' => null])
            ->assertOk()->assertJsonPath('data.sales_revenue', null);
        $this->assertDatabaseHas('reports', ['id' => $id, 'sales_revenue' => null]);
    }

    public function test_invalid_sales_revenue_and_currency_return_422_without_creating_report(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $payload = [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [$this->item($this->product())],
        ];

        foreach (['-1', 'abc', '1.234', '1000000000000'] as $revenue) {
            $this->actingAs($staff)->postJson('/api/reports', $payload + ['sales_revenue' => $revenue])
                ->assertUnprocessable()->assertJsonValidationErrors('sales_revenue');
        }
        $this->postJson('/api/reports', $payload + ['sales_revenue' => '10', 'revenue_currency' => 'EUR'])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_currency');
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_item_validation_rules(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $product = $this->product();
        $otherBrand = Brand::factory()->create();

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [
                $this->item($product, 'FREE', null),                    // free without source
                $this->item($product, 'PURCHASED', 'EXTERNAL'),          // purchased with source
                $this->item($product, 'PURCHASED', null, 0),             // zero quantity
                $this->item($product, 'PURCHASED', null, -3),            // negative quantity
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'items.0.free_source', 'items.1.free_source', 'items.2.quantity', 'items.3.quantity',
        ]);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [['brand_id' => $otherBrand->id] + $this->item($product)],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.brand_id']);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->addDay()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [$this->item($product)],
        ])->assertJsonValidationErrors(['report_date']);

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_branch_brand_assignment_is_enforced(): void
    {
        $assigned = Brand::factory()->create();
        $this->branch->brands()->attach($assigned);
        $staff = $this->userWithRole('staff', [$this->branch]);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [$this->item($this->product())],
        ])->assertJsonValidationErrors(['items.0.brand_id']);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->branch->id,
            'items' => [$this->item($this->product($assigned))],
        ])->assertCreated();
    }

    public function test_full_approval_and_rejection_cycle(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $approver = $this->userWithRole('report_approver');
        $product = $this->product();
        $report = $this->makeReport($this->branch, [$this->item($product)], today()->format('Y-m-d'), false, $staff);

        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/start-review")->assertJsonPath('data.status', 'UNDER_REVIEW');
        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/reject", [])->assertJsonValidationErrors('reason');
        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/reject", ['reason' => 'Wrong quantity'])
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.rejection_reason', 'Wrong quantity');

        // Staff corrects and resubmits.
        $this->actingAs($staff)->putJson("/api/reports/{$report->id}", ['items' => [$this->item($product, qty: 8)], 'submit' => true])
            ->assertOk()->assertJsonPath('data.status', 'RESUBMITTED');

        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/approve", ['comment' => 'OK'])
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.approver.id', $approver->id);

        $actions = $report->approvals()->pluck('action')->map->value->all();
        $this->assertSame(
            ['CREATED', 'SUBMITTED', 'REVIEW_STARTED', 'REJECTED', 'RESUBMITTED', 'REVIEW_STARTED', 'APPROVED'],
            $actions,
        );
    }

    public function test_approved_report_cannot_be_modified_or_deleted(): void
    {
        $branchManager = $this->userWithRole('branch_manager', [$this->branch]);
        $report = $this->makeReport($this->branch, [$this->item($this->product())], today()->format('Y-m-d'), true, $branchManager);

        $this->actingAs($branchManager)->putJson("/api/reports/{$report->id}", ['items' => [$this->item($this->product())]])->assertForbidden();
        $this->actingAs($branchManager)->deleteJson("/api/reports/{$report->id}")->assertForbidden();
        $this->assertSame('10.00', (string) $report->items()->first()->quantity);
    }

    public function test_correction_on_approved_report_bumps_version_and_keeps_snapshot(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $approver = $this->userWithRole('report_approver');
        $product = $this->product();
        $report = $this->makeReport($this->branch, [$this->item($product, qty: 10)], today()->format('Y-m-d'), true, $staff);

        $this->actingAs($staff)->postJson("/api/reports/{$report->id}/request-correction", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/request-correction", ['reason' => 'Supplier invoice differs'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.version', 2);

        $correction = $report->approvals()->where('action', 'CORRECTION_REQUESTED')->first();
        $this->assertSame('10.00', $correction->snapshot['items'][0]['quantity']);
        $this->assertSame(1, $correction->snapshot['version']);

        $this->actingAs($staff)->putJson("/api/reports/{$report->id}", ['items' => [$this->item($product, qty: 7)], 'submit' => true])
            ->assertJsonPath('data.status', 'RESUBMITTED');
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.correction_requested', 'auditable_id' => $report->id]);
    }

    public function test_approver_cannot_approve_own_report(): void
    {
        $approver = $this->userWithRole('report_approver');
        $approver->role->permissions()->attach(Permission::where('slug', 'reports.create')->first());
        $approver->role->permissions()->attach(Permission::where('slug', 'reports.submit')->first());
        $approver->flushPermissionCache();

        $report = $this->makeReport($this->branch, [$this->item($this->product())], today()->format('Y-m-d'), false, $approver);
        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/approve")->assertForbidden();
    }

    public function test_staff_cannot_edit_other_staff_draft_but_branch_manager_can(): void
    {
        $author = $this->userWithRole('staff', [$this->branch]);
        $colleague = $this->userWithRole('staff', [$this->branch]);
        $manager = $this->userWithRole('branch_manager', [$this->branch]);
        $product = $this->product();
        $this->actingAs($author)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'), 'branch_id' => $this->branch->id, 'items' => [$this->item($product)],
        ])->assertCreated();
        $report = Report::first();

        $this->actingAs($colleague)->putJson("/api/reports/{$report->id}", ['items' => [$this->item($product, qty: 1)]])->assertForbidden();
        $this->actingAs($manager)->putJson("/api/reports/{$report->id}", ['items' => [$this->item($product, qty: 1)]])->assertOk();
        $this->actingAs($author)->deleteJson("/api/reports/{$report->id}")->assertOk();
        $this->assertSoftDeleted($report);
    }

    public function test_empty_report_cannot_be_submitted_and_approval_requires_pending_status(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $approver = $this->userWithRole('report_approver');

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'), 'branch_id' => $this->branch->id, 'items' => [],
        ])->assertJsonValidationErrors('items');

        $draft = app(ReportService::class)->create($staff, [
            'report_date' => today()->format('Y-m-d'), 'branch_id' => $this->branch->id, 'items' => [$this->item($this->product())],
        ]);
        $this->actingAs($approver)->postJson("/api/reports/{$draft->id}/approve")->assertUnprocessable();
    }
}
