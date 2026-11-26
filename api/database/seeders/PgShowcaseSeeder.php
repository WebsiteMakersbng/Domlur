<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Database\Seeder;

/**
 * LOCAL DEMO DATA ONLY — 24 fictional PGs and hostels for the PGs & Hostels results page, so a demo looks like the
 * real product (named properties, two localities, a spread of sharing types and rents). Refuses to run in production.
 * Idempotent (matched by slug). Slugs start with "showcase-"; the webapp shows an illustrative room photo only for
 * these fictional rows, never for a real listing.
 *
 * Run: php artisan db:seed --class=PgShowcaseSeeder
 */
class PgShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('PgShowcaseSeeder must not run in production.');

            return;
        }

        $this->call(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $areas = [
            'domlur' => Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']),
            'indiranagar' => Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'indiranagar'], ['name' => 'Indiranagar']),
        ];
        $category = CatalogCategory::where('slug', 'pg-rentals')->firstOrFail();

        // [title, locality, sharing, suitable for, rent, meals]. Listed newest first.
        $rows = [
            ['The Courtyard Co-living', 'domlur', '2-sharing', 'Any', 12500, true],
            ['Cedar House PG', 'domlur', '2-sharing', 'Men', 10800, true],
            ['Sunlit Stays', 'domlur', '2-sharing', 'Women', 14200, true],
            ['Maple Residency', 'domlur', '2-sharing', 'Men', 11000, true],
            ['Urban Nest PG', 'domlur', '2-sharing', 'Any', 13500, true],
            ['Pine Grove Co-living', 'domlur', '2-sharing', 'Any', 12000, true],
            ['Lakeview Ladies Hostel', 'indiranagar', 'Single', 'Women', 18500, true],
            ['Banyan Tree PG', 'domlur', '3-sharing', 'Men', 8500, true],
            ['Hearth & Home Residency', 'indiranagar', '2-sharing', 'Women', 13800, true],
            ['Metro Edge Stays', 'indiranagar', 'Single', 'Men', 19500, false],
            ['Willow Lane PG', 'domlur', 'Single', 'Women', 16000, true],
            ['Orchid Co-living', 'indiranagar', '2-sharing', 'Any', 15200, true],
            ['Greenleaf Hostel', 'domlur', '3-sharing', 'Men', 7800, true],
            ['Skyline Residency', 'indiranagar', 'Single', 'Any', 22000, false],
            ['Amber Nest Ladies PG', 'domlur', '2-sharing', 'Women', 11800, true],
            ['Brookside Stays', 'indiranagar', '3-sharing', 'Men', 9200, true],
            ['Saffron House PG', 'domlur', 'Single', 'Men', 15500, true],
            ['Teak Wood Co-living', 'indiranagar', '2-sharing', 'Any', 14600, false],
            ['Lotus Bloom Hostel', 'domlur', '4+ sharing', 'Women', 6800, true],
            ['Harbor Point PG', 'indiranagar', '2-sharing', 'Men', 12800, true],
            ['Coral Stays', 'domlur', 'Single', 'Women', 17200, true],
            ['Northwind Residency', 'indiranagar', '3-sharing', 'Any', 9800, false],
            ['Palm Court PG', 'domlur', '2-sharing', 'Men', 10500, true],
            ['Riverstone Co-living', 'indiranagar', 'Single', 'Any', 20500, true],
        ];

        foreach ($rows as $i => [$title, $area, $sharing, $gender, $rent, $meals]) {
            $published = now()->subHours($i + 1);
            CatalogListing::updateOrCreate(['slug' => 'showcase-'.str($title)->slug()], [
                'category_id' => $category->id,
                'city_id' => $city->id,
                'locality_id' => $areas[$area]->id,
                'title' => $title,
                'summary' => 'Fictional demo PG in '.$areas[$area]->name.'.',
                'description' => 'This is fictional demo data for local development.',
                'attributes' => AttributeValidator::clean($category, [
                    'sharing' => $sharing, 'gender' => $gender, 'monthly_rent' => $rent, 'meals_included' => $meals,
                ]),
                'status' => 'published',
                'published_at' => $published,
                'refreshed_at' => $published,
                'expires_at' => null,
            ]);
        }
    }
}
