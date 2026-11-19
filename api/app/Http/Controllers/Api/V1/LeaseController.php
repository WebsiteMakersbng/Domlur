<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class LeaseController extends Controller
{
    /** A PM's tenants across their properties (or every lease, for staff). */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Lease::with(['listing:id,title,owner_id', 'tenantProfile.user:id,name,phone', 'signatures']);

        if (! $user->isAdmin()) {
            $query->whereHas('listing', fn ($l) => $l->where('owner_id', $user->id));
        }

        return ApiResponse::ok($query->latest()->get()->map(fn (Lease $l) => [
            ...$this->present($l),
            'tenant_id' => $l->tenantProfile->user_id ?? null,
            'tenant_name' => $l->tenantProfile->user->name ?? null,
            'tenant_phone' => $l->tenantProfile->user->phone ?? null,
        ]));
    }

    /** A tenant's own lease history — sequential leases are the whole point of this table. */
    public function mine(Request $request)
    {
        $profile = $request->user()->tenantProfile;
        if (! $profile) {
            return ApiResponse::ok([]);
        }

        $leases = $profile->leases()->with(['listing:id,title,owner_id', 'signatures'])->orderByDesc('start_date')->get();

        return ApiResponse::ok($leases->map($this->present(...)));
    }

    public function requestRenewal(Request $request, Lease $lease, NotificationDispatcher $notifications)
    {
        $this->authorize('requestRenewal', $lease);

        $lease->update(['renewal_requested_at' => now()]);

        if ($lease->listing?->owner) {
            $notifications->notify(
                $lease->listing->owner,
                'lease',
                'Renewal requested',
                "{$request->user()->name} requested a renewal for \"{$lease->listing->title}\"."
            );
        }

        return ApiResponse::ok($this->present($lease));
    }

    /**
     * Ends the current lease and starts the next one — a PM can do this any time for an
     * active lease, whether or not the tenant asked first (real-world rent revisions
     * happen at the PM's initiative, not only on tenant request). A pending
     * renewal_requested_at is informational only; it is not a precondition.
     */
    public function renew(Request $request, Lease $lease, NotificationDispatcher $notifications)
    {
        $this->authorize('manage', $lease);

        if ($lease->status !== 'active') {
            return ApiResponse::error('lease_not_active', 'Only an active lease can be renewed.', 422);
        }

        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after:start_date'],
            'rent_amount' => ['nullable', 'integer', 'min:1'],
            'deposit_amount' => ['nullable', 'integer', 'min:0'],
        ]);

        $lease->update(['status' => 'expired']);

        $newLease = Lease::create([
            'tenant_profile_id' => $lease->tenant_profile_id,
            'listing_id' => $lease->listing_id,
            'start_date' => $data['start_date'] ?? now(),
            'end_date' => $data['end_date'] ?? null,
            'rent_amount' => $data['rent_amount'] ?? $lease->rent_amount,
            'deposit_amount' => $data['deposit_amount'] ?? $lease->deposit_amount,
            'status' => 'active',
        ]);

        if ($tenantUser = $lease->tenantProfile?->user) {
            $rentChanged = $newLease->rent_amount !== $lease->rent_amount;
            $message = $rentChanged
                ? "Your lease on \"{$lease->listing->title}\" has been renewed. New rent: ₹{$newLease->rent_amount}/month."
                : "Your lease on \"{$lease->listing->title}\" has been renewed.";
            $notifications->notify($tenantUser, 'lease', 'Lease renewed', $message);
        }

        return ApiResponse::ok($this->present($newLease->load('listing:id,title')));
    }

    public function updateStatus(Request $request, Lease $lease, NotificationDispatcher $notifications)
    {
        $this->authorize('manage', $lease);

        $data = $request->validate(['status' => ['required', 'in:expired,terminated']]);
        $lease->update($data);

        if ($lease->tenantProfile?->user) {
            $notifications->notify(
                $lease->tenantProfile->user,
                'lease',
                'Lease update',
                "Your lease on \"{$lease->listing->title}\" is now {$data['status']}."
            );
        }

        return ApiResponse::ok($this->present($lease));
    }

    /** PM checks off move-in/move-out items; tenant sees the same checklist read-only from their own views. */
    public function updateChecklist(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        $data = $request->validate([
            'move_in_checklist' => ['sometimes', 'array'],
            'move_out_checklist' => ['sometimes', 'array'],
        ]);

        $lease->update($data);

        return ApiResponse::ok($this->present($lease));
    }

    /** PM records one deduction from the deposit (damages, unpaid dues, etc.) — additive, not a replacement. */
    public function addDepositDeduction(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        if ($lease->deposit_status === 'refunded') {
            return ApiResponse::error('deposit_already_refunded', 'This deposit has already been refunded in full.', 422);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $deductions = $lease->deposit_deductions ?? [];
        $deductions[] = ['reason' => $data['reason'], 'amount' => $data['amount'], 'created_at' => now()->toIso8601String()];

        $lease->update(['deposit_deductions' => $deductions, 'deposit_status' => 'partially_deducted']);

        return ApiResponse::ok($this->present($lease));
    }

    /** Marks the remaining deposit as returned to the tenant — the terminal state for this lease's deposit. */
    public function refundDeposit(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        $lease->update(['deposit_status' => 'refunded']);

        return ApiResponse::ok($this->present($lease));
    }

    /**
     * Custom lightweight e-signature — typed full name + a consent checkbox, recorded with
     * timestamp and IP. Both the PM and the tenant sign independently from their own lease
     * view; this is additive only, never gating anything else a lease can already do.
     */
    public function sign(Request $request, Lease $lease)
    {
        $this->authorize('view', $lease);

        if ($lease->signatures()->where('user_id', $request->user()->id)->exists()) {
            return ApiResponse::error('already_signed', 'You have already signed this lease.', 422);
        }

        $data = $request->validate([
            'signed_name' => ['required', 'string', 'max:150'],
            'agree' => ['required', 'accepted'],
        ]);

        $lease->signatures()->create([
            'user_id' => $request->user()->id,
            'signed_name' => $data['signed_name'],
            'ip_address' => $request->ip(),
            'signed_at' => now(),
        ]);

        return ApiResponse::ok($this->present($lease->fresh()->load('signatures')), status: 201);
    }

    private function present(Lease $l): array
    {
        return [
            'id' => $l->id,
            'listing_id' => $l->listing_id,
            'listing_title' => $l->listing->title ?? null,
            'start_date' => $l->start_date->toDateString(),
            'end_date' => $l->end_date?->toDateString(),
            'rent_amount' => $l->rent_amount,
            'deposit_amount' => $l->deposit_amount,
            'deposit_status' => $l->deposit_status,
            'deposit_deductions' => $l->deposit_deductions ?? [],
            'status' => $l->status,
            'renewal_requested_at' => $l->renewal_requested_at?->toIso8601String(),
            'move_in_checklist' => $l->moveInChecklist(),
            'move_out_checklist' => $l->moveOutChecklist(),
            'signatures' => $l->signatures->map(fn ($s) => [
                'user_id' => $s->user_id,
                'signed_name' => $s->signed_name,
                'signed_at' => $s->signed_at->toIso8601String(),
            ])->values(),
            'pm_signed' => $l->signatures->contains(fn ($s) => $s->user_id === $l->listing?->owner_id),
            'tenant_signed' => $l->signatures->contains(fn ($s) => $s->user_id === $l->tenantProfile?->user_id),
        ];
    }
}
