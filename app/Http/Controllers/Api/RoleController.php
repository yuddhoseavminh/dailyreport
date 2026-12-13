<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'roles' => Role::with('permissions:id,slug')->withCount('users')->orderBy('id')->get()
                ->map(fn (Role $r) => $r->only(['id', 'slug', 'name', 'description', 'is_system', 'users_count'])
                    + ['permissions' => $r->permissions->pluck('slug')]),
            'permissions' => Permission::orderBy('group')->orderBy('id')->get(['id', 'slug', 'name', 'group']),
        ]);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super Admin can change role permissions.');
        abort_if($role->slug === Permissions::SUPER_ADMIN, 422, 'The Super Admin role always has every permission.');

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ]);

        $old = $role->permissions()->pluck('slug')->all();
        $role->permissions()->sync(Permission::whereIn('slug', $data['permissions'])->pluck('id'));
        AuditLogger::log('role.permissions_changed', $role, ['permissions' => $old], ['permissions' => $data['permissions']]);

        return response()->json(['ok' => true]);
    }
}
