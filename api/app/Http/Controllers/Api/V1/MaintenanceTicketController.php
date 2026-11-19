<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceTicket;
use App\Models\TechnicianProfile;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class MaintenanceTicketController extends Controller
{
    /**
     * The legacy app linked tickets by copied email strings with zero auth
     * check. Here: the tenant who filed it, the owner of the listing, the
     * assigned technician, or staff — enforced via the policy on
     * update/assign/accept, and by scoping the query here on index.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = MaintenanceTicket::with(['listing:id,title', 'tenantProfile.user:id,name', 'assignee:id,name']);

        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->whereHas('tenantProfile', fn ($t) => $t->where('user_id', $user->id))
                    ->orWhereHas('listing', fn ($l) => $l->where('owner_id', $user->id))
                    ->orWhere('assigned_to', $user->id);
            });
        }

        return ApiResponse::ok($query->latest()->get()->map($this->present(...)));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string'],
            'urgency' => ['nullable', 'in:low,medium,high'],
        ]);

        $profile = TenantProfile::firstOrCreate(['user_id' => $request->user()->id]);
        $listingId = $profile->activeLease?->listing_id;
        if (! $listingId) {
            return ApiResponse::error('no_active_lease', 'You need an active lease to raise a ticket.', 422);
        }

        $ticket = MaintenanceTicket::create($data + [
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listingId,
            'urgency' => $data['urgency'] ?? 'medium',
            'status' => 'open',
        ]);

        return ApiResponse::ok($this->present($ticket->load(['listing:id,title', 'tenantProfile.user:id,name'])), message: 'Ticket raised.', status: 201);
    }

    /** PM (or staff) assigns one of their technicians to an open ticket. */
    public function assign(Request $request, MaintenanceTicket $maintenanceTicket, NotificationDispatcher $notifications)
    {
        $this->authorize('assign', $maintenanceTicket);

        $data = $request->validate(['technician_id' => ['required', 'integer']]);

        $technicianQuery = TechnicianProfile::where('user_id', $data['technician_id'])->where('status', 'active');
        if (! $request->user()->isAdmin()) {
            $technicianQuery->where('created_by', $request->user()->id);
        }
        if (! $technicianQuery->exists()) {
            return ApiResponse::error('invalid_technician', 'That technician is not available to you.', 422);
        }

        if ($maintenanceTicket->status !== 'open') {
            return ApiResponse::error('invalid_transition', 'Only an open ticket can be assigned.', 422);
        }

        $maintenanceTicket->update(['assigned_to' => $data['technician_id'], 'status' => 'assigned', 'escalated_at' => null]);
        $maintenanceTicket->load(['listing:id,title', 'tenantProfile.user:id,name', 'assignee:id,name']);

        if ($technician = User::find($data['technician_id'])) {
            $notifications->notify($technician, 'maintenance', 'New job assigned', "You've been assigned a {$maintenanceTicket->category} ticket at \"{$maintenanceTicket->listing->title}\".");
        }
        if ($tenantUser = $maintenanceTicket->tenantProfile?->user) {
            $notifications->notify($tenantUser, 'maintenance', 'Technician assigned', "A technician has been assigned to your {$maintenanceTicket->category} ticket.");
        }

        return ApiResponse::ok($this->present($maintenanceTicket));
    }

    /** The assigned technician accepts the job. */
    public function accept(Request $request, MaintenanceTicket $maintenanceTicket, NotificationDispatcher $notifications)
    {
        $this->authorize('accept', $maintenanceTicket);

        if ($maintenanceTicket->status !== 'assigned') {
            return ApiResponse::error('invalid_transition', 'Only an assigned ticket can be accepted.', 422);
        }

        $maintenanceTicket->update(['status' => 'accepted', 'accepted_at' => now(), 'escalated_at' => null]);
        $maintenanceTicket->load(['listing:id,title', 'tenantProfile.user:id,name', 'assignee:id,name']);

        if ($tenantUser = $maintenanceTicket->tenantProfile?->user) {
            $notifications->notify($tenantUser, 'maintenance', 'Ticket accepted', "Your {$maintenanceTicket->category} ticket has been accepted and will be worked on soon.");
        }

        return ApiResponse::ok($this->present($maintenanceTicket));
    }

    public function update(Request $request, MaintenanceTicket $maintenanceTicket, NotificationDispatcher $notifications)
    {
        $this->authorize('update', $maintenanceTicket);

        $data = $request->validate([
            'status' => ['sometimes', 'in:in_progress,waiting_parts,completed,closed'],
            'technician_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (isset($data['status'])) {
            $user = $request->user();
            $isAssignedTechnician = $user->id === $maintenanceTicket->assigned_to;
            $isOwnerOrAdmin = $user->isAdmin() || $maintenanceTicket->listing?->owner_id === $user->id;

            if ($data['status'] === 'closed') {
                if (! $isOwnerOrAdmin) {
                    return ApiResponse::error('forbidden', 'Only the property manager or staff may close a ticket.', 403);
                }
                if ($maintenanceTicket->status !== 'completed') {
                    return ApiResponse::error('invalid_transition', 'Only a completed ticket can be closed.', 422);
                }
            } elseif (! $isAssignedTechnician) {
                return ApiResponse::error('forbidden', 'Only the assigned technician may update ticket progress.', 403);
            }

            // The technician marking their own work "completed" is the whole
            // signal a PM's separate manual close used to wait for — auto-close
            // right here instead of leaving a completed-but-not-closed limbo
            // state a PM has to remember to act on. A PM/admin closing directly
            // (the branch above) is untouched, for any case that still needs it.
            if ($data['status'] === 'completed' && $isAssignedTechnician) {
                $data['status'] = 'closed';
            }
        }

        if (isset($data['status'])) {
            $data['escalated_at'] = null;
        }

        $maintenanceTicket->update($data);
        $maintenanceTicket->load(['listing:id,title', 'tenantProfile.user:id,name', 'assignee:id,name']);

        if (isset($data['status']) && ($tenantUser = $maintenanceTicket->tenantProfile?->user)) {
            $notifications->notify($tenantUser, 'maintenance', 'Ticket update', "Your {$maintenanceTicket->category} ticket is now {$data['status']}.");
        }

        return ApiResponse::ok($this->present($maintenanceTicket));
    }

    /** Work-proof photo upload — mirrors listing photos, same public disk. */
    public function addPhoto(Request $request, MaintenanceTicket $maintenanceTicket)
    {
        $this->authorize('update', $maintenanceTicket);

        $data = $request->validate(['photo' => ['required', 'image', 'max:5120']]);

        $path = $data['photo']->store('maintenance', 'public');
        $sortOrder = ((int) $maintenanceTicket->photos()->max('sort_order')) + 1;
        $photo = $maintenanceTicket->photos()->create(['path' => $path, 'sort_order' => $sortOrder]);

        return ApiResponse::ok(['id' => $photo->id, 'path' => $photo->path], status: 201);
    }

    private function present(MaintenanceTicket $t): array
    {
        return [
            'id' => $t->id,
            'listing_id' => $t->listing_id,
            'listing_title' => $t->listing->title ?? null,
            'tenant_id' => $t->tenantProfile->user_id ?? null,
            'tenant_name' => $t->tenantProfile->user->name ?? null,
            'category' => $t->category,
            'description' => $t->description,
            'urgency' => $t->urgency,
            'status' => $t->status,
            'assigned_to' => $t->assigned_to,
            'assignee_name' => $t->assignee->name ?? null,
            'accepted_at' => $t->accepted_at?->toIso8601String(),
            'technician_notes' => $t->technician_notes,
            'photos' => $t->relationLoaded('photos') ? $t->photos->pluck('path') : null,
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
