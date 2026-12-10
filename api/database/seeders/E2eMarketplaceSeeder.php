<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\CustomerContactReveal;
use App\Models\CustomerEntitlement;
use App\Models\Listing;
use App\Models\Locality;
use App\Models\MarketplacePlan;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Illuminate\Database\Seeder;

/**
 * BROWSER-TEST DATA ONLY. Seeds one business with 12 published listings (and a private contact), customers in every
 * pass state, and a verified-but-unpaid business, for the Playwright journey in webapp/e2e. Refuses to run in production.
 * Fictional data; the contact below is the marker the tests look for.
 *
 *   php artisan migrate:fresh && php artisan db:seed --class=E2eMarketplaceSeeder
 */
class E2eMarketplaceSeeder extends Seeder
{
    public const PASSWORD = 'E2e@Pass123';

    public const PHONE = '9000011111';

    public const EMAIL = 'e2e-stay@biz.example';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('E2eMarketplaceSeeder must not run in production.');

            return;
        }
        $this->call(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $category = CatalogCategory::where('slug', 'pg-rentals')->firstOrFail();

        $vendor = $this->vendor('E2E Stay Co', 'e2e-stay-co', 'stay.owner@e2e.test', $city, $domlur, $category, paid: true);
        $vendor->contact()->create(['phone' => self::PHONE, 'email' => self::EMAIL, 'consent_at' => now()]);

        $listings = collect(range(1, 12))->map(fn (int $i) => CatalogListing::create([
            'vendor_id' => $vendor->id, 'category_id' => $category->id, 'city_id' => $city->id, 'locality_id' => $domlur->id,
            'title' => sprintf('E2E Stay %02d', $i), 'slug' => sprintf('e2e-stay-%02d', $i), 'summary' => 'Fictional browser-test listing.',
            'attributes' => ['sharing' => 'Single', 'gender' => 'Any', 'monthly_rent' => 7000 + $i * 100, 'meals_included' => true],
            'status' => 'published', 'published_at' => now()->subDays(20 - $i),
        ]));

        // A hiring business and published job listing for the job-page browser suite.
        $jobs = CatalogCategory::where('slug', 'jobs')->firstOrFail();
        $employer = $this->vendor('E2E Hiring Co', 'e2e-hiring-co', 'hr.owner@e2e.test', $city, $domlur, $jobs, paid: true);
        $employer->contact()->create(['phone' => '9000022222', 'email' => 'hr@hiring.example', 'consent_at' => now()]);
        CatalogListing::create([
            'vendor_id' => $employer->id, 'category_id' => $jobs->id, 'city_id' => $city->id, 'locality_id' => $domlur->id,
            'title' => 'E2E Front Office Executive', 'slug' => 'e2e-job-01',
            'summary' => 'Clinic reception and appointment coordination in Domlur.',
            'description' => "Manage front-desk visitor check-in, phone reception, and daily appointment scheduling.\n\nFriendly communication and basic computer skills required.",
            'attributes' => [
                'job_type' => 'Full-time', 'role' => 'Office & admin', 'company_name' => 'E2E Care Clinic',
                'experience' => 'Fresher', 'openings' => 2, 'qualification' => 'Graduate', 'work_shift' => 'Day shift',
                'skills' => 'Front desk, scheduling, MS Office', 'work_from_home' => false, 'monthly_salary' => 18000,
            ],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);

        // A verified business with no plan yet, for the vendor checkout journey.
        $this->vendor('E2E Fresh Vendor', 'e2e-fresh-vendor', 'fresh.vendor@e2e.test', $city, $domlur, $category, paid: false);
        // A verified business that never gets a plan, for the "save a draft, cannot publish" posting check.
        $this->vendor('E2E Draft Vendor', 'e2e-draft-vendor', 'draft.vendor@e2e.test', $city, $domlur, $category, paid: false);
        $reviewer = $this->user('photo.moderator@e2e.test');
        $reviewer->roles()->attach(Role::where('slug', Role::MODERATOR)->value('id'));

        // Property listings for the public /browse screen. Deliberately spread across the price bands the filter rail
        // offers, so a test can prove a band actually narrows the result set instead of merely styling itself pressed.
        $browseOwner = User::where('email', 'stay.owner@e2e.test')->firstOrFail();
        foreach ([[4500, 'flat', 1], [6800, 'flatmate', 2], [9000, 'flat', 2], [12500, 'room', 1], [18000, 'flat', 3], [32000, 'flat', 4]] as $i => [$rent, $type, $bhk]) {
            Listing::create([
                'owner_id' => $browseOwner->id, 'type' => $type,
                'city_id' => $city->id, 'locality_id' => $domlur->id,
                'title' => 'E2E Property '.($i + 1), 'slug' => 'e2e-property-'.($i + 1),
                'description' => 'Fictional property listing for the browser suite.',
                'rent' => $rent, 'deposit' => $rent * 3, 'bhk' => $bhk,
                'furnishing' => 'semi_furnished', 'gender_preference' => 'any', 'spots' => 1,
                'status' => 'approved', 'posted_at' => now()->subDays($i),
            ]);
        }

        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $this->customer('journey@e2e.test');                       // never paid: the full browse -> checkout -> reveal journey
        $this->customer('unpaid@e2e.test');                        // never paid: stays unpaid
        $this->customer('expired@e2e.test', $plan, now()->subDays(40), $listings->take(2));   // pass ended 10 days ago
        $this->customer('repeat@e2e.test', $plan, now()->subDay());                           // active, nothing unlocked yet
        $this->customer('nine@e2e.test', $plan, now()->subDay(), $listings->take(9));         // active, 9 of 10 used
        $this->customer('race@e2e.test', $plan, now()->subDay(), $listings->take(9));         // active, 9 of 10 used (parallel-request test)
        $this->customer('expiring@e2e.test', $plan, now()->subDays(27));                      // pass ends in 3 days (reminder delivery drill)
        $this->customer('double@e2e.test');                                                    // never paid: duplicate-checkout test
        $this->customer('a11y@e2e.test', $plan, now()->subDay());                              // active: accessibility sweep of signed-in pages
        $this->customer('reporter@e2e.test');                                                  // property listing trust: report and offer
        $this->customer('caller@e2e.test', $plan, now()->subDay());                           // active pass: the Call button
        $this->customer('enquirer@e2e.test');                                                  // no pass: site visit and offer requests
        // Fictional exact pins near each area's centre, for the locked/unlocked location map.
        $this->call(DemoListingPinSeeder::class);

        // Tokens for the browser tests' API-level steps. /auth/login shares one per-IP throttle bucket with every other
        // throttled route, so a suite that logs in repeatedly would trip it; the journey's own UI login still uses the real form.
        if ($file = env('E2E_TOKENS_FILE')) {
            $emails = ['unpaid@e2e.test', 'expired@e2e.test', 'repeat@e2e.test', 'nine@e2e.test', 'race@e2e.test', 'fresh.vendor@e2e.test', 'expiring@e2e.test', 'double@e2e.test', 'a11y@e2e.test', 'stay.owner@e2e.test', 'hr.owner@e2e.test', 'reporter@e2e.test', 'caller@e2e.test', 'enquirer@e2e.test'];
            file_put_contents($file, json_encode(collect($emails)->mapWithKeys(fn ($e) => [$e => User::where('email', $e)->firstOrFail()->createToken('e2e')->plainTextToken])->all()));
        }
    }

    private function vendor(string $name, string $slug, string $ownerEmail, City $city, Locality $loc, CatalogCategory $cat, bool $paid): Vendor
    {
        $owner = $this->user($ownerEmail);
        $v = Vendor::create(['name' => $name, 'slug' => $slug, 'category_id' => $cat->id, 'city_id' => $city->id, 'locality_id' => $loc->id,
            'description' => 'Fictional business', 'status' => 'verified', 'submitted_at' => now()->subDays(25), 'reviewed_at' => now()->subDays(24)]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        if ($paid) {
            VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDays(2), 'ends_at' => now()->addDays(28), 'listing_limit' => 20, 'banner_limit' => 1]);
        }

        return $v;
    }

    private function user(string $email): User
    {
        $u = User::create(['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => self::PASSWORD, 'status' => 'active']);
        $u->roles()->attach(Role::where('slug', Role::USER)->value('id'));

        return $u;
    }

    private function customer(string $email, ?MarketplacePlan $plan = null, $start = null, $unlocked = null): User
    {
        $u = $this->user($email);
        if ($plan) {
            $w = CustomerEntitlement::create(['user_id' => $u->id, 'plan_id' => $plan->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addDays(30), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
            foreach ($unlocked ?? [] as $l) {
                CustomerContactReveal::create(['customer_entitlement_id' => $w->id, 'user_id' => $u->id, 'catalog_listing_id' => $l->id, 'revealed_at' => now()]);
            }
        }

        return $u;
    }
}
