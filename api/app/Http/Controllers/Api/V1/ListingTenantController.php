<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\Role;
use App\Models\TenantProfile;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Legacy's "+ Add New Tenant" let a PM create the tenant's login account and
 * lease record in one step, before the tenant ever signs in themself. This
 * is that same real-world flow: the owner of the listing invites a tenant by
 * phone, we create (or reuse) the account, attach the `tenant` role, and
 * open a real Lease — no separate "PM-issued password" to manage.
 */
class ListingTenantController extends Controller
{
    public function store(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'rent_amount' => ['nullable', 'integer', 'min:1'],
            'deposit_amount' => ['nullable', 'integer', 'min:0'],
            'emergency_contact' => ['nullable', 'string', 'max:50'],
        ]);

        $phone = preg_replace('/\D+/', '', $data['phone']);
        $phone = strlen($phone) > 10 ? substr($phone, -10) : $phone;

        $user = User::firstOrCreate(
            ['phone' => $phone],
            ['name' => $data['name'], 'status' => 'active', 'email' => Str::slug($data['name']).'-'.$phone.'@pending.flatxhub.test']
        );

        if ($user->wasRecentlyCreated) {
            $user->roles()->attach(Role::whereIn('slug', [Role::USER, Role::TENANT])->pluck('id'));
        } elseif (! $user->hasRole(Role::TENANT)) {
            $user->roles()->attach(Role::where('slug', Role::TENANT)->value('id'));
        }

        $profile = TenantProfile::firstOrCreate(
            ['user_id' => $user->id],
            ['emergency_contact' => $data['emergency_contact'] ?? null]
        );
        if (isset($data['emergency_contact'])) {
            $profile->update(['emergency_contact' => $data['emergency_contact']]);
        }

        $lease = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => $data['start_date'] ?? now(),
            'end_date' => $data['end_date'] ?? null,
            'rent_amount' => $data['rent_amount'] ?? $listing->rent,
            'deposit_amount' => $data['deposit_amount'] ?? $listing->deposit,
            'status' => 'active',
        ]);

        return ApiResponse::ok([
            'lease_id' => $lease->id,
            'tenant_profile_id' => $profile->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'is_new_account' => $user->wasRecentlyCreated,
        ], message: $user->wasRecentlyCreated
            ? 'Tenant invited — they can sign in with this phone number.'
            : 'Existing tenant linked to a new lease on this listing.', status: 201);
    }
}
