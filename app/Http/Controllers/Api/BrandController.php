<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BrandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(Brand::query()
            ->with('branches:id,name')
            ->withCount('products')
            ->when($request->input('search'), fn ($q, $v) => $q->where(fn ($q) => $q->where('name', 'like', "%$v%")->orWhere('code', 'like', "%$v%")))
            ->when($request->filled('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $brand = DB::transaction(function () use ($data) {
            $brand = Brand::create($data);
            if (isset($data['branch_ids'])) {
                $brand->branches()->sync($data['branch_ids']);
            }

            return $brand;
        });
        AuditLogger::log('brand.created', $brand, null, $data);

        return response()->json($brand->load('branches:id,name'), 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $data = $this->validated($request, $brand);
        DB::transaction(function () use ($brand, $data) {
            $brand->update($data);
            if (array_key_exists('branch_ids', $data)) {
                $brand->branches()->sync($data['branch_ids']);
            }
        });
        AuditLogger::changes('brand.updated', $brand);

        return response()->json($brand->load('branches:id,name'));
    }

    public function destroy(Brand $brand): JsonResponse
    {
        if ($brand->products()->where('is_active', true)->exists()) {
            return response()->json(['message' => 'Deactivate or move this brand\'s products first.'], 422);
        }
        $brand->update(['is_active' => false]);
        $brand->delete();
        AuditLogger::log('brand.deleted', $brand, $brand->only(['code', 'name']), null);

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, ?Brand $brand = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('brands')->ignore($brand)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
        ]);
    }
}
