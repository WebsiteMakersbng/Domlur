<?php
/**
 * One-off repair: import the real property catalogue into an existing demo DB.
 *
 * The demo database was seeded with the marketplace seeders only, so the property `listings` table was empty and
 * /browse legitimately reported "0 results". DatabaseSeeder itself cannot be re-run: it does City::create() and would
 * collide on the existing rows. This imports only the missing property data (amenities, localities, an owning PM and
 * the listings + photos) and is safe to re-run because every insert keys off a stable slug.
 *
 * Usage (from the api/ directory):
 *   DB_DATABASE=/path/to/local-demo.sqlite php database/scripts/import-property-listings.php
 */

use App\Models\Amenity;
use App\Models\City;
use App\Models\Listing;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';

$app = require_once __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$path = database_path('seeders/data/flatx_data_unique.json');
if (! file_exists($path)) {
    fwrite(STDERR, "Missing $path\n");
    exit(1);
}
$properties = json_decode(file_get_contents($path), true)['properties'] ?? [];
echo "Importing from ".count($properties)." scraped properties...\n";

$city = City::where('slug', 'bengaluru')->firstOrFail();

// Amenities: the seeder's own list, created only when absent.
foreach (['Wifi', 'Parking', 'AC', 'Lift', 'Power Backup', 'Gym', 'Swimming Pool', 'Security',
    'Water Purifier', 'Washing Machine', 'Fridge', 'Gated Community', 'Pets Allowed',
    'Modular Kitchen', 'Balcony', 'Play Area', 'Clubhouse', 'Intercom'] as $name) {
    Amenity::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
}
$amenityMap = Amenity::pluck('id', 'name')->all();
$amenityBySlug = Amenity::pluck('id', 'slug')->all();

// Owners: the buyer-facing site needs someone to attribute each listing to. Reuse a seeded admin, else make a
// PM account, so nothing is attributed to a real scraped identity.
$pmRole = Role::where('slug', 'property_manager')->value('id');
$owners = User::whereHas('roles', fn ($q) => $q->where('slug', 'property_manager'))->pluck('id')->all();
if ($owners === []) {
    $owner = User::firstOrCreate(
        ['email' => 'demo.owner@domlur.test'],
        ['name' => 'Demo Property Owner', 'phone' => '9790000001', 'password' => 'Demo@12345', 'status' => 'active'],
    );
    if ($pmRole && ! $owner->roles()->where('roles.id', $pmRole)->exists()) {
        $owner->roles()->attach($pmRole);
    }
    $owners = [$owner->id];
    echo "Created demo owner #{$owner->id}\n";
}

$localities = [];
$localityFor = function (string $name, $lat, $lng) use ($city, &$localities) {
    $key = strtolower(trim($name));
    if (isset($localities[$key])) {
        return $localities[$key];
    }

    return $localities[$key] = Locality::firstOrCreate(
        ['city_id' => $city->id, 'slug' => Str::slug($name)],
        ['name' => ucwords($name), 'lat' => $lat, 'lng' => $lng],
    );
};

$imported = 0;
$skipped = 0;
foreach ($properties as $p) {
    $rent = $p['rent_inr'] ?? null;
    $localityName = trim($p['location']['locality'] ?? '');
    if (! $rent || $rent <= 0 || $localityName === '') {
        $skipped++;
        continue;
    }

    $locality = $localityFor($localityName, $p['location']['latitude'] ?? null, $p['location']['longitude'] ?? null);

    $title = $p['listing_title'] ?? ('Listing in '.$localityName);
    $type = str_starts_with($title, 'Flatmate Wanted') ? 'flatmate'
        : (str_starts_with($title, 'Room Available') ? 'room' : 'flat');

    $furnishingRaw = strtolower(($p['furnishing_status'] ?? '').' '.implode(' ', $p['amenities'] ?? []));
    $furnishing = str_contains($furnishingRaw, 'semi') ? 'semi_furnished'
        : (str_contains($furnishingRaw, 'furnished') ? 'furnished' : 'semi_furnished');

    $slug = Str::slug(mb_substr($title, 0, 150)).'-'.($p['listing_id'] ?? Str::random(6));
    if (Listing::withTrashed()->where('slug', $slug)->exists()) {
        $skipped++;
        continue;
    }

    $postedAt = $p['listing_metadata']['posted_date'] ?? null;

    $listing = Listing::create([
        'owner_id' => $owners[array_rand($owners)],
        'type' => $type,
        'city_id' => $city->id,
        'locality_id' => $locality->id,
        'title' => mb_substr($title, 0, 200),
        'slug' => $slug,
        'description' => $p['description'] ?? null,
        'rent' => (int) $rent,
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
        'posted_at' => $postedAt ? Carbon::parse($postedAt) : now()->subMinutes(rand(1, 60000)),
        'bumped_at' => rand(1, 100) <= 40 ? now()->subMinutes(rand(1, 5000)) : null,
    ]);

    $attach = [];
    foreach (($p['amenities'] ?? []) as $raw) {
        $id = $amenityMap[$raw] ?? $amenityBySlug[Str::slug($raw)] ?? null;
        if ($id) {
            $attach[$id] = true;
        }
    }
    if ($attach) {
        $listing->amenities()->syncWithoutDetaching(array_keys($attach));
    }

    foreach (array_slice($p['images']['image_urls'] ?? [], 0, 8) as $i => $url) {
        $listing->photos()->create(['path' => $url, 'sort_order' => $i]);
    }

    $imported++;
    if ($imported % 500 === 0) {
        echo "  $imported...\n";
    }
}

echo "Imported $imported listings ($skipped skipped).\n";
echo 'Totals now: '.Listing::count().' listings, '.Locality::count().' localities, '.Amenity::count()." amenities.\n";
