<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->getJson('/api/reports')->assertUnauthorized();
        $this->getJson('/api/dashboard')->assertUnauthorized();
        // Without an Accept: application/json header too (previously a 500 from a missing login route).
        $this->get('/api/products')->assertUnauthorized();
    }

    public function test_login_by_email_or_username_and_inactive_users_are_blocked(): void
    {
        $user = $this->userWithRole('staff');
        $user->update(['username' => 'jdoe', 'password' => 'Secret123']);

        $this->withHeader('Referer', 'http://localhost')->postJson('/api/auth/login', ['login' => 'jdoe', 'password' => 'wrong'])->assertJsonValidationErrors('login');
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/auth/login', ['login' => 'jdoe', 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('user.role.slug', 'staff');
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/auth/logout')->assertOk();

        $user->update(['is_active' => false]);
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/auth/login', ['login' => $user->email, 'password' => 'Secret123'])->assertJsonValidationErrors('login');
    }

    public function test_deactivated_user_session_is_terminated(): void
    {
        $user = $this->userWithRole('staff');
        $user->update(['is_active' => false]);

        $this->actingAs($user)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_role_permissions_are_enforced_on_admin_endpoints(): void
    {
        $branch = Branch::factory()->create();
        $staff = $this->userWithRole('staff', [$branch]);
        $gm = $this->userWithRole('general_manager');

        foreach (['/api/users', '/api/roles', '/api/telegram/groups', '/api/telegram/logs', '/api/settings', '/api/audit-logs', '/api/products', '/api/branches'] as $url) {
            $this->actingAs($staff)->getJson($url)->assertForbidden();
        }
        $this->actingAs($staff)->postJson('/api/branches', ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($staff)->postJson('/api/telegram/send', ['type' => 'DAILY', 'date' => today()->format('Y-m-d')])->assertForbidden();

        $this->actingAs($gm)->getJson('/api/audit-logs')->assertOk();
        $this->actingAs($gm)->getJson('/api/users')->assertForbidden();
        $this->actingAs($gm)->postJson('/api/reports', [])->assertForbidden();
    }

    public function test_only_super_admin_can_grant_super_admin(): void
    {
        $admin = $this->userWithRole('super_admin');
        $delegate = $this->userWithRole('general_manager');
        $delegate->role->permissions()->attach(Permission::where('slug', 'users.manage')->first());
        $superRole = Role::where('slug', 'super_admin')->first();

        $payload = ['name' => 'X', 'email' => 'x@example.com', 'role_id' => $superRole->id, 'password' => 'Passw0rd!', 'password_confirmation' => 'Passw0rd!'];
        $this->actingAs($delegate)->postJson('/api/users', $payload)->assertForbidden();
        $this->actingAs($admin)->postJson('/api/users', $payload)->assertCreated();
        $this->assertNull(User::where('email', 'x@example.com')->first()->getAttribute('password_plain'));
    }

    public function test_bot_token_is_never_exposed(): void
    {
        config(['services.telegram.bot_token' => '123456:SECRET-BOT-TOKEN']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'kybot', 'first_name' => 'KY']])]);
        $admin = $this->userWithRole('super_admin');

        foreach (['/api/telegram/status', '/api/settings', '/api/auth/me', '/api/lookups'] as $url) {
            $this->assertStringNotContainsString('SECRET-BOT-TOKEN', $this->actingAs($admin)->getJson($url)->getContent());
        }
    }

    public function test_master_data_crud_writes_audit_log(): void
    {
        $admin = $this->userWithRole('super_admin');
        $id = $this->actingAs($admin)->postJson('/api/branches', ['code' => 'PP01', 'name' => 'Phnom Penh 1'])->assertCreated()->json('id');
        $this->actingAs($admin)->putJson("/api/branches/{$id}", ['code' => 'PP01', 'name' => 'Phnom Penh Central'])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'branch.created', 'auditable_id' => $id]);
        $log = AuditLog::where('action', 'branch.updated')->first();
        $this->assertSame(['name' => 'Phnom Penh 1'], $log->old_values);
        $this->assertSame(['name' => 'Phnom Penh Central'], $log->new_values);
    }
}
