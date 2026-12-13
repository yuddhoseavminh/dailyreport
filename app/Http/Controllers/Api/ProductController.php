<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\ProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(Product::query()
            ->with(['brand:id,name', 'unit:id,name', 'category:id,name'])
            ->when($request->input('search'), fn ($q, $v) => $q->where(fn ($q) => $q->where('name', 'like', "%$v%")->orWhere('code', 'like', "%$v%")))
            ->when($request->input('brand_id'), fn ($q, $v) => $q->where('brand_id', $v))
            ->when($request->input('category_id'), fn ($q, $v) => $q->where('product_category_id', $v))
            ->when($request->filled('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $product = Product::create($data);
        AuditLogger::log('product.created', $product, null, $data);

        return response()->json($product->load(['brand:id,name', 'unit:id,name', 'category:id,name']), 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $product->update($this->validated($request, $product));
        AuditLogger::changes('product.updated', $product);

        return response()->json($product->load(['brand:id,name', 'unit:id,name', 'category:id,name']));
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->update(['is_active' => false]);
        $product->delete();
        AuditLogger::log('product.deleted', $product, $product->only(['code', 'name']), null);

        return response()->json(['ok' => true]);
    }

    public function importTemplate(ProductImportService $importer): BinaryFileResponse
    {
        return response()->download($importer->template(), 'product-import-template.xlsx')->deleteFileAfterSend();
    }

    public function import(Request $request, ProductImportService $importer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
            'product_unit_id' => ['required', 'integer', 'exists:product_units,id'],
            'update_existing' => ['boolean'],
        ]);

        $file = $request->file('file');
        $result = $importer->import($file->getRealPath(), strtolower($file->getClientOriginalExtension()), [
            'unit_id' => (int) $data['product_unit_id'],
            'update_existing' => (bool) ($data['update_existing'] ?? false),
        ]);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->whereNull('deleted_at')],
            'product_category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->whereNull('deleted_at')],
            'product_unit_id' => ['required', 'integer', 'exists:product_units,id'],
            'code' => ['required', 'string', 'max:50', Rule::unique('products')->ignore($product)],
            'name' => ['required', 'string', 'max:200'],
            'name_km' => ['nullable', 'string', 'max:200'],
            'default_purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'is_active' => ['boolean'],
        ]);
    }
}
