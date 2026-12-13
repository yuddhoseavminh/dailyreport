<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Idempotent: safe to re-run on every deployment. Existing role customisations are kept. */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::all() as $slug => $meta) {
            Permission::updateOrCreate(['slug' => $slug], $meta);
        }

        foreach (Permissions::defaultRoles() as $slug => $meta) {
            $role = Role::firstOrCreate(
                ['slug' => $slug],
                ['name' => $meta['name'], 'description' => $meta['description'], 'is_system' => true],
            );

            if ($role->wasRecentlyCreated || $slug === Permissions::SUPER_ADMIN) {
                $role->permissions()->sync(Permission::whereIn('slug', $meta['permissions'])->pluck('id'));
            }
        }
    }
}
