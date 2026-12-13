<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('permission:users.manage') — any listed permission grants access. */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user || ! collect($permissions)->contains(fn ($p) => $user->hasPermission($p))) {
            abort(403, 'You do not have permission to perform this action.');
        }

        return $next($request);
    }
}
