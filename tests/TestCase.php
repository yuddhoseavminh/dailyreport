<?php

namespace Tests;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Report;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReportService;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferenceDataSeeder::class]);
        // Most tests exercise the full approval workflow; NoApprovalModeTest covers the default (off).
        Setting::putMany(['require_approval' => '1']);
    }

    /** @param list<Branch> $branches */
    protected function userWithRole(string $role, array $branches = []): User
    {
        $user = User::factory()->create([
            'role_id' => Role::where('slug', $role)->value('id'),
            'all_branches' => $branches === [] && in_array($role, ['general_manager', 'report_approver'], true),
        ]);
        $user->branches()->sync(collect($branches)->pluck('id'));

        return $user;
    }

    protected function product(?Brand $brand = null): Product
    {
        return Product::factory()->create(['brand_id' => ($brand ?? Brand::factory()->create())->id]);
    }

    /** @return array<string, mixed> */
    protected function item(Product $product, string $type = 'PURCHASED', ?string $source = null, float $qty = 10): array
    {
        return [
            'brand_id' => $product->brand_id,
            'product_id' => $product->id,
            'product_type' => $type,
            'free_source' => $source,
            'quantity' => $qty,
        ];
    }

    /** Create a report through the service and optionally drive it to approval. */
    protected function makeReport(Branch $branch, array $items, string $date, bool $approve = true, ?User $staff = null): Report
    {
        $service = app(ReportService::class);
        $staff ??= $this->userWithRole('staff', [$branch]);
        $report = $service->create($staff, ['report_date' => $date, 'branch_id' => $branch->id, 'items' => $items], submit: true);

        if ($approve) {
            $report = $service->approve($report, $this->userWithRole('report_approver'));
        }

        return $report;
    }
}
