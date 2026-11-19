<?php

namespace App\Http\Controllers\Api\V1\Pm;

use App\Http\Controllers\Controller;
use App\Models\TenantProfile;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * KYC review scoped to the PM's own tenants — it's part of the PM's own onboarding of a
 * tenant, not a platform-wide admin function. Mirrors Admin\TenantKycController's logic
 * exactly, just scoped to tenants with an active lease on one of this PM's listings
 * instead of every pending submission on the platform.
 */
class TenantKycController extends Controller
{
    /** Every submission with a document on file, any status — the PM needs to see who's
     *  already verified, not just who's still waiting, so this isn't pending-only despite the name. */
    public function pending(Request $request)
    {
        $profiles = TenantProfile::with('user:id,name,phone,email')
            ->whereHas('activeLease.listing', fn ($q) => $q->where('owner_id', $request->user()->id))
            ->whereNotNull('kyc_document_path')
            ->latest('updated_at')
            ->get();

        return ApiResponse::ok($profiles->map(fn ($p) => [
            'id' => $p->id,
            'tenant_id' => $p->user_id,
            'tenant_name' => $p->user->name ?? null,
            'tenant_phone' => $p->user->phone ?? null,
            'kyc_status' => $p->kyc_status,
            'kyc_rejection_reason' => $p->kyc_rejection_reason,
            'has_document' => (bool) $p->kyc_document_path,
            'document_endpoint' => $p->kyc_document_path ? "/api/v1/pm/tenant-kyc/{$p->id}/document" : null,
            'submitted_at' => $p->updated_at->toIso8601String(),
        ]));
    }

    public function document(Request $request, TenantProfile $tenantProfile)
    {
        $this->authorize('verifyKyc', $tenantProfile);

        if (! $tenantProfile->kyc_document_path) {
            return ApiResponse::error('not_found', 'No KYC document on file.', 404);
        }

        if (Storage::disk('local')->exists($tenantProfile->kyc_document_path)) {
            return Storage::disk('local')->response($tenantProfile->kyc_document_path);
        }

        if (Storage::disk('public')->exists($tenantProfile->kyc_document_path)) {
            return Storage::disk('public')->response($tenantProfile->kyc_document_path);
        }

        return ApiResponse::error('not_found', 'No KYC document on file.', 404);
    }

    public function review(Request $request, TenantProfile $tenantProfile, NotificationDispatcher $notifications)
    {
        $this->authorize('verifyKyc', $tenantProfile);

        $data = $request->validate([
            'kyc_status' => ['required', 'in:verified,rejected'],
            'kyc_rejection_reason' => ['required_if:kyc_status,rejected', 'nullable', 'string', 'max:500'],
        ]);

        $tenantProfile->update([
            'kyc_status' => $data['kyc_status'],
            'kyc_rejection_reason' => $data['kyc_status'] === 'rejected' ? $data['kyc_rejection_reason'] : null,
            'kyc_reviewed_at' => now(),
        ]);

        if ($tenantProfile->user) {
            $notifications->notify(
                $tenantProfile->user,
                'kyc',
                'KYC update',
                $data['kyc_status'] === 'verified' ? 'Your KYC has been verified.' : "Your KYC needs correction: {$data['kyc_rejection_reason']}"
            );
        }

        return ApiResponse::ok([
            'id' => $tenantProfile->id,
            'kyc_status' => $tenantProfile->kyc_status,
        ], message: $data['kyc_status'] === 'verified' ? 'KYC verified.' : 'KYC sent back for correction.');
    }
}
