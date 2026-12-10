<?php

namespace Database\Seeders;

use App\Models\CatalogListing;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * DEMO DATA ONLY. The showcase seeders create sample listings with no business behind them, so the owner card,
 * Call button and contact pass had nothing to unlock on the demo. This gives each such listing its own fictional,
 * verified business with a made-up phone (90000 range) and an example.com email, and an active plan so the listing
 * stays public. Re-running it changes nothing. Never runs in production.
 *
 * Run with: php artisan db:seed --class=DemoShowcaseOwnerSeeder
 */
class DemoShowcaseOwnerSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoShowcaseOwnerSeeder must not run in production.');

            return;
        }

        CatalogListing::whereNull('vendor_id')->where('slug', 'like', 'showcase-%')->with('category')->each(function (CatalogListing $l) {
            $slug = 'demo-owner-'.Str::after($l->slug, 'showcase-');
            $vendor = Vendor::firstOrCreate(['slug' => $slug], [
                'name' => ($l->attributes['company_name'] ?? null) ?: $l->title, 'category_id' => $l->category_id, 'city_id' => $l->city_id, 'locality_id' => $l->locality_id,
                'description' => 'Fictional demo business.', 'status' => 'verified',
                'submitted_at' => now()->subDays(30), 'reviewed_at' => now()->subDays(29),
            ]);
            $vendor->contact()->firstOrCreate(['vendor_id' => $vendor->id], [
                'phone' => '90000'.str_pad((string) (crc32($slug) % 100000), 5, '0', STR_PAD_LEFT),
                'email' => "hello@{$slug}.example",
                'consent_at' => now(),
            ]);
            if ($vendor->entitlements()->doesntExist()) {
                VendorEntitlement::create([
                    'vendor_id' => $vendor->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(365),
                    'listing_limit' => 5, 'banner_limit' => 0, 'reason' => 'Demo business for a showcase listing',
                ]);
            }
            $l->forceFill(['vendor_id' => $vendor->id])->saveQuietly();
        });
    }
}
