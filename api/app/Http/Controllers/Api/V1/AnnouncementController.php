<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Listing;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    /**
     * A PM sees what they've posted; a tenant sees announcements from the PM
     * of their currently active lease (broadcast, or scoped to their listing);
     * admin sees everything.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isPropertyManager()) {
            $query = Announcement::where('posted_by', $user->id);
        } elseif ($user->isAdmin()) {
            $query = Announcement::query();
        } else {
            $activeLease = $user->tenantProfile?->activeLease;
            if (! $activeLease || ! $activeLease->listing) {
                return ApiResponse::ok([]);
            }
            $query = Announcement::where('posted_by', $activeLease->listing->owner_id)
                ->where(fn ($q) => $q->whereNull('listing_id')->orWhere('listing_id', $activeLease->listing_id));
        }

        return ApiResponse::ok($query->with('listing:id,title')->latest()->get()->map($this->present(...)));
    }

    public function store(Request $request, NotificationDispatcher $notifications)
    {
        $this->authorize('create', Announcement::class);

        $data = $request->validate([
            'listing_id' => ['nullable', 'exists:listings,id'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string'],
            'type' => ['nullable', 'in:notice,water_shutdown,maintenance,community,emergency'],
        ]);

        if (! empty($data['listing_id'])) {
            $owns = Listing::where('id', $data['listing_id'])->where('owner_id', $request->user()->id)->exists();
            if (! $owns && ! $request->user()->isAdmin()) {
                return ApiResponse::error('forbidden', 'You can only scope an announcement to your own listing.', 403);
            }
        }

        $announcement = Announcement::create($data + ['posted_by' => $request->user()->id, 'type' => $data['type'] ?? 'notice']);

        $listingIds = $data['listing_id']
            ? [$data['listing_id']]
            : Listing::where('owner_id', $request->user()->id)->pluck('id');

        $affectedTenants = User::whereHas(
            'tenantProfile.leases',
            fn ($q) => $q->where('status', 'active')->whereIn('listing_id', $listingIds)
        )->get();

        foreach ($affectedTenants as $tenant) {
            $notifications->notify($tenant, 'announcement', $announcement->title, $announcement->body);
        }

        return ApiResponse::ok($this->present($announcement), status: 201);
    }

    public function update(Request $request, Announcement $announcement)
    {
        $this->authorize('update', $announcement);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'body' => ['sometimes', 'string'],
            'type' => ['sometimes', 'in:notice,water_shutdown,maintenance,community'],
        ]);

        $announcement->update($data);

        return ApiResponse::ok($this->present($announcement));
    }

    public function destroy(Request $request, Announcement $announcement)
    {
        $this->authorize('delete', $announcement);
        $announcement->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    private function present(Announcement $a): array
    {
        return [
            'id' => (int) $a->id,
            'listing_id' => $a->listing_id !== null ? (int) $a->listing_id : null,
            'listing_title' => $a->listing->title ?? null,
            'title' => (string) $a->title,
            'body' => (string) $a->body,
            'type' => (string) ($a->type ?? 'notice'),
            'created_at' => $a->created_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }
}
