<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Staff-only — gated by the 'admin' middleware alias on its routes. */
class ModerationController extends Controller
{
    public function pendingListings()
    {
        $listings = Listing::with(['locality', 'city', 'owner'])->where('status', 'pending')->latest()->get();

        return ApiResponse::ok($listings->map(fn ($l) => [
            'id' => $l->id,
            'title' => $l->title,
            'owner' => $l->owner->name ?? null,
            'locality' => $l->locality->name ?? null,
            'rent' => $l->rent,
            'created_at' => $l->created_at->toIso8601String(),
        ]));
    }

    /**
     * Per-PM, per-status listing counts — a cheap SQL aggregate so the
     * PM summary table is correct regardless of how many listings exist,
     * rather than derived by paging through (and potentially truncating)
     * the full listing set client-side.
     */
    public function listingCounts()
    {
        $rows = Listing::selectRaw('owner_id, status, count(*) as total')
            ->groupBy('owner_id', 'status')
            ->get();

        return ApiResponse::ok($rows->map(fn ($r) => [
            'owner_id' => $r->owner_id,
            'status' => $r->status,
            'total' => (int) $r->total,
        ]));
    }

    /** Every property regardless of status, filterable per PM — the pending queue above only ever shows one slice of this. */
    public function allListings(Request $request)
    {
        $query = Listing::with([
            'locality', 'city', 'owner:id,name,phone',
            'photos' => fn ($photos) => $photos->orderBy('id')->limit(1),
        ])
            ->withCount('photos')
            ->orderBy('owner_id')
            ->latest();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($ownerId = $request->integer('owner_id')) {
            $query->where('owner_id', $ownerId);
        }

        // Only ever unbounded when the admin explicitly asks for one PM (or
        // narrows by status) — an unfiltered "everything" request is capped
        // since nothing needs all ~3,400 rows in one table render.
        if (! $request->input('status') && ! $request->integer('owner_id')) {
            $query->limit(1000);
        }

        $listings = $query->get();

        return ApiResponse::ok($listings->map(fn ($l) => [
            'id' => $l->id,
            'title' => $l->title,
            'type' => $l->type,
            'status' => $l->status,
            'owner' => $l->owner ? ['id' => $l->owner->id, 'name' => $l->owner->name, 'phone' => $l->owner->phone] : null,
            'locality' => $l->locality->name ?? null,
            'city' => $l->city->name ?? null,
            'rent' => $l->rent,
            'deposit' => $l->deposit,
            'bhk' => $l->bhk,
            'furnishing' => $l->furnishing,
            'photo_count' => $l->photos_count,
            'photo_preview' => $l->photos->first()?->url(),
            'views' => $l->views,
            'posted_at' => $l->posted_at?->toIso8601String(),
            'bumped_at' => $l->bumped_at?->toIso8601String(),
        ]));
    }

    public function updateListingStatus(Request $request, Listing $listing)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $listing->update($data);

        return ApiResponse::ok(['id' => $listing->id, 'status' => $listing->status]);
    }

    public function users(Request $request)
    {
        $query = User::query()->with('roles:id,slug');
        if ($role = $request->input('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('slug', $role));
        }

        $users = $query->latest()->limit(200)->get(['id', 'name', 'email', 'phone', 'status', 'created_at']);

        return ApiResponse::ok($users->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'status' => $u->status,
            'roles' => $u->roles->pluck('slug'),
            'created_at' => $u->created_at->toIso8601String(),
        ]));
    }

    /**
     * Full-replace over the user's role set. Only a super_admin may grant or
     * revoke super_admin/moderator — otherwise any moderator could use this
     * endpoint to promote themself once roles are freely assignable, which
     * the old single-column `role` field never made this easy to do by
     * accident.
     */
    public function updateUserRoles(Request $request, User $user)
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'in:super_admin,moderator,property_manager,tenant,technician,user'],
        ]);

        $requestedElevated = array_intersect($data['roles'], [Role::SUPER_ADMIN, Role::MODERATOR]);
        $currentlyElevated = $user->roles()->whereIn('slug', [Role::SUPER_ADMIN, Role::MODERATOR])->pluck('slug')->all();
        $elevatedChanging = array_diff($requestedElevated, $currentlyElevated) || array_diff($currentlyElevated, $requestedElevated);

        if ($elevatedChanging && ! $request->user()->isSuperAdmin()) {
            return ApiResponse::error('forbidden', 'Only a super admin may grant or revoke super_admin/moderator.', 403);
        }

        $roleIds = Role::whereIn('slug', $data['roles'])->pluck('id');
        $user->roles()->sync($roleIds);

        return ApiResponse::ok(['id' => $user->id, 'roles' => $user->roles()->pluck('slug')]);
    }

    /** Legacy could only set status at account-creation time — no way to suspend an existing user. */
    public function updateUserStatus(Request $request, User $user)
    {
        $data = $request->validate(['status' => ['required', 'in:active,suspended']]);
        $user->update($data);

        if ($data['status'] === 'suspended') {
            $user->tokens()->delete();
        }

        return ApiResponse::ok(['id' => $user->id, 'status' => $user->status]);
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
        ]);
        $user->update($data);

        return ApiResponse::ok($user);
    }
}
