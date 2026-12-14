<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * DEVELOPMENT ONLY sample data for trying the UI:
 *   php artisan db:seed --class=DemoSeeder
 * Refuses to run in production.
 */
class DemoSeeder extends Seeder
{
    public function run(ReportService $service): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must never run in production.');
        }

        $this->call(DatabaseSeeder::class);

        $branches = collect([
            ['code' => 'DEMO-PP', 'name' => 'Demo Branch A', 'name_km' => 'សាខាសាកល្បង A'],
            ['code' => 'DEMO-SR', 'name' => 'Demo Branch B', 'name_km' => 'សាខាសាកល្បង B'],
            ['code' => 'DEMO-BB', 'name' => 'Demo Branch C', 'name_km' => 'សាខាសាកល្បង C'],
        ])->map(fn ($b) => Branch::firstOrCreate(['code' => $b['code']], $b));

        $unit = ProductUnit::where('name', 'Piece')->first();
        $catalog = [
            'DEMO-A' => ['Demo Brand Alpha', ['USB-C Cable 1m', 'Fast Charger 20W', 'Phone Case']],
            'DEMO-B' => ['Demo Brand Beta', ['Screen Protector', 'Power Bank 10000mAh']],
            'DEMO-C' => ['Demo Brand Gamma', ['Earbuds', 'Car Holder', 'Lightning Cable']],
        ];
        $products = collect();
        foreach ($catalog as $code => [$name, $items]) {
            $brand = Brand::firstOrCreate(['code' => $code], ['name' => $name]);
            foreach ($items as $i => $productName) {
                $products->push(Product::firstOrCreate(['code' => "$code-".($i + 1)], [
                    'brand_id' => $brand->id, 'product_unit_id' => $unit->id, 'name' => $productName,
                    'default_purchase_price' => 2 + $i * 3,
                ]));
            }
        }

        $roles = Role::pluck('id', 'slug');
        $mk = fn (string $username, string $role, array $branchIds = []) => tap(User::firstOrCreate(
            ['email' => "$username@kneayerng.local"],
            ['name' => ucwords(str_replace('_', ' ', $username)), 'username' => $username, 'role_id' => $roles[$role], 'all_branches' => $branchIds === [], 'password' => 'Password123'],
        ), fn (User $u) => $u->branches()->syncWithoutDetaching($branchIds));

        $mk('general_manager', 'general_manager');
        $approver = $mk('approver', 'report_approver');
        $mk('manager_a', 'branch_manager', [$branches[0]->id]);
        $staff = $branches->map(fn ($b, $i) => $mk('staff_'.strtolower(chr(97 + $i)), 'staff', [$b->id]));

        if ($branches[0]->reports()->exists()) {
            return;
        }

        // 20 days of history; the most recent days are left pending / missing on purpose.
        for ($day = 20; $day >= 0; $day--) {
            foreach ($branches as $i => $branch) {
                if (($day + $i) % 7 === 3) {
                    continue; // missing report
                }
                $items = $products->random(3)->map(fn ($p, $k) => [
                    'brand_id' => $p->brand_id,
                    'product_id' => $p->id,
                    'product_type' => $k === 2 ? 'FREE' : 'PURCHASED',
                    'free_source' => $k === 2 ? (($day % 2) ? 'FROM_PURCHASE' : 'EXTERNAL') : null,
                    'quantity' => random_int(1, 30),
                    'purchase_price' => $k === 2 ? null : $p->default_purchase_price,
                ])->values()->all();

                $report = $service->create($staff[$i], [
                    'report_date' => now()->subDays($day)->format('Y-m-d'),
                    'branch_id' => $branch->id,
                    'items' => $items,
                ], submit: true);

                if ($day > 1) {
                    $service->approve($report, $approver);
                }
            }
        }

        $this->command?->info('Demo data created. Demo users use password: Password123');
    }
}
