<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $credentials = [$field => $data['login'], 'password' => $data['password'], 'is_active' => true];

        if (! Auth::guard('web')->attempt($credentials, (bool) ($data['remember'] ?? false))) {
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLogger::log('auth.login', $user, null, null, 'User signed in');

        return response()->json(['user' => $this->profile($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        AuditLogger::log('auth.logout', $request->user(), null, null, 'User signed out');
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'locale' => ['sometimes', 'in:en,km'],
            'current_password' => ['required_with:password', 'current_password'],
            'password' => ['sometimes', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user->fill(collect($data)->only(['locale', 'password'])->all())->save();
        if (isset($data['password'])) {
            AuditLogger::log('auth.password_changed', $user);
        }

        return response()->json(['user' => $this->profile($user->fresh())]);
    }

    private function profile(User $user): array
    {
        $user->loadMissing(['role', 'branches:id,code,name,name_km']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'locale' => $user->locale,
            'role' => $user->role?->only(['id', 'slug', 'name']),
            'permissions' => $user->permissionSlugs(),
            'all_branches' => $user->accessibleBranchIds() === null,
            'require_approval' => ReportService::approvalRequired(),
            'branches' => $user->branches->map->only(['id', 'code', 'name', 'name_km'])->values(),
        ];
    }
}
