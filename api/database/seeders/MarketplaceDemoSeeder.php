<?php

namespace Database\Seeders;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\CatalogListingRevision;
use App\Models\City;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * LOCAL / TEST DEMO DATA ONLY — fictional businesses in a single pilot locality
 * (Domlur, Bengaluru). Refuses to run in production. Idempotent (matched by slug).
 * Includes a few NON-eligible rows (draft, pending, expired) so counts visibly
 * exclude them.
 *
 * Also seeds (slice 2) demo STAFF accounts and VENDORS in every plan state so the portal,
 * review queues and permissions can be tried locally. Logins (local demo only, from the
 * constants below):
 *   staff    mod.demo@domlur.test / support.demo@domlur.test / billing.demo@domlur.test  -> STAFF_PASSWORD
 *   vendors  <state>.vendor@domlur.test (unpaid, active, expired, renewed, suspended, submitted) -> VENDOR_PASSWORD
 *
 * Run: php artisan db:seed --class=MarketplaceDemoSeeder
 */
class MarketplaceDemoSeeder extends Seeder
{
    // LOCAL DEMO ONLY. This seeder refuses to run in production.
    public const STAFF_PASSWORD = 'Staff@12345';

    public const VENDOR_PASSWORD = 'Vendor@12345';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('MarketplaceDemoSeeder must not run in production.');

            return;
        }

        $this->call(MarketplaceCategorySeeder::class);

        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $indiranagar = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'indiranagar'], ['name' => 'Indiranagar']);

        $now = now();
        $rows = [
            // [category, locality, slug, title, summary, attrs, status, published, expires]
            ['pg-rentals', $domlur, 'demo-domlur-green-stay-pg', 'Demo: Green Stay PG for Men', 'Fictional demo PG, 5 minutes from the Domlur flyover.', ['sharing' => '2-sharing', 'gender' => 'Men', 'monthly_rent' => 8500, 'meals_included' => true], 'published', $now->copy()->subDays(5), null],
            ['pg-rentals', $domlur, 'demo-domlur-lotus-ladies-pg', 'Demo: Lotus Ladies PG', 'Fictional demo PG with single rooms.', ['sharing' => 'Single', 'gender' => 'Women', 'monthly_rent' => 14000, 'meals_included' => true], 'published', $now->copy()->subDays(2), null],
            ['pg-rentals', $domlur, 'demo-domlur-budget-pg', 'Demo: Budget Triple-Sharing PG', 'Fictional demo budget PG.', ['sharing' => '3-sharing', 'gender' => 'Any', 'monthly_rent' => 6000, 'meals_included' => false], 'published', $now->copy()->subDays(9), null],
            ['pg-rentals', $domlur, 'demo-domlur-draft-pg', 'Demo: Draft PG (not live)', 'Draft — must never appear publicly.', ['sharing' => 'Single', 'gender' => 'Men', 'monthly_rent' => 9000], 'draft', null, null],
            ['pg-rentals', $domlur, 'demo-domlur-expired-pg', 'Demo: Expired PG', 'Expired — must never appear publicly.', ['sharing' => '2-sharing', 'gender' => 'Men', 'monthly_rent' => 7000], 'published', $now->copy()->subDays(40), $now->copy()->subDays(10)],

            ['home-services', $domlur, 'demo-domlur-quickfix-plumbing', 'Demo: QuickFix Plumbing', 'Fictional demo plumber serving Domlur.', ['service' => 'Plumbing', 'emergency' => true, 'starting_price' => 300], 'published', $now->copy()->subDays(3), null],
            ['home-services', $domlur, 'demo-domlur-sparkle-cleaning', 'Demo: Sparkle Home Cleaning', 'Fictional demo cleaning service.', ['service' => 'Cleaning', 'emergency' => false, 'starting_price' => 899], 'published', $now->copy()->subDays(1), null],
            ['home-services', $indiranagar, 'demo-indiranagar-ac-care', 'Demo: AC Care Indiranagar', 'Fictional demo AC repair.', ['service' => 'AC repair', 'emergency' => true, 'starting_price' => 499], 'published', $now->copy()->subDays(6), null],
            ['home-services', $domlur, 'demo-domlur-pending-electrician', 'Demo: Electrician (awaiting review)', 'Pending — must never appear publicly.', ['service' => 'Electrical', 'emergency' => false], 'pending', null, null],

            ['restaurants', $domlur, 'demo-domlur-filter-coffee-house', 'Demo: Filter Coffee House', 'Fictional demo South Indian cafe.', ['cuisine' => ['South Indian', 'Bakery & cafe'], 'price_for_two' => 300, 'veg_only' => true, 'delivery' => false], 'published', $now->copy()->subDays(4), null],
            ['gyms-fitness', $domlur, 'demo-domlur-iron-works-gym', 'Demo: Iron Works Gym', 'Fictional demo gym.', ['facility_type' => 'Gym', 'monthly_fee' => 1800, 'trial_available' => true], 'published', $now->copy()->subDays(7), null],
        ];

        foreach ($rows as [$cat, $locality, $slug, $title, $summary, $attrs, $status, $published, $expires]) {
            $category = CatalogCategory::where('slug', $cat)->firstOrFail();
            CatalogListing::updateOrCreate(['slug' => $slug], [
                'category_id' => $category->id,
                'city_id' => $city->id,
                'locality_id' => $locality->id,
                'title' => $title,
                'summary' => $summary,
                'description' => $summary.' This is fictional demo data for local development.',
                'attributes' => AttributeValidator::clean($category, $attrs),
                'status' => $status,
                'published_at' => $published,
                'expires_at' => $expires,
                'refreshed_at' => $published,
            ]);
        }

        $this->seedStaffAndVendors($city, $domlur, $indiranagar);
    }

    private function user(string $email, string $name, string $phone, string $password, string $role): User
    {
        $u = User::firstOrCreate(['email' => $email], ['name' => $name, 'phone' => $phone, 'password' => $password, 'status' => 'active']);
        $roleId = Role::where('slug', $role)->value('id');
        if ($roleId && ! $u->roles()->where('roles.id', $roleId)->exists()) {
            $u->roles()->attach($roleId);
        }

        return $u;
    }

    private function seedStaffAndVendors(City $city, Locality $domlur, Locality $indiranagar): void
    {
        $this->user('mod.demo@domlur.test', 'Demo Moderator', '9770000001', self::STAFF_PASSWORD, 'moderator');
        $this->user('support.demo@domlur.test', 'Demo Support', '9770000002', self::STAFF_PASSWORD, 'support');
        $this->user('billing.demo@domlur.test', 'Demo Billing', '9770000003', self::STAFF_PASSWORD, 'billing');

        $pg = CatalogCategory::where('slug', 'pg-rentals')->firstOrFail();
        $svc = CatalogCategory::where('slug', 'home-services')->firstOrFail();
        $now = now();

        // [state, name, category, status, locality, entitlements[[startDays, endDays]...], listings[[title, status, attrs]], extra]
        $defs = [
            'unpaid' => ['Demo Unpaid Stays', $pg, 'verified', $domlur, [], [['Unpaid vendor draft PG', 'draft', ['sharing' => 'Single', 'monthly_rent' => 9000]]]],
            'active' => ['Demo Active Homes', $pg, 'verified', $domlur, [[-1, 29]], [
                ['Active vendor PG one', 'published', ['sharing' => '2-sharing', 'gender' => 'Men', 'monthly_rent' => 8000]],
                ['Active vendor PG two', 'published', ['sharing' => 'Single', 'gender' => 'Women', 'monthly_rent' => 13000]],
                ['Active vendor PG three (needs review)', 'pending', ['sharing' => '3-sharing', 'monthly_rent' => 6500], 'Call us on 98111 22233 for a discount'],
            ]],
            'expired' => ['Demo Expired Services', $svc, 'verified', $domlur, [[-40, -10]], [
                ['Expired vendor plumbing', 'published', ['service' => 'Plumbing', 'starting_price' => 350]],
                ['Expired vendor cleaning', 'published', ['service' => 'Cleaning', 'starting_price' => 800]],
            ]],
            'renewed' => ['Demo Renewed Repairs', $svc, 'verified', $indiranagar, [[-20, 10], [10, 40]], [
                ['Renewed vendor AC repair', 'published', ['service' => 'AC repair', 'starting_price' => 499]],
                ['Renewed vendor electrician', 'published', ['service' => 'Electrical', 'starting_price' => 299]],
            ]],
            'suspended' => ['Demo Suspended Gym', CatalogCategory::where('slug', 'gyms-fitness')->firstOrFail(), 'suspended', $domlur, [[-5, 25]], [
                ['Suspended vendor gym', 'published', ['facility_type' => 'Gym', 'monthly_fee' => 1500]],
            ]],
            'submitted' => ['Demo New Cafe', CatalogCategory::where('slug', 'restaurants')->firstOrFail(), 'submitted', $domlur, [], []],
        ];

        $vendors = [];
        foreach ($defs as $key => [$name, $category, $status, $locality, $windows, $listings]) {
            $owner = $this->user("$key.vendor@domlur.test", 'Demo '.ucfirst($key).' Owner', '97800000'.sprintf('%02d', array_search($key, array_keys($defs)) + 10), self::VENDOR_PASSWORD, 'user');
            $vendor = Vendor::firstOrCreate(['slug' => 'demo-'.$key.'-vendor'], [
                'name' => $name, 'category_id' => $category->id, 'city_id' => $city->id, 'locality_id' => $locality->id,
                'description' => "Fictional demo business in the '$key' plan state.", 'status' => $status,
                'submitted_at' => $status === 'draft' ? null : $now->copy()->subHours($key === 'submitted' ? 26 : 200),
                'reviewed_at' => in_array($status, ['verified', 'suspended'], true) ? $now->copy()->subDays(30) : null,
                'status_reason' => $status === 'suspended' ? 'Demo suspension for testing the suspended state.' : null,
                'suspended_at' => $status === 'suspended' ? $now->copy()->subDays(2) : null,
            ]);
            if (! $vendor->members()->where('users.id', $owner->id)->exists()) {
                $vendor->members()->attach($owner->id, ['role' => 'owner']);
            }
            $vendor->contact()->firstOrCreate(['vendor_id' => $vendor->id], ['phone' => '97000'.random_int(10000, 99999), 'email' => "contact-$key@demo-vendor.example", 'consent_at' => $now]);

            if ($vendor->entitlements()->doesntExist()) {
                foreach ($windows as [$startDays, $endDays]) {
                    VendorEntitlement::create([
                        'vendor_id' => $vendor->id, 'starts_at' => $now->copy()->addDays($startDays), 'ends_at' => $now->copy()->addDays($endDays),
                        'status' => 'active', 'source' => 'test', 'listing_limit' => 5, 'banner_limit' => 1, 'reason' => 'Demo plan state',
                    ]);
                }
            }

            foreach ($listings as $i => $row) {
                [$title, $lstatus, $attrs] = $row;
                $slug = 'demo-vendor-'.$key.'-'.($i + 1);
                CatalogListing::updateOrCreate(['slug' => $slug], [
                    'vendor_id' => $vendor->id, 'category_id' => $category->id, 'city_id' => $city->id, 'locality_id' => $locality->id,
                    'title' => $title, 'summary' => $row[3] ?? 'Fictional demo listing.', 'description' => 'Fictional demo data for local development.',
                    'attributes' => AttributeValidator::clean($category, $attrs), 'status' => $lstatus,
                    'submitted_at' => in_array($lstatus, ['pending', 'published'], true) ? $now->copy()->subHours(30 - $i) : null,
                    'published_at' => $lstatus === 'published' ? $now->copy()->subDays(3) : null, 'refreshed_at' => $lstatus === 'published' ? $now->copy()->subDays(1) : null,
                ]);
            }
            $vendors[$key] = $vendor;
        }

        // A pending content revision on a LIVE listing of the active vendor (review queue: "revision").
        $live = CatalogListing::where('slug', 'demo-vendor-active-1')->first();
        if ($live && $live->revisions()->doesntExist()) {
            CatalogListingRevision::create([
                'listing_id' => $live->id, 'status' => 'pending', 'submitted_at' => $now->copy()->subHours(6),
                'data' => ['title' => 'Active vendor PG one (now with meals)', 'summary' => 'Fictional demo listing, updated.', 'description' => $live->description, 'locality_id' => $live->locality_id, 'attributes' => $live->attributes],
            ]);
        }

        // Banners: one APPROVED and live (shows on the homepage), one PENDING for the review queue.
        $this->banner($vendors['active'], 'Demo Active Homes — move in this month', 'approved', $now->copy()->subDay(), $now->copy()->addDays(20), [24, 78, 140]);
        $this->banner($vendors['renewed'], 'Demo Renewed Repairs — AC service offer', 'pending', $now->copy()->addDays(21), $now->copy()->addDays(40), [120, 60, 20]);
        // One live sponsor for the property results page, so /browse has a real ad row and not an empty slot.
        $this->banner($vendors['renewed'], 'Demo Renewed Repairs — book a service today', 'approved', $now->copy()->subDay(), $now->copy()->addDays(20), [17, 88, 110], CatalogBanner::PLACEMENT_BROWSE_TOP);
    }

    /** Draws a simple 950x190 (5:1, the banner frame's shape) card with GD so the demo needs no binary asset in the repo. */
    private function banner(Vendor $vendor, string $title, string $status, $starts, $ends, array $rgb, string $placement = CatalogBanner::PLACEMENT_HOME_TOP): void
    {
        // Title is unique per placement, otherwise the browse row would be skipped once the home row exists.
        if (CatalogBanner::where('vendor_id', $vendor->id)->where('title', $title)->exists() || ! function_exists('imagecreatetruecolor')) {
            return;
        }
        $img = imagecreatetruecolor(950, 190);
        imagefill($img, 0, 0, imagecolorallocate($img, ...$rgb));
        // GD's built-in font draws bytes, not UTF-8, so a dash would come out as "â€”". Draw plain ASCII.
        $ascii = preg_replace('/[^\x20-\x7E]/', '', strtr($title, ['—' => '-', '–' => '-', '·' => '-']));
        imagestring($img, 5, 40, 87, $ascii.'  |  fictional demo banner', imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        $path = "banners/{$vendor->id}/demo-".substr(md5($title), 0, 8).'.png';
        Storage::disk('local')->put($path, $png);

        CatalogBanner::create([
            'vendor_id' => $vendor->id, 'title' => $title, 'alt_text' => $title, 'image_path' => $path, 'image_mime' => 'image/png',
            'target_url' => 'https://example.com/demo-offer', 'placement' => $placement, 'starts_at' => $starts, 'ends_at' => $ends,
            'status' => $status, 'submitted_at' => now()->subHours(4),
        ]);
    }
}
