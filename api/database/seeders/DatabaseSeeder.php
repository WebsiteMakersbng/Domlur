<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Conversation;
use App\Models\Coupon;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\Locality;
use App\Models\MaintenanceTicket;
use App\Models\Notification;
use App\Models\PmApplication;
use App\Models\PropertyApplication;
use App\Models\RentPayment;
use App\Models\Review;
use App\Models\Role;
use App\Models\TechnicianProfile;
use App\Models\TenantProfile;
use App\Models\User;
use App\Models\VisitRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local-only demo data.
 *
 * Listings are the REAL scraped catalog from database/seeders/data/flatx_data_unique.json
 * (3,399 real properties from flatx.co: title, rent, locality, bhk,
 * amenities, description, photo URLs) — every field carried across, per
 * the owner's request, rather than inventing synthetic listing text.
 * Photos stay as external URLs (nothing downloaded/re-hosted); the scrape
 * has no owner/contact PII, so every listing is attributed to one of our
 * own fictional seed accounts, never a real flatx.co identity.
 */
class DatabaseSeeder extends Seeder
{
    private array $localityCache = [];

    private array $amenityMap = [];

    /** @var array<string,int> role slug => id */
    private array $roleIds = [];

    public function run(): void
    {
        $this->command?->info('Seeding FlatXHub (rentxhub)...');
        $this->roleIds = Role::pluck('id', 'slug')->all();

        $city = City::create(['name' => 'Bengaluru', 'slug' => 'bengaluru', 'is_active' => true]);
        foreach ([['Hyderabad', 'hyderabad'], ['Pune', 'pune'], ['Mumbai', 'mumbai']] as [$n, $s]) {
            City::create(['name' => $n, 'slug' => $s, 'is_active' => false]);
        }

        $this->seedAmenities();
        [$pmIds, $pendingApplicantIds] = $this->seedPropertyManagers();
        $tenantIds = $this->seedTenants();
        $technicianIds = $this->seedTechnicians($pmIds);
        $this->seedStaff();
        $this->seedRealListings($city, $pmIds);

        $listingIds = Listing::inRandomOrder()->limit(60)->pluck('id')->all();

        $this->seedPropertyApplications(array_merge($tenantIds, $pendingApplicantIds), $listingIds);
        $this->seedTenantOperationalData($tenantIds, $technicianIds);
        $this->seedVisitRequests(array_merge($tenantIds, $pendingApplicantIds), $listingIds);
        $this->seedAnnouncements($pmIds, $listingIds);
        $this->seedConversations($pmIds, $tenantIds, $technicianIds);
        $this->seedAuditLogs($pmIds);
        $this->seedEngagementExtras($pmIds, $tenantIds, $technicianIds, $listingIds);

        $this->command?->info('Done. '.Listing::count().' listings seeded.');
    }

    private function attachRoles(User $user, array $slugs): void
    {
        $ids = array_map(fn ($s) => $this->roleIds[$s], $slugs);
        $user->roles()->attach($ids);
    }

    private function seedAmenities(): void
    {
        $names = [
            'Wifi', 'Parking', 'AC', 'Lift', 'Power Backup', 'Gym', 'Swimming Pool', 'Security',
            'Water Purifier', 'Washing Machine', 'Fridge', 'Gated Community', 'Pets Allowed',
            'Non-Veg Allowed', 'Balcony', 'Housekeeping',
        ];
        foreach ($names as $name) {
            $a = Amenity::create(['name' => $name, 'slug' => Str::slug($name)]);
            $this->amenityMap[strtolower($name)] = $a->id;
        }

        $this->amenityMap['air conditioning'] = $this->amenityMap['ac'];
        $this->amenityMap['lift/elevator'] = $this->amenityMap['lift'];
        $this->amenityMap['elevator'] = $this->amenityMap['lift'];
        $this->amenityMap['water_heater'] = $this->amenityMap['water purifier'];
        $this->amenityMap['gated community'] = $this->amenityMap['gated community'];
        $this->amenityMap['pool'] = $this->amenityMap['swimming pool'];
        $this->amenityMap['security'] = $this->amenityMap['security'];
        $this->amenityMap['furnished'] = null;
    }

    /** @return array{0:list<int>,1:list<int>} [approved PM ids, pending/rejected applicant ids] */
    private function seedPropertyManagers(): array
    {
        $firstM = ['Aditya', 'Rahul', 'Karthik', 'Vikram', 'Arjun', 'Sandeep', 'Nikhil', 'Rohit', 'Manish', 'Praveen', 'Ganesh', 'Harsha'];
        $firstF = ['Ananya', 'Priya', 'Sneha', 'Divya', 'Kavya', 'Shruti', 'Meera', 'Lakshmi', 'Pooja', 'Nandini'];
        $last = ['Sharma', 'Reddy', 'Iyer', 'Nair', 'Rao', 'Kulkarni', 'Menon', 'Gowda', 'Patel', 'Krishnan', 'Desai', 'Verma'];

        $makeUser = function (int $i) use ($firstM, $firstF, $last) {
            $male = rand(0, 1) === 0;
            $name = ($male ? $firstM[array_rand($firstM)] : $firstF[array_rand($firstF)]).' '.$last[array_rand($last)];

            return User::create([
                'name' => $name,
                'phone' => (string) (9800000000 + $i * 137 + rand(1, 99)),
                'email' => Str::slug($name).$i.'@example.test',
                'status' => 'active',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ]);
        };

        // The admin who reviews applications, referenced before seedStaff() creates the real one.
        $reviewerPlaceholder = null;

        $approvedIds = [];
        for ($i = 0; $i < 55; $i++) {
            $user = $makeUser($i);
            $this->attachRoles($user, [Role::USER, Role::PROPERTY_MANAGER]);
            PmApplication::create([
                'user_id' => $user->id,
                'business_name' => $user->name.' Properties',
                'status' => 'approved',
                'reviewed_at' => now()->subDays(rand(5, 60)),
            ]);
            $approvedIds[] = $user->id;
        }

        // Non-empty admin queue: some still pending, a couple rejected — no role attached for these.
        $applicantIds = [];
        for ($i = 55; $i < 62; $i++) {
            $user = $makeUser($i);
            $this->attachRoles($user, [Role::USER]);
            PmApplication::create([
                'user_id' => $user->id,
                'business_name' => $user->name.' Rentals',
                'business_details' => 'Looking to list a few properties in Bengaluru.',
                'status' => $i < 60 ? 'pending' : 'rejected',
                'reviewed_at' => $i >= 60 ? now()->subDays(rand(1, 10)) : null,
            ]);
            $applicantIds[] = $user->id;
        }

        return [$approvedIds, $applicantIds];
    }

    /** @return list<int> tenant user ids */
    private function seedTenants(): array
    {
        $firstM = ['Niranjan', 'Vikramaditya', 'Ankit', 'Ramesh', 'Suresh', 'Deepak'];
        $firstF = ['Priya', 'Ritika', 'Aishwarya', 'Bhavana', 'Chaitra', 'Sahana'];
        $last = ['Kumar', 'Roy', 'Gowda', 'Patel', 'Sharma', 'Nair'];

        $ids = [];
        for ($i = 0; $i < 30; $i++) {
            $male = rand(0, 1) === 0;
            $name = ($male ? $firstM[array_rand($firstM)] : $firstF[array_rand($firstF)]).' '.$last[array_rand($last)];
            $user = User::create([
                'name' => $name,
                'phone' => (string) (9700000000 + $i * 211 + rand(1, 99)),
                'email' => Str::slug($name).$i.'@example.test',
                'status' => 'active',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ]);
            $this->attachRoles($user, [Role::USER, Role::TENANT]);
            TenantProfile::create(['user_id' => $user->id]);
            $ids[] = $user->id;
        }

        return $ids;
    }

    /** @return list<int> technician user ids */
    private function seedTechnicians(array $pmIds): array
    {
        $first = ['Manoj', 'Suresh', 'Ravi', 'Ganesh', 'Anil', 'Vinay', 'Prakash', 'Shankar', 'Mahesh', 'Raju'];
        $last = ['Kumar', 'Naik', 'Shetty', 'Achari', 'Rao'];

        $ids = [];
        for ($i = 0; $i < 9; $i++) {
            $name = $first[array_rand($first)].' '.$last[array_rand($last)];
            $user = User::create([
                'name' => $name,
                'phone' => (string) (9600000000 + $i * 173 + rand(1, 99)),
                'email' => Str::slug($name).$i.'@example.test',
                'status' => 'active',
                'phone_verified_at' => now(),
            ]);
            $this->attachRoles($user, [Role::USER, Role::TECHNICIAN]);
            TechnicianProfile::create([
                'user_id' => $user->id,
                'created_by' => $pmIds[array_rand($pmIds)],
                'status' => $i === 0 ? 'disabled' : 'active',
            ]);
            $ids[] = $user->id;
        }

        return $ids;
    }

    private function seedStaff(): void
    {
        // LOCAL DEV ONLY — email + password login for the seeded Super Admin
        // (the web login is email/password only for now; no OTP). Override via
        // SEED_ADMIN_PASSWORD in .env, and change it before any real deployment.
        $admin = User::create([
            'name' => 'Ram Admin',
            'phone' => '9990000001',
            'email' => env('SEED_ADMIN_EMAIL', 'admin@flatxhub.test'),
            'password' => env('SEED_ADMIN_PASSWORD', 'Admin@123'),
            'status' => 'active',
        ]);
        $this->attachRoles($admin, [Role::SUPER_ADMIN]);

        $mod = User::create(['name' => 'Priya Moderation', 'phone' => '9990000002', 'email' => 'mod@flatxhub.test', 'status' => 'active']);
        $this->attachRoles($mod, [Role::MODERATOR]);
    }

    private function seedRealListings(City $city, array $ownerIds): void
    {
        $path = database_path('seeders/data/flatx_data_unique.json');
        if (! file_exists($path)) {
            $this->command?->warn("flatx_data_unique.json not found at $path — skipping real listings.");

            return;
        }

        $json = json_decode(file_get_contents($path), true);
        $properties = $json['properties'] ?? [];
        $this->command?->info('Importing '.count($properties).' real listings from the flatx.co scrape...');

        $imported = 0;
        foreach ($properties as $p) {
            $rent = $p['rent_inr'] ?? null;
            $localityName = trim($p['location']['locality'] ?? '');
            if (! $rent || $rent <= 0 || $localityName === '') {
                continue;
            }

            $locality = $this->localityFor($city, $localityName, $p['location']['latitude'] ?? null, $p['location']['longitude'] ?? null);

            $title = $p['listing_title'] ?? ('Listing in '.$localityName);
            $type = str_starts_with($title, 'Flatmate Wanted') ? 'flatmate'
                : (str_starts_with($title, 'Room Available') ? 'room' : 'flat');

            $furnishingRaw = strtolower(($p['furnishing_status'] ?? '').' '.implode(' ', $p['amenities'] ?? []));
            $furnishing = str_contains($furnishingRaw, 'semi') ? 'semi_furnished'
                : (str_contains($furnishingRaw, 'furnished') ? 'furnished' : 'semi_furnished');

            $postedAt = $p['listing_metadata']['posted_date'] ?? null;

            $listing = Listing::create([
                'owner_id' => $ownerIds[array_rand($ownerIds)],
                'type' => $type,
                'city_id' => $city->id,
                'locality_id' => $locality->id,
                'title' => mb_substr($title, 0, 200),
                'slug' => Str::slug(mb_substr($title, 0, 150)).'-'.($p['listing_id'] ?? Str::random(6)),
                'description' => $p['description'] ?? null,
                'rent' => (int) $rent,
                // The scrape has no structured deposit field (only 44/3399 mention
                // one in free text) — owner's decision was a uniform 3x-rent backfill
                // rather than leaving it blank or text-extracting from descriptions.
                'deposit' => (int) $rent * 3,
                'maintenance' => 0,
                'bhk' => $p['bedrooms'] ?? null,
                'furnishing' => $furnishing,
                'gender_preference' => 'any',
                'spots' => $type === 'flat' ? 1 : rand(1, 2),
                'status' => 'approved',
                'lat' => $p['location']['latitude'] ?? null,
                'lng' => $p['location']['longitude'] ?? null,
                'views' => rand(0, 400),
                'posted_at' => $postedAt ? \Illuminate\Support\Carbon::parse($postedAt) : now()->subMinutes(rand(1, 60000)),
                'bumped_at' => rand(1, 100) <= 40 ? now()->subMinutes(rand(1, 5000)) : null,
            ]);

            foreach (($p['amenities'] ?? []) as $raw) {
                $id = $this->amenityMap[strtolower(trim($raw))] ?? null;
                if ($id) {
                    $listing->amenities()->syncWithoutDetaching([$id]);
                }
            }

            $urls = $p['images']['image_urls'] ?? [];
            foreach (array_slice($urls, 0, 8) as $i => $url) {
                $listing->photos()->create(['path' => $url, 'sort_order' => $i]);
            }

            $imported++;
        }

        $this->command?->info("Imported $imported real listings.");
    }

    private function localityFor(City $city, string $name, $lat, $lng): Locality
    {
        $key = strtolower($name);
        if (isset($this->localityCache[$key])) {
            return $this->localityCache[$key];
        }

        $slug = Str::slug($name);
        $locality = Locality::firstOrCreate(
            ['city_id' => $city->id, 'slug' => $slug],
            ['name' => ucwords($name), 'lat' => $lat, 'lng' => $lng]
        );

        return $this->localityCache[$key] = $locality;
    }

    private function seedPropertyApplications(array $applicantIds, array $listingIds): void
    {
        $statuses = ['applied', 'under_review', 'shortlisted', 'kyc_pending', 'approved', 'rejected', 'withdrawn'];
        foreach ($statuses as $i => $status) {
            PropertyApplication::create([
                'user_id' => $applicantIds[array_rand($applicantIds)],
                'listing_id' => $listingIds[array_rand($listingIds)],
                'status' => $status,
            ]);
        }
        // A few extra `applied` ones so a PM's queue isn't a single row per status.
        for ($i = 0; $i < 6; $i++) {
            PropertyApplication::create([
                'user_id' => $applicantIds[array_rand($applicantIds)],
                'listing_id' => $listingIds[array_rand($listingIds)],
                'status' => 'applied',
            ]);
        }
    }

    private function seedTenantOperationalData(array $tenantIds, array $technicianIds): void
    {
        $listingIds = Listing::inRandomOrder()->limit(40)->pluck('id')->all();
        if (! $listingIds) {
            return;
        }

        foreach (array_slice($tenantIds, 0, 15) as $i => $userId) {
            $profile = TenantProfile::where('user_id', $userId)->first();
            $listingId = $listingIds[array_rand($listingIds)];

            // The first tenant gets two sequential leases, proving the
            // schema actually supports moving between units over time.
            $isSequentialExample = $i === 0;

            if ($isSequentialExample) {
                $pastLease = Lease::create([
                    'tenant_profile_id' => $profile->id,
                    'listing_id' => $listingIds[array_rand($listingIds)],
                    'start_date' => now()->subMonths(18),
                    'end_date' => now()->subMonths(6),
                    'rent_amount' => rand(9000, 20000),
                    'deposit_amount' => rand(20000, 50000),
                    'status' => 'expired',
                ]);
                $this->seedLedger($pastLease, 6, allPaid: true);
            }

            $lease = Lease::create([
                'tenant_profile_id' => $profile->id,
                'listing_id' => $listingId,
                'start_date' => now()->subMonths(rand(1, 5)),
                'end_date' => now()->addMonths(rand(2, 11)),
                'rent_amount' => rand(9000, 35000),
                'deposit_amount' => rand(20000, 100000),
                'status' => 'active',
                'renewal_requested_at' => rand(1, 100) <= 20 ? now()->subDays(rand(1, 15)) : null,
            ]);
            $this->seedLedger($lease, 4, allPaid: false);

            $profile->update(['kyc_status' => ['pending', 'verified', 'verified', 'rejected'][array_rand([0, 1, 2, 3])]]);

            if (rand(1, 100) <= 50) {
                $statuses = ['open', 'assigned', 'accepted', 'in_progress', 'waiting_parts', 'completed', 'closed'];
                $status = $statuses[array_rand($statuses)];
                $assignTechnician = in_array($status, ['assigned', 'accepted', 'in_progress', 'waiting_parts', 'completed', 'closed'], true);

                $ticket = MaintenanceTicket::create([
                    'tenant_profile_id' => $profile->id,
                    'listing_id' => $listingId,
                    'category' => ['Plumbing', 'Electrical', 'Appliance', 'Pest Control'][array_rand([0, 1, 2, 3])],
                    'description' => 'Reported via the tenant portal.',
                    'urgency' => ['low', 'medium', 'high'][array_rand([0, 1, 2])],
                    'status' => $status,
                    'assigned_to' => $assignTechnician ? $technicianIds[array_rand($technicianIds)] : null,
                    'accepted_at' => in_array($status, ['accepted', 'in_progress', 'waiting_parts', 'completed', 'closed'], true) ? now()->subDays(rand(1, 5)) : null,
                    'technician_notes' => in_array($status, ['completed', 'closed'], true) ? 'Fixed and verified with the tenant.' : null,
                ]);

                if (in_array($status, ['completed', 'closed'], true)) {
                    $ticket->photos()->create(['path' => 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?w=600', 'sort_order' => 0]);
                }
            }
        }
    }

    private function seedLedger(Lease $lease, int $months, bool $allPaid): void
    {
        for ($m = $months - 1; $m >= 0; $m--) {
            $isCurrent = $m === 0;
            RentPayment::create([
                'lease_id' => $lease->id,
                'amount' => $lease->rent_amount,
                'period_month' => now()->subMonths($m)->startOfMonth(),
                'status' => (! $allPaid && $isCurrent) ? 'due' : 'paid',
                'paid_at' => (! $allPaid && $isCurrent) ? null : now()->subMonths($m),
            ]);
        }
    }

    private function seedVisitRequests(array $userIds, array $listingIds): void
    {
        $statuses = ['requested', 'scheduled', 'completed', 'cancelled'];
        foreach ($statuses as $status) {
            VisitRequest::create([
                'listing_id' => $listingIds[array_rand($listingIds)],
                'user_id' => $userIds[array_rand($userIds)],
                'status' => $status,
                'scheduled_at' => $status !== 'requested' ? now()->addDays(rand(1, 10)) : null,
                'notes' => 'Prefer a weekend visit if possible.',
            ]);
        }
    }

    private function seedAnnouncements(array $pmIds, array $listingIds): void
    {
        Announcement::create([
            'posted_by' => $pmIds[0],
            'listing_id' => null,
            'title' => 'Scheduled water shutdown this weekend',
            'body' => 'Water supply will be interrupted Saturday 10am-2pm for tank cleaning.',
            'type' => 'water_shutdown',
        ]);
        Announcement::create([
            'posted_by' => $pmIds[1],
            'listing_id' => $listingIds[array_rand($listingIds)],
            'title' => 'Lift maintenance notice',
            'body' => 'The lift will be serviced on Monday. Please use the stairs between 9-11am.',
            'type' => 'maintenance',
        ]);
    }

    private function seedConversations(array $pmIds, array $tenantIds, array $technicianIds): void
    {
        // One thread per relationship shape: user<->PM, tenant<->PM, PM<->technician.
        $pairs = [
            [$tenantIds[0], $pmIds[0], 'Is this flat still available for viewing this week?'],
            [$tenantIds[1], $pmIds[1], 'Can you send the maintenance schedule for this month?'],
            [$pmIds[2], $technicianIds[0], 'Can you take the plumbing ticket at Koramangala today?'],
        ];

        foreach ($pairs as [$userA, $userB, $firstMessage]) {
            $conversation = Conversation::create();
            $conversation->participants()->attach([$userA, $userB]);
            $conversation->messages()->create(['sender_id' => $userA, 'body' => $firstMessage]);
            $conversation->messages()->create(['sender_id' => $userB, 'body' => 'Sure, let me check and get back to you shortly.', 'read_at' => now()]);
        }
    }

    private function seedAuditLogs(array $pmIds): void
    {
        $audit = new AuditLogger;
        $admin = User::where('email', env('SEED_ADMIN_EMAIL', 'admin@flatxhub.test'))->first();
        $listing = Listing::first();

        if ($admin && $listing) {
            $audit->log('listing.approved', $admin, $listing);
            $audit->log('pm_application.approved', $admin, null, ['pm_id' => $pmIds[0]]);
            $audit->log('user.roles_changed', $admin, User::find($pmIds[0]), ['roles' => ['user', 'property_manager']]);
        }
    }

    private function seedEngagementExtras(array $pmIds, array $tenantIds, array $technicianIds, array $listingIds): void
    {
        foreach (array_slice($listingIds, 0, 12) as $listingId) {
            Lead::create([
                'listing_id' => $listingId,
                'name' => 'Prospective Tenant',
                'phone' => '+91 '.rand(9000000000, 9999999999),
                'message' => 'Interested in this property, please share more details.',
                'source' => rand(0, 1) ? 'interest' : 'inquiry',
                'status' => 'new',
            ]);
        }

        // Listing reviews — site-wide plus a few per-listing.
        foreach (array_slice($listingIds, 0, 6) as $listingId) {
            Review::create([
                'review_type' => Review::TYPE_LISTING,
                'listing_id' => $listingId,
                'author_id' => $tenantIds[array_rand($tenantIds)],
                'overall_rating' => rand(3, 5),
                'dimensions' => ['cleanliness' => rand(3, 5), 'amenities' => rand(3, 5), 'location' => rand(3, 5)],
                'body' => 'Good experience overall, would recommend.',
                'status' => 'approved',
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            Review::create([
                'review_type' => Review::TYPE_LISTING,
                'listing_id' => null,
                'author_id' => $tenantIds[array_rand($tenantIds)],
                'overall_rating' => rand(4, 5),
                'body' => 'Zero brokerage, real listings — exactly what it promised.',
                'status' => 'approved',
            ]);
        }

        // PM reviews.
        foreach (array_slice($pmIds, 0, 4) as $pmId) {
            Review::create([
                'review_type' => Review::TYPE_PROPERTY_MANAGER,
                'reviewee_user_id' => $pmId,
                'author_id' => $tenantIds[array_rand($tenantIds)],
                'overall_rating' => rand(3, 5),
                'dimensions' => ['responsiveness' => rand(3, 5), 'support' => rand(3, 5)],
                'body' => 'Quick to respond and sorted out our concerns.',
                'status' => 'approved',
            ]);
        }

        // Technician reviews.
        foreach (array_slice($technicianIds, 0, 4) as $techId) {
            Review::create([
                'review_type' => Review::TYPE_TECHNICIAN,
                'reviewee_user_id' => $techId,
                'author_id' => $tenantIds[array_rand($tenantIds)],
                'overall_rating' => rand(3, 5),
                'dimensions' => ['work_quality' => rand(3, 5), 'resolution_speed' => rand(3, 5)],
                'body' => 'Fixed the issue quickly and cleanly.',
                'status' => 'approved',
            ]);
        }

        Notification::create(['user_id' => null, 'title' => 'Welcome to FlatXHub', 'message' => 'Browse verified listings with zero brokerage.', 'type' => 'system']);

        Coupon::create(['code' => 'FLATX50', 'type' => 'percentage', 'value' => 50, 'expires_at' => now()->addMonths(6), 'status' => 'active']);
        Coupon::create(['code' => 'PROFREE', 'type' => 'percentage', 'value' => 100, 'expires_at' => now()->addMonths(6), 'status' => 'active']);
    }
}
