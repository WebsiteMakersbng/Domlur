<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\PlanTransitionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Public marketplace reads must never show items above a plan limit that has already taken effect. The scheduled command and the
 * vendor portal also apply due windows, but neither is guaranteed to have run, so the public read paths apply them first. This is
 * one indexed existence query when nothing is due. It must never break a public page, so a failure is logged and the request goes on.
 */
class ApplyDuePlanTransitions
{
    public function __construct(private PlanTransitionService $transitions)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        try {
            $this->transitions->applyAllDue();
        } catch (\Throwable $e) {
            Log::error('plan transitions could not be applied on a public read: '.$e->getMessage());
        }

        return $next($request);
    }
}
