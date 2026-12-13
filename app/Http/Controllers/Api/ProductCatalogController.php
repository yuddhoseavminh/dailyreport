<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Product categories and units — small reference lists managed on the Product Management page. */
class ProductCatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json(ProductCategory::withCount('products')->orderBy('name')->get());
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $category = ProductCategory::create($this->validateCategory($request));
        AuditLogger::log('category.created', $category, null, $category->toArray());

        return response()->json($category, 201);
    }

    public function updateCategory(Request $request, ProductCategory $category): JsonResponse
    {
        $category->update($this->validateCategory($request, $category));
        AuditLogger::changes('category.updated', $category);

        return response()->json($category);
    }

    public function destroyCategory(ProductCategory $category): JsonResponse
    {
        $category->delete();
        AuditLogger::log('category.deleted', $category, $category->only(['name']), null);

        return response()->json(['ok' => true]);
    }

    public function units(): JsonResponse
    {
        return response()->json(ProductUnit::withCount('products')->orderBy('name')->get());
    }

    public function storeUnit(Request $request): JsonResponse
    {
        $unit = ProductUnit::create($this->validateUnit($request));
        AuditLogger::log('unit.created', $unit, null, $unit->toArray());

        return response()->json($unit, 201);
    }

    public function updateUnit(Request $request, ProductUnit $unit): JsonResponse
    {
        $unit->update($this->validateUnit($request, $unit));
        AuditLogger::changes('unit.updated', $unit);

        return response()->json($unit);
    }

    public function destroyUnit(ProductUnit $unit): JsonResponse
    {
        if ($unit->products()->withTrashed()->exists()) {
            return response()->json(['message' => 'This unit is used by products. Deactivate it instead.'], 422);
        }
        $unit->delete();
        AuditLogger::log('unit.deleted', $unit, $unit->only(['name']), null);

        return response()->json(['ok' => true]);
    }

    private function validateCategory(Request $request, ?ProductCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('product_categories')->ignore($category)],
            'name_km' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ]);
    }

    private function validateUnit(Request $request, ?ProductUnit $unit = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('product_units')->ignore($unit)],
            'name_km' => ['nullable', 'string', 'max:50'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ]);
    }
}
