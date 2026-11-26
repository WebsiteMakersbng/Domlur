<?php

namespace Database\Seeders;

use App\Models\CatalogListing;
use App\Models\Locality;
use Illuminate\Database\Seeder;

/**
 * DEMO DATA ONLY. Gives the demo areas their public centre points and every demo listing a fictional exact pin a few
 * hundred metres from its area's centre, so the locked and unlocked location maps have something to show. Only fills
 * values that are still empty; never runs in production.
 *
 * Run with: php artisan db:seed --class=DemoListingPinSeeder
 */
class DemoListingPinSeeder extends Seeder
{
    /** Approximate public centres of the areas the demo uses. */
    private const CENTRES = [
        'domlur' => [12.9610, 77.6387],
        'indiranagar' => [12.9719, 77.6412],
        'koramangala' => [12.9352, 77.6245],
        'hal-2nd-stage' => [12.9640, 77.6470],
        'murugeshpalya' => [12.9563, 77.6560],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoListingPinSeeder must not run in production.');

            return;
        }

        foreach (self::CENTRES as $slug => [$lat, $lng]) {
            Locality::where('slug', $slug)->whereNull('lat')->update(['lat' => $lat, 'lng' => $lng]);
        }

        $centres = Locality::whereNotNull('lat')->get()->keyBy('id');
        CatalogListing::whereNull('lat')->whereNotNull('locality_id')->each(function (CatalogListing $l) use ($centres) {
            $c = $centres->get($l->locality_id);
            if (! $c) {
                return;
            }
            // A fixed, made-up point 150 to 700 m from the centre, different for each listing.
            $seed = crc32('demo-pin-'.$l->id);
            $angle = ($seed % 360) * M_PI / 180;
            $metres = 150 + ($seed >> 9) % 550;
            $l->forceFill([
                'lat' => round((float) $c->lat + ($metres * cos($angle)) / 111_320, 7),
                'lng' => round((float) $c->lng + ($metres * sin($angle)) / (111_320 * cos(deg2rad((float) $c->lat))), 7),
            ])->saveQuietly();
        });
    }
}
