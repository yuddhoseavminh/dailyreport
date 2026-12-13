<?php

namespace App\Http\Controllers\Api;

use App\Enums\FreeSource;
use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reference data for forms and filters, already restricted to the user's branch scope. */
class LookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'branches' => Branch::visibleTo($user)->where('is_active', true)->orderBy('name')
                ->get(['id', 'code', 'name', 'name_km']),
            'brands' => Brand::where('is_active', true)->with('branches:id')->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($b) => ['id' => $b->id, 'code' => $b->code, 'name' => $b->name, 'branch_ids' => $b->branches->pluck('id')]),
            'products' => Product::where('is_active', true)->with('unit:id,name')->orderBy('name')
                ->get(['id', 'brand_id', 'product_unit_id', 'product_category_id', 'code', 'name', 'name_km', 'default_purchase_price'])
                ->map(fn ($p) => [
                    'id' => $p->id, 'brand_id' => $p->brand_id, 'code' => $p->code, 'name' => $p->name, 'name_km' => $p->name_km,
                    'unit' => $p->unit?->name, 'category_id' => $p->product_category_id,
                    'default_purchase_price' => $p->default_purchase_price === null ? null : (float) $p->default_purchase_price,
                ]),
            'units' => ProductUnit::where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_km', 'symbol']),
            'categories' => ProductCategory::where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_km']),
            'enums' => [
                'report_statuses' => ReportStatus::values(),
                'product_types' => ProductType::values(),
                'free_sources' => FreeSource::values(),
            ],
        ]);
    }
}
