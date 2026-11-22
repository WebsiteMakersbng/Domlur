<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Models\User;
use App\Models\Vendor;
use App\Services\Marketplace\QuotaException;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Shared guards for the vendor portal controllers. */
trait Concerns
{
    protected function suspendedResponse(Vendor $vendor)
    {
        return $vendor->isSuspended()
            ? ApiResponse::error('vendor_suspended', 'This business is suspended. Contact support.', 403)
            : null;
    }

    protected function ownerOnly(Request $request)
    {
        return $request->attributes->get('vendor_role') === 'owner'
            ? null
            : ApiResponse::error('forbidden', 'Only the business owner can do that.', 403);
    }

    protected function quotaError(QuotaException $e)
    {
        return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->extra ?: null);
    }

    /** In-app notice to every member of a business. */
    protected function notifyMembers(Vendor $vendor, string $title, string $message): void
    {
        $dispatcher = app(\App\Services\Notifications\NotificationDispatcher::class);
        $vendor->members->each(fn (User $u) => $dispatcher->notify($u, 'marketplace', $title, $message));
    }
}
