<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Setting;
use App\Services\ReportAggregator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Default mode: submitted reports are approved immediately, no Approval Center step. */
class NoApprovalModeTest extends TestCase
{
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::putMany(['require_approval' => '0']);
        $this->branch = Branch::factory()->create();
    }

    public function test_submitted_report_is_approved_and_counted_immediately(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $product = $this->product();

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => '2026-12-01',
            'branch_id' => $this->branch->id,
            'submit' => true,
            'items' => [$this->item($product, 'PURCHASED', null, 6), $this->item($product, 'FREE', 'EXTERNAL', 2)],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.approver.id', $staff->id)
            ->assertJsonPath('data.approvals.1.action', 'SUBMITTED')
            ->assertJsonPath('data.approvals.1.comment', 'Auto-approved (approval not required)');

        $summary = app(ReportAggregator::class)->daily(CarbonImmutable::parse('2026-12-01'));
        $this->assertSame('APPROVED', $summary['branches'][0]['status']);
        $this->assertEquals(8, $summary['totals']['total']);
    }

    public function test_draft_stays_draft_until_submitted(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => '2026-12-01',
            'branch_id' => $this->branch->id,
            'items' => [$this->item($this->product())],
        ])->assertCreated()->assertJsonPath('data.status', 'DRAFT');
    }

    public function test_corrected_report_is_approved_again_on_resubmit(): void
    {
        $staff = $this->userWithRole('staff', [$this->branch]);
        $admin = $this->userWithRole('super_admin');
        $product = $this->product();
        $id = $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => '2026-12-01', 'branch_id' => $this->branch->id, 'submit' => true, 'items' => [$this->item($product, qty: 5)],
        ])->json('data.id');

        $this->actingAs($admin)->postJson("/api/reports/{$id}/request-correction", ['reason' => 'Wrong qty'])->assertJsonPath('data.status', 'REJECTED');
        $this->actingAs($staff)->putJson("/api/reports/{$id}", ['items' => [$this->item($product, qty: 4)], 'submit' => true])
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.version', 2);
    }

    public function test_profile_exposes_the_setting_for_the_menu(): void
    {
        $user = $this->userWithRole('staff', [$this->branch]);
        $this->actingAs($user)->getJson('/api/auth/me')->assertJsonPath('user.require_approval', false);

        Setting::putMany(['require_approval' => '1']);
        $this->actingAs($user)->getJson('/api/auth/me')->assertJsonPath('user.require_approval', true);
    }
}
