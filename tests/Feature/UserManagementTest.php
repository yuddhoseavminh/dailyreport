<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    public function test_user_is_created_with_name_id_password_role_and_branch_and_can_sign_in(): void
    {
        $branch = Branch::factory()->create();

        $this->actingAs($this->userWithRole('super_admin'))
            ->postJson('/api/users', $this->payload('staff', ['branch_ids' => [$branch->id]]))
            ->assertCreated()
            ->assertJsonPath('username', '1001')
            ->assertJsonPath('branches.0.id', $branch->id);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Referer', 'http://localhost')
            ->postJson('/api/auth/login', ['login' => '1001', 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('user.name', 'Sok Dara');
    }

    public function test_required_fields_are_validated(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->postJson('/api/users', [])
            ->assertJsonValidationErrors(['name', 'username', 'password', 'role_id']);
        $this->actingAs($admin)->postJson('/api/users', $this->payload('staff'))
            ->assertJsonValidationErrors('branch_ids');
        $this->actingAs($admin)->postJson('/api/users', $this->payload('staff', ['branch_ids' => []]))
            ->assertJsonValidationErrors('branch_ids');
    }

    public function test_admin_chooses_one_several_or_all_branches_for_any_role(): void
    {
        $admin = $this->userWithRole('super_admin');
        [$a, $b, $c] = Branch::factory()->count(3)->create()->modelKeys();

        foreach (['staff', 'general_manager'] as $role) {
            $id = $this->actingAs($admin)->postJson('/api/users', $this->payload($role, ['username' => $role, 'branch_ids' => [$a, $b]]))
                ->assertCreated()->json('id');
            $this->assertEqualsCanonicalizing([$a, $b], User::find($id)->accessibleBranchIds());

            $update = fn (array $access) => $this->actingAs($admin)->putJson("/api/users/{$id}", $this->payload($role, ['username' => $role, 'password' => '', ...$access]));

            $update(['all_branches' => true, 'branch_ids' => []])->assertOk();
            $this->assertNull(User::find($id)->accessibleBranchIds());

            $update(['all_branches' => false, 'branch_ids' => []])->assertJsonValidationErrors('branch_ids');
            $update(['all_branches' => false, 'branch_ids' => [$c]])->assertOk();
            $this->assertSame([$c], User::find($id)->accessibleBranchIds());
        }
    }

    public function test_password_needs_four_characters_but_super_admin_needs_a_stronger_one(): void
    {
        $admin = $this->userWithRole('super_admin');
        $create = fn (string $role, string $password) => $this->actingAs($admin)
            ->postJson('/api/users', $this->payload($role, ['username' => $role, 'password' => $password, 'all_branches' => true]));

        $create('staff', '123')->assertJsonValidationErrors('password');
        $create('staff', '1234')->assertCreated();
        $create('super_admin', '1234')->assertJsonValidationErrors('password');
        $create('super_admin', 'Secret123')->assertCreated();
    }

    public function test_id_must_be_unique(): void
    {
        $admin = $this->userWithRole('super_admin');
        User::factory()->create(['username' => '1001']);

        $this->actingAs($admin)->postJson('/api/users', $this->payload('general_manager', ['all_branches' => true]))->assertJsonValidationErrors('username');
    }

    public function test_updating_without_a_password_or_email_keeps_the_current_ones(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->userWithRole('staff', [$branch]);
        $password = $user->password;
        $payload = $this->payload('staff', ['password' => '', 'branch_ids' => [$branch->id]]);

        $this->actingAs($this->userWithRole('super_admin'))->putJson("/api/users/{$user->id}", $payload)->assertOk();

        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $role, array $overrides = []): array
    {
        return [
            'name' => 'Sok Dara',
            'username' => '1001',
            'password' => 'Secret123',
            'role_id' => Role::where('slug', $role)->value('id'),
            ...$overrides,
        ];
    }
}
