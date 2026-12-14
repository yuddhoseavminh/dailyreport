<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(User::query()
            ->with(['role:id,slug,name', 'branches:id,code,name'])
            ->when($request->input('search'), fn ($q, $v) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%$v%")->orWhere('email', 'like', "%$v%")->orWhere('username', 'like', "%$v%")))
            ->when($request->input('role_id'), fn ($q, $v) => $q->where('role_id', $v))
            ->when($request->input('branch_id'), fn ($q, $v) => $q->whereHas('branches', fn ($q) => $q->where('branches.id', $v)))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->guardSuperAdminRole($request, (int) $data['role_id']);

        $user = DB::transaction(function () use ($data) {
            $user = User::create($data);
            $user->branches()->sync($data['branch_ids'] ?? []);

            return $user;
        });
        AuditLogger::log('user.created', $user, null, collect($data)->except(['password', 'password_confirmation'])->all());

        return response()->json($user->load(['role:id,slug,name', 'branches:id,code,name']), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $this->validated($request, $user);
        $this->guardSuperAdminRole($request, (int) $data['role_id'], $user);
        if ($user->is($request->user()) && (! ($data['is_active'] ?? true) || (int) $data['role_id'] !== $user->role_id)) {
            return response()->json(['message' => 'You cannot deactivate yourself or change your own role.'], 422);
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }

        $oldBranches = $user->branches()->pluck('branches.id')->all();
        DB::transaction(function () use ($user, $data) {
            $user->update($data);
            if (array_key_exists('branch_ids', $data)) {
                $user->branches()->sync($data['branch_ids']);
            }
        });
        AuditLogger::changes('user.updated', $user);
        if (array_key_exists('branch_ids', $data) && array_values($oldBranches) != array_values($data['branch_ids'])) {
            AuditLogger::log('user.branches_changed', $user, ['branch_ids' => $oldBranches], ['branch_ids' => $data['branch_ids']]);
        }

        return response()->json($user->load(['role:id,slug,name', 'branches:id,code,name']));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->is($request->user())) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }
        $this->guardSuperAdminRole($request, (int) $user->role_id, $user);
        $user->update(['is_active' => false]);
        $user->delete();
        AuditLogger::log('user.deleted', $user, $user->only(['name', 'username', 'email']), null);

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $isSuperAdmin = $request->integer('role_id') === Role::where('slug', Permissions::SUPER_ADMIN)->value('id');
        $allBranches = $request->has('all_branches') ? $request->boolean('all_branches') : (bool) $user?->all_branches;
        $needsBranch = ! $isSuperAdmin && ! $allBranches;
        $branchesMustBeSent = ! $user || $request->has('all_branches');

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($user)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['sometimes', 'in:en,km'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'is_active' => ['boolean'],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
            'all_branches' => ['sometimes', 'boolean'],
            'branch_ids' => $needsBranch ? [$branchesMustBeSent ? 'required' : 'sometimes', 'array', 'min:1'] : ['sometimes', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
        ], [
            'branch_ids.required' => 'Select at least one branch, or all branches.',
            'branch_ids.min' => 'Select at least one branch, or all branches.',
        ], ['username' => 'ID', 'role_id' => 'role']);
    }

    /** Only a Super Admin may create, edit or remove Super Admin accounts. */
    private function guardSuperAdminRole(Request $request, int $roleId, ?User $target = null): void
    {
        $superRoleId = Role::where('slug', Permissions::SUPER_ADMIN)->value('id');
        $touchesSuper = $roleId === $superRoleId || ($target && $target->role_id === $superRoleId);
        abort_if($touchesSuper && ! $request->user()->isSuperAdmin(), 403, 'Only a Super Admin can manage Super Admin accounts.');
    }
}
