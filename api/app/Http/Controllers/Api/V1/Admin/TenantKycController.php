<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\TenantProfile;
use App\Support\ApiResponse;

/**
 * Read-only oversight for admin (gated by the 'admin' middleware alias) — the actual
 * verify/reject action belongs to the PM who onboarded this tenant, not admin, so it lives only
 * in Pm\TenantKycController now.
 */
class TenantKycController extends Controller
{
    public function pending()
    {
        $profiles = TenantProfile::with('user:id,name,phone,email')
            ->where('kyc_status', 'pending')
            ->whereNotNull('kyc_document_path')
            ->latest()
            ->get();

        return ApiResponse::ok($profiles->map(fn ($p) => [
            'id' => $p->id,
            'tenant_id' => $p->user_id,
            'tenant_name' => $p->user->name ?? null,
            'tenant_phone' => $p->user->phone ?? null,
            // Never a public URL — KYC documents live on the private disk and
            // are only ever served through the authenticated route below.
            'has_document' => (bool) $p->kyc_document_path,
            'document_endpoint' => $p->kyc_document_path ? "/api/v1/admin/tenant-kyc/{$p->id}/document" : null,
            'submitted_at' => $p->updated_at->toIso8601String(),
        ]));
    }

    /** Streams the document — legacy's "View KYC" was a hardcoded alert() that never fetched anything real. */
    public function document(TenantProfile $tenantProfile)
    {
        if (! $tenantProfile->kyc_document_path || ! \Storage::disk('local')->exists($tenantProfile->kyc_document_path)) {
            return ApiResponse::error('not_found', 'No KYC document on file.', 404);
        }

        return \Storage::disk('local')->response($tenantProfile->kyc_document_path);
    }
}
