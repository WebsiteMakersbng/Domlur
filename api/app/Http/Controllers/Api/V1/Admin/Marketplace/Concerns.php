<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Models\User;
use App\Models\Vendor;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Shared helpers for the staff marketplace controllers. Permissions are enforced by route middleware. */
trait Concerns
{
    /** Every reject / suspend / stop needs a written reason; it is shown to the vendor and written to the audit log. */
    protected function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];
    }

    protected function invalidState(string $message)
    {
        return ApiResponse::error('invalid_state', $message, 409);
    }

    /**
     * Separation of duties: staff cannot verify, approve content for, reinstate or grant access to a
     * business they are a member of. Returns the 403 response, or null when the actor is independent.
     */
    protected function conflictOfInterest(Request $request, ?Vendor $vendor)
    {
        if ($vendor && $vendor->hasMember($request->user())) {
            return ApiResponse::error('conflict_of_interest', 'You are a member of this business, so another reviewer must do this.', 403);
        }

        return null;
    }

    protected function ageHours($at): ?int
    {
        return $at ? (int) $at->diffInHours(now()) : null;
    }

    protected function notifyMembers(Vendor $vendor, string $title, string $message): void
    {
        $dispatcher = app(NotificationDispatcher::class);
        $vendor->members->each(fn (User $u) => $dispatcher->notify($u, 'marketplace', $title, $message));
    }
}
