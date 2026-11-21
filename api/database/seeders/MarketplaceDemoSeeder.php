<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Database\Seeder;

/**
 * LOCAL / TEST DEMO DATA ONLY — fictional businesses in a single pilot locality
 * (Domlur, Bengaluru). Refuses to run in production. Idempotent (matched by slug).
 * Includes a few NON-eligible rows (draft, pending, expired) so counts visibly
 * exclude them.
 *
 * Run: php artisan db:seed --class=MarketplaceDemoSeeder
 */
class MarketplaceDemoSeeder extends Seeder
{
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
    }
}
