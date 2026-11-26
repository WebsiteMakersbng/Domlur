<?php

namespace Database\Seeders;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\Locality;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * LOCAL DEMO DATA ONLY: three live sample ad banners for the property results page and for every category page, each
 * set belonging to its own fictional "Sample Sponsor" business, so the sponsored strips can be tried locally.
 * Refuses to run in production. Idempotent (a banner is matched by sponsor and title).
 *
 * The creatives are rendered by `node webapp/scripts/make-demo-banners.mjs` into database/seeders/data/demo-banners
 * (with manifest.json describing each file), so the repository needs no GD fonts and the seeder needs no network.
 *
 * Run: php artisan db:seed --class=BannerShowcaseSeeder
 */
class BannerShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('BannerShowcaseSeeder must not run in production.');

            return;
        }

        $dir = database_path('seeders/data/demo-banners');
        if (! is_file("$dir/manifest.json")) {
            $this->command?->error('No banner images found. Run: node webapp/scripts/make-demo-banners.mjs');

            return;
        }
        $manifest = json_decode(file_get_contents("$dir/manifest.json"), true, 512, JSON_THROW_ON_ERROR);

        $this->call(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);

        foreach (collect($manifest)->groupBy('key') as $key => $banners) {
            $placement = $banners->first()['placement'];
            $slug = str_starts_with($placement, 'cat:') ? substr($placement, 4) : 'pg-rentals';
            $category = CatalogCategory::where('slug', $slug)->first();
            if (! $category) {
                continue;
            }

            $vendor = Vendor::firstOrCreate(['slug' => "sample-sponsor-$key"], [
                'name' => $banners->first()['advertiser'], 'category_id' => $category->id, 'city_id' => $city->id, 'locality_id' => $domlur->id,
                'description' => 'Fictional sample sponsor for local demo ad banners.', 'status' => 'verified',
                'submitted_at' => now()->subDays(40), 'reviewed_at' => now()->subDays(30),
            ]);
            $vendor->contact()->firstOrCreate(['vendor_id' => $vendor->id], ['phone' => '9700'.str_pad((string) abs(crc32($key) % 1000000), 6, '0'), 'email' => "ads-$key@sample-sponsor.example", 'consent_at' => now()]);
            if ($vendor->entitlements()->doesntExist()) {
                VendorEntitlement::create([
                    'vendor_id' => $vendor->id, 'starts_at' => now()->subDays(2), 'ends_at' => now()->addDays(60), 'status' => 'active',
                    'source' => 'test', 'listing_limit' => 5, 'banner_limit' => 5, 'reason' => 'Sample sponsor for demo banners',
                ]);
            }

            foreach ($banners as $row) {
                if (CatalogBanner::where('vendor_id', $vendor->id)->where('title', $row['title'])->exists() || ! is_file("$dir/{$row['file']}")) {
                    continue;
                }
                $path = "banners/{$vendor->id}/demo-{$row['file']}";
                Storage::disk('local')->put($path, file_get_contents("$dir/{$row['file']}"));
                CatalogBanner::create([
                    'vendor_id' => $vendor->id, 'title' => $row['title'], 'alt_text' => $row['alt'], 'image_path' => $path, 'image_mime' => 'image/jpeg',
                    'target_url' => 'https://example.com/sample-offer', 'placement' => $row['placement'],
                    'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(60), 'status' => 'approved',
                    'submitted_at' => now()->subDays(3), 'approved_at' => now()->subDays(2),
                ]);
            }
        }
    }
}
