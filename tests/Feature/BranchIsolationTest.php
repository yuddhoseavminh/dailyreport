<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use Tests\TestCase;

class BranchIsolationTest extends TestCase
{
    private Branch $a;

    private Branch $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Branch::factory()->create(['name' => 'Alpha Branch']);
        $this->b = Branch::factory()->create(['name' => 'Bravo Branch']);
    }

    public function test_staff_cannot_create_report_for_unassigned_branch(): void
    {
        $staff = $this->userWithRole('staff', [$this->a]);

        $this->actingAs($staff)->postJson('/api/reports', [
            'report_date' => today()->format('Y-m-d'),
            'branch_id' => $this->b->id,
            'items' => [$this->item($this->product())],
        ])->assertJsonValidationErrors('branch_id');
    }

    public function test_report_list_and_detail_are_limited_to_assigned_branches(): void
    {
        $product = $this->product();
        $own = $this->makeReport($this->a, [$this->item($product)], today()->format('Y-m-d'));
        $foreign = $this->makeReport($this->b, [$this->item($product)], today()->format('Y-m-d'));
        $staff = $this->userWithRole('staff', [$this->a]);

        $ids = collect($this->actingAs($staff)->getJson('/api/reports')->assertOk()->json('data'))->pluck('id');
        $this->assertEquals([$own->id], $ids->all());

        $this->actingAs($staff)->getJson("/api/reports/{$foreign->id}")->assertForbidden();
        $this->actingAs($staff)->getJson("/api/reports?branch_id={$this->b->id}")->assertForbidden();
        $this->actingAs($staff)->getJson("/api/report-items?branch_id={$this->b->id}")->assertForbidden();

        $items = $this->actingAs($staff)->getJson('/api/report-items')->json('data');
        $this->assertSame(['Alpha Branch'], collect($items)->pluck('branch_name')->unique()->values()->all());
    }

    public function test_summaries_and_dashboard_are_limited_to_assigned_branches(): void
    {
        $product = $this->product();
        $this->makeReport($this->a, [$this->item($product, qty: 5)], today()->format('Y-m-d'));
        $this->makeReport($this->b, [$this->item($product, qty: 50)], today()->format('Y-m-d'));
        $manager = $this->userWithRole('branch_manager', [$this->a]);

        $daily = $this->actingAs($manager)->getJson('/api/summaries/daily')->assertOk();
        $this->assertSame(['Alpha Branch'], collect($daily->json('branches'))->pluck('branch_name')->all());
        $this->assertEquals(5, $daily->json('totals.purchased'));

        $this->actingAs($manager)->getJson("/api/summaries/monthly?branch_id={$this->b->id}")->assertForbidden();
        $this->actingAs($manager)->get("/api/summaries/daily/export?format=xlsx&branch_id={$this->b->id}")->assertForbidden();

        $dash = $this->actingAs($manager)->getJson('/api/dashboard')->assertOk();
        $this->assertEquals(5, $dash->json('kpis.purchased_qty'));
        $this->assertSame(1, $dash->json('kpis.total_branches'));

        $lookups = $this->actingAs($manager)->getJson('/api/lookups')->json('branches');
        $this->assertSame([$this->a->id], collect($lookups)->pluck('id')->all());
    }

    public function test_general_manager_sees_every_branch(): void
    {
        $product = $this->product();
        $this->makeReport($this->a, [$this->item($product, qty: 5)], today()->format('Y-m-d'));
        $this->makeReport($this->b, [$this->item($product, qty: 50)], today()->format('Y-m-d'));
        $gm = $this->userWithRole('general_manager');

        $this->actingAs($gm)->getJson('/api/summaries/daily')->assertJsonPath('totals.purchased', 55);
        $this->assertCount(2, $this->actingAs($gm)->getJson('/api/reports')->json('data'));
    }

    public function test_approver_limited_to_assigned_branches_when_all_access_is_removed(): void
    {
        $approver = $this->userWithRole('report_approver', [$this->a]);
        $approver->role->permissions()->detach(Permission::where('slug', 'branches.all_access')->first());
        $approver->flushPermissionCache();
        $report = $this->makeReport($this->b, [$this->item($this->product())], today()->format('Y-m-d'), false);

        $this->actingAs($approver)->postJson("/api/reports/{$report->id}/approve")->assertForbidden();
    }
}
