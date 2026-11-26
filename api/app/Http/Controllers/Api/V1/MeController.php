<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\ContactReveal;
use App\Models\TenantProfile;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    public function show(Request $request)
    {
        return ApiResponse::ok($this->payload($request->user()));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($request->user()->id)],
            'phone' => [
                'sometimes', 'required', 'string', 'regex:/^\d{10}$/',
                Rule::unique('users', 'phone')->ignore($request->user()->id),
            ],
        ]);

        if (isset($data['phone'])) {
            // Self-reported, not Firebase-verified — distinct from the
            // provider-verified phone Firebase phone-auth would set.
            $request->user()->phone_verified_at = null;
        }

        $request->user()->update($data);

        return ApiResponse::ok($this->payload($request->user()->fresh()), message: 'Profile updated.');
    }

    /** Per-type opt-out — NotificationDispatcher checks this before writing a notification. */
    public function updateNotificationPreferences(Request $request)
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*' => ['boolean'],
        ]);

        $request->user()->update(['notification_preferences' => $data['preferences']]);

        return ApiResponse::ok(['notification_preferences' => $data['preferences']], message: 'Preferences saved.');
    }

    public function myListings(Request $request)
    {
        $user = $request->user();
        $query = $user->listings()->with(['locality', 'city', 'owner', 'photos', 'amenities']);

        if ($request->boolean('archived')) {
            $query->onlyTrashed();
        }

        $listings = $query->orderByRaw('COALESCE(bumped_at, posted_at) DESC')->get();

        return ApiResponse::ok(ListingResource::collection($listings->map(fn ($l) => new ListingResource($l, viewer: $user))));
    }

    public function tenantProfile(Request $request)
    {
        $profile = TenantProfile::firstOrCreate(['user_id' => $request->user()->id]);
        $profile->load(['activeLease.listing.locality', 'rentPayments' => fn ($q) => $q->orderByDesc('period_month')]);

        return ApiResponse::ok($this->tenantProfilePayload($profile));
    }

    /**
     * Legacy's tenant-setup wizard collected occupation/emergency
     * contact/budget/KYC document in one form. This is that same
     * self-service submission — previously the profile was read-only via
     * the API even though the old frontend clearly needed to write it.
     */
    public function updateTenantProfile(Request $request)
    {
        $data = $request->validate([
            'occupation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'emergency_contact' => ['sometimes', 'nullable', 'string', 'max:50'],
            'budget_locality' => ['sometimes', 'nullable', 'string', 'max:120'],
            'kyc_document' => ['sometimes', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:6144'],
        ]);

        $profile = TenantProfile::firstOrCreate(['user_id' => $request->user()->id]);
        unset($data['kyc_document']);

        if ($request->hasFile('kyc_document')) {
            // The 'local' disk is the private one (storage/app/private) — never
            // 'public'. A KYC document must not be reachable by a guessable URL.
            $data['kyc_document_path'] = $this->storeKycDocument($request->file('kyc_document'));
            // A new document always needs a fresh look — re-opens review even
            // if this tenant was previously verified against an old file.
            $data['kyc_status'] = 'pending';
            $data['kyc_rejection_reason'] = null;
        }

        $profile->update($data);
        $profile->load(['activeLease.listing.locality', 'rentPayments' => fn ($q) => $q->orderByDesc('period_month')]);

        return ApiResponse::ok($this->tenantProfilePayload($profile), message: 'Profile updated.');
    }

    /**
     * A phone photo of an Aadhar card easily runs 4-5MB; re-encoding it down to a
     * bounded-width JPEG keeps years of KYC uploads from quietly bloating storage,
     * without touching PDFs (compressing those needs different tooling entirely).
     */
    private function storeKycDocument(\Illuminate\Http\UploadedFile $file): string
    {
        if ($file->getMimeType() !== 'image/jpeg' && $file->getMimeType() !== 'image/png') {
            return $file->store('kyc', 'local');
        }

        $image = $file->getMimeType() === 'image/png'
            ? imagecreatefrompng($file->getRealPath())
            : imagecreatefromjpeg($file->getRealPath());

        $maxWidth = 1600;
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width > $maxWidth) {
            $newHeight = (int) round($height * ($maxWidth / $width));
            $resized = imagecreatetruecolor($maxWidth, $newHeight);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $image = $resized;
        }

        $path = 'kyc/'.uniqid('kyc_', true).'.jpg';
        \Storage::disk('local')->makeDirectory('kyc');
        imagejpeg($image, \Storage::disk('local')->path($path), 75);
        imagedestroy($image);

        return $path;
    }

    /** Streamed on demand, never embedded — the frontend re-fetches this each time it's viewed rather than caching the bytes anywhere. */
    public function tenantKycDocument(Request $request)
    {
        $profile = TenantProfile::where('user_id', $request->user()->id)->first();

        if (! $profile?->kyc_document_path || ! \Storage::disk('local')->exists($profile->kyc_document_path)) {
            return ApiResponse::error('not_found', 'No KYC document on file.', 404);
        }

        return \Storage::disk('local')->response($profile->kyc_document_path);
    }

    private function tenantProfilePayload(TenantProfile $profile): array
    {
        $lease = $profile->activeLease;

        return [
            'occupation' => $profile->occupation,
            'budget_locality' => $profile->budget_locality,
            'kyc_status' => $profile->kyc_status,
            'kyc_rejection_reason' => $profile->kyc_rejection_reason,
            'has_kyc_document' => (bool) $profile->kyc_document_path,
            'lease_start' => $lease?->start_date?->toDateString(),
            'lease_expiry' => $lease?->end_date?->toDateString(),
            'emergency_contact' => $profile->emergency_contact,
            'listing' => $lease?->listing ? [
                'id' => $lease->listing->id,
                'title' => $lease->listing->title,
                'locality' => $lease->listing->locality->name ?? null,
            ] : null,
            'rent_payments' => $profile->rentPayments->map(fn ($p) => [
                'id' => $p->id,
                'period_month' => $p->period_month->toDateString(),
                'due_date' => $p->due_date?->toDateString(),
                'amount' => $p->amount,
                'status' => $p->status,
                'paid_at' => $p->paid_at?->toIso8601String(),
            ]),
        ];
    }

    private function payload($user): array
    {
        return array_merge(AuthController::userPayload($user), [
            'reveals_used' => ContactReveal::where('user_id', $user->id)->count(),
            'reveals_allowed' => config('flatxhub.quota.free_contact_reveals'),
            'listing_count' => $user->listings()->count(),
            'favorite_count' => $user->favorites()->count(),
            // Cast to object: an empty PHP array and an empty associative array
            // are indistinguishable, and json_encode renders an empty array as
            // `[]` rather than `{}` — which crashed the mobile client's decoder
            // (it expects an object here) for every account that had never
            // touched a notification toggle, silently wedging /me forever on
            // app restore and looking exactly like a permanent, unfixable logout.
            'notification_preferences' => (object) ($user->notification_preferences ?? []),
        ]);
    }
}
