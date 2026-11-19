<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class LeadController extends Controller
{
    /** Leads on the current user's own listings (or every lead, for staff). */
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Lead::with('listing:id,title,owner_id')->latest();
        if (! $user->isAdmin()) {
            $query->whereHas('listing', fn ($q) => $q->where('owner_id', $user->id));
        }

        return ApiResponse::ok($query->get()->map($this->present(...)));
    }

    /** A user's own expressed interest — recorded since day one but never shown back to them until now. */
    public function mine(Request $request)
    {
        $leads = Lead::with('listing:id,title,owner_id')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return ApiResponse::ok($leads->map($this->present(...)));
    }

    private function present(Lead $l): array
    {
        return [
            'id' => $l->id,
            'listing_id' => $l->listing_id,
            'listing_title' => $l->listing->title ?? null,
            'user_id' => $l->user_id,
            'name' => $l->name,
            'phone' => $l->phone,
            'message' => $l->message,
            'preferred_move_date' => $l->preferred_move_date?->toDateString(),
            'occupancy' => $l->occupancy,
            'source' => $l->source,
            'status' => $l->status,
            'created_at' => $l->created_at->toIso8601String(),
        ];
    }

    /**
     * Public — a prospective tenant expressing interest, no login required. A logged-in
     * submitter never needs to give a phone number: the PM follows up by messaging them
     * in-app (see PmLeads.tsx's "Message" action), not by calling. A guest has no inbox to
     * receive that in, so phone stays the required fallback contact method for them.
     */
    public function store(Request $request)
    {
        // Public route (no auth:sanctum middleware, so a guest can submit too) — the
        // 'sanctum' guard must be named explicitly for $request->user() to see a
        // logged-in submitter's Bearer token; a bare $request->user() is always null here.
        $user = $request->user('sanctum');

        $data = $request->validate([
            'listing_id' => ['required', 'exists:listings,id'],
            'name' => [$user ? 'sometimes' : 'required', 'string', 'max:150'],
            'phone' => [$user ? 'nullable' : 'required', 'string', 'max:20'],
            'message' => ['nullable', 'string'],
            'preferred_move_date' => ['nullable', 'date'],
            'occupancy' => ['nullable', 'string', 'max:50'],
            'source' => ['nullable', 'in:interest,inquiry'],
        ]);

        $lead = Lead::create([
            'listing_id' => $data['listing_id'],
            'name' => $data['name'] ?? $user?->name,
            'phone' => $data['phone'] ?? $user?->phone,
            'message' => $data['message'] ?? null,
            'preferred_move_date' => $data['preferred_move_date'] ?? null,
            'occupancy' => $data['occupancy'] ?? null,
            'user_id' => $user?->id,
            'source' => $data['source'] ?? 'interest',
            'status' => 'new',
        ]);

        $message = $user ? 'Thanks — the owner will message you here on FlatXHub.' : 'Thanks — the owner will be in touch.';

        return ApiResponse::ok(['id' => $lead->id], message: $message, status: 201);
    }
}
