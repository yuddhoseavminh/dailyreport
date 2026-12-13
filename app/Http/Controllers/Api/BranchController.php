<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $branches = Branch::query()
            ->with(['brands:id,name', 'users:id,name'])
            ->withCount(['reports', 'telegramGroups'])
            ->when($request->input('search'), fn ($q, $v) => $q->where(fn ($q) => $q->where('name', 'like', "%$v%")->orWhere('code', 'like', "%$v%")))
            ->when($request->filled('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50));

        return response()->json($branches);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $branch = DB::transaction(function () use ($data) {
            $branch = Branch::create($data);
            $this->syncRelations($branch, $data);

            return $branch;
        });
        AuditLogger::log('branch.created', $branch, null, $data);

        return response()->json($branch->load(['brands:id,name', 'users:id,name']), 201);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        $data = $this->validated($request, $branch);
        DB::transaction(function () use ($branch, $data) {
            $branch->update($data);
            $this->syncRelations($branch, $data);
        });
        AuditLogger::changes('branch.updated', $branch);

        return response()->json($branch->load(['brands:id,name', 'users:id,name']));
    }

    /** Branches with history are deactivated rather than removed; soft delete keeps reports intact. */
    public function destroy(Branch $branch): JsonResponse
    {
        $branch->update(['is_active' => false]);
        $branch->delete();
        AuditLogger::log('branch.deleted', $branch, $branch->only(['code', 'name']), null);

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('branches')->ignore($branch)],
            'name' => ['required', 'string', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
            'brand_ids' => ['sometimes', 'array'],
            'brand_ids.*' => ['integer', 'exists:brands,id'],
            'user_ids' => ['sometimes', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);
    }

    private function syncRelations(Branch $branch, array $data): void
    {
        if (array_key_exists('brand_ids', $data)) {
            $branch->brands()->sync($data['brand_ids']);
        }
        if (array_key_exists('user_ids', $data)) {
            $branch->users()->sync($data['user_ids']);
        }
    }
}
