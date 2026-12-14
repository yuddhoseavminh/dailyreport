<?php

namespace App\Models;

use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['role_id', 'name', 'username', 'email', 'phone', 'locale', 'is_active', 'all_branches', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** @var list<string>|null */
    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'all_branches' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->slug === Permissions::SUPER_ADMIN;
    }

    /** Staff may use a short PIN; Super Admin accounts control the whole system and need a stronger password. */
    public static function passwordRule(bool $isSuperAdmin): Password
    {
        return $isSuperAdmin ? Password::min(8)->letters()->numbers() : Password::min(4);
    }

    /** @return list<string> */
    public function permissionSlugs(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = $this->isSuperAdmin()
                ? array_keys(Permissions::all())
                : ($this->role?->permissions()->pluck('slug')->all() ?? []);
        }

        return $this->permissionCache;
    }

    public function hasPermission(string $slug): bool
    {
        return $this->isSuperAdmin() || in_array($slug, $this->permissionSlugs(), true);
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
    }

    /**
     * Branch ids this user may see. Null means every branch.
     *
     * @return list<int>|null
     */
    public function accessibleBranchIds(): ?array
    {
        if ($this->isSuperAdmin() || $this->all_branches) {
            return null;
        }

        return $this->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }

    public function canAccessBranch(int $branchId): bool
    {
        $ids = $this->accessibleBranchIds();

        return $ids === null || in_array($branchId, $ids, true);
    }
}
