<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\PropertyApplication;
use App\Models\Role;
use App\Models\TenantProfile;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The formal apply-to-rent pipeline — distinct from the lightweight `leads`
 * endpoint, which stays for casual "I'm interested" messages. No state
 * machine library: an inline transition check is enough here, matching how
 * ContactReveal's quota logic already works in this codebase.
 */
class PropertyApplicationController extends Controller
{
    private const TRANSITIONS = [
        'applied' => ['under_review', 'rejected'],
        'under_review' => ['shortlisted', 'rejected'],
        'shortlisted' => ['kyc_pending', 'approved', 'rejected'],
        'kyc_pending' => ['approved', 'rejected'],
    ];

    public function store(Request $request)
    {
        $data = $request->validate(['listing_id' => ['required', 'exists:listings,id']]);

        if ($request->user()->isPropertyManager()) {
            return ApiResponse::error('pm_cannot_apply', 'Property managers cannot apply to rent a listing.', 422);
        }

        // firstOrCreate() on (user_id, listing_id) alone would silently resurrect a withdrawn or
        // rejected application forever instead of starting a fresh one — only block a genuinely
        // active application already in progress; a terminal one shouldn't stop a re-application.
        $existing = PropertyApplication::where('user_id', $request->user()->id)
            ->where('listing_id', $data['listing_id'])
            ->whereNotIn('status', PropertyApplication::TERMINAL_STATUSES)
            ->first();

        if ($existing) {
            return ApiResponse::ok($this->present($existing), message: 'You already have an application in progress for this listing.');
        }

        $application = PropertyApplication::create([
            'user_id' => $request->user()->id,
            'listing_id' => $data['listing_id'],
            'status' => 'applied',
        ]);

        return ApiResponse::ok($this->present($application), message: 'Application submitted.', status: 201);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = PropertyApplication::with(['listing:id,title,owner_id', 'applicant:id,name,phone']);

        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('listing', fn ($l) => $l->where('owner_id', $user->id));
            });
        }

        return ApiResponse::ok($query->latest()->get()->map($this->present(...)));
    }

    public function show(Request $request, PropertyApplication $propertyApplication)
    {
        $this->authorize('view', $propertyApplication);

        return ApiResponse::ok($this->present($propertyApplication->load(['listing', 'applicant:id,name,phone'])));
    }

    public function updateStatus(Request $request, PropertyApplication $propertyApplication, AuditLogger $audit, NotificationDispatcher $notifications)
    {
        $this->authorize('updateStatus', $propertyApplication);

        $data = $request->validate(['status' => ['required', 'in:under_review,shortlisted,kyc_pending,approved,rejected']]);

        $allowed = self::TRANSITIONS[$propertyApplication->status] ?? [];
        if (! in_array($data['status'], $allowed, true)) {
            return ApiResponse::error(
                'invalid_transition',
                "Cannot move from {$propertyApplication->status} to {$data['status']}.",
                422
            );
        }

        $from = $propertyApplication->status;

        if ($data['status'] === 'approved') {
            DB::transaction(function () use ($propertyApplication, $request, $audit, $notifications) {
                $this->onboardApplicant($propertyApplication, $audit, $request);
                $this->rejectSiblingApplications($propertyApplication, $notifications);
            });
        } else {
            $propertyApplication->update($data);
        }

        $audit->log('property_application.status_changed', $request->user(), $propertyApplication, ['from' => $from, 'to' => $data['status']]);

        $notifications->notify(
            $propertyApplication->applicant,
            'application_status',
            'Application update',
            "Your application for \"{$propertyApplication->listing->title}\" is now {$data['status']}."
        );

        return ApiResponse::ok($this->present($propertyApplication->fresh()));
    }

    /**
     * Turns an approved application into the real thing it was always supposed to produce — a
     * Lease on the applicant's own account. Previously "approved" was a dead-end label: no Lease,
     * no TenantProfile, nothing — the only place a Lease was ever created was a PM manually typing
     * a stranger's name and phone into a completely disconnected form. That gap meant a real
     * applicant could be "approved" and still never see a lease, raise a ticket, or appear on
     * their own tenant dashboard.
     */
    private function onboardApplicant(PropertyApplication $application, AuditLogger $audit, Request $request): void
    {
        $listing = $application->listing;

        $profile = TenantProfile::firstOrCreate(['user_id' => $application->user_id]);

        // Same idiom already used in Admin\PmApplicationController::review() for granting a role
        // to an already-existing user — idempotent, safe to call whether or not they have it yet.
        $application->applicant->roles()->syncWithoutDetaching(Role::where('slug', Role::TENANT)->value('id'));

        $lease = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now(),
            'rent_amount' => $listing->rent,
            'deposit_amount' => $listing->deposit,
            'status' => 'active',
        ]);

        $application->update(['status' => 'approved', 'lease_id' => $lease->id]);
        $audit->log('property_application.approved_to_lease', $request->user(), $lease, ['property_application_id' => $application->id]);
    }

    /**
     * Once one applicant is approved for a listing, every other still-pending applicant on that
     * *same listing* is correctly out — a listing has one active lease at a time. Scoped strictly
     * to listing_id, not the PM's other listings, and never touches an already-terminal
     * application (rejected/withdrawn stay exactly as they are).
     */
    private function rejectSiblingApplications(PropertyApplication $approved, NotificationDispatcher $notifications): void
    {
        $siblings = PropertyApplication::with('applicant')
            ->where('listing_id', $approved->listing_id)
            ->where('id', '!=', $approved->id)
            ->whereNotIn('status', PropertyApplication::TERMINAL_STATUSES)
            ->get();

        foreach ($siblings as $sibling) {
            $sibling->update(['status' => 'rejected']);
            $notifications->notify(
                $sibling->applicant,
                'application_status',
                'Application update',
                "Your application for \"{$approved->listing->title}\" is now rejected — the property manager chose another applicant."
            );
        }
    }

    public function withdraw(Request $request, PropertyApplication $propertyApplication)
    {
        $this->authorize('withdraw', $propertyApplication);

        $propertyApplication->update(['status' => 'withdrawn']);

        return ApiResponse::ok($this->present($propertyApplication));
    }

    private function present(PropertyApplication $a): array
    {
        return [
            'id' => $a->id,
            'listing_id' => $a->listing_id,
            'listing_title' => $a->listing->title ?? null,
            'applicant_id' => $a->user_id,
            'applicant_name' => $a->applicant->name ?? null,
            'applicant_phone' => $a->applicant->phone ?? null,
            'status' => $a->status,
            'lease_id' => $a->lease_id,
            'created_at' => $a->created_at->toIso8601String(),
        ];
    }
}
