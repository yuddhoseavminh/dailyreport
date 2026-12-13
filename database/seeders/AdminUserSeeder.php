<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Creates the first Super Admin from ADMIN_EMAIL / ADMIN_PASSWORD if no Super Admin exists. */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('slug', Permissions::SUPER_ADMIN)->firstOrFail();
        if (User::where('role_id', $role->id)->exists()) {
            return;
        }

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if (! $email || ! $password) {
            if (app()->isProduction()) {
                $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set — no Super Admin created.');

                return;
            }
            $email = 'admin@kneayerng.local';
            $password = 'Admin@12345';
        }

        $existing = User::withTrashed()->where('email', $email)->first();
        if ($existing) {
            // Promote the existing account instead of resetting its password.
            $existing->restore();
            $existing->forceFill(['role_id' => $role->id, 'is_active' => true])->save();
            $this->command?->info("Existing user {$email} promoted to Super Admin.");

            return;
        }

        User::create([
            'role_id' => $role->id,
            'name' => 'Super Admin',
            'username' => 'admin',
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);
        $this->command?->info("Super Admin created: {$email}");
    }
}
