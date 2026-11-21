<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;

/** Feature flag gate — see config/marketplace.php. A disabled marketplace is indistinguishable from a route that does not exist. */
class EnsureMarketplaceEnabled
{
    public function handle(Request $request, Closure $next)
    {
        if (! config('marketplace.enabled')) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }

        return $next($request);
    }
}
