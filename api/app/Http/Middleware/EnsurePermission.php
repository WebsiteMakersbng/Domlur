<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;

/**
 * Usage: ->middleware('permission:marketplace.content.review') (any one of several, comma-separated).
 * Route order must put auth:sanctum first so guests get 401, not 403.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $user = $request->user();

        if (! $user || ! collect($permissions)->contains(fn ($p) => $user->hasPermission($p))) {
            return ApiResponse::error('forbidden', 'You do not have permission to do that.', 403);
        }

        return $next($request);
    }
}
