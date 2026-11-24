<?php

namespace Database\Seeders;

use App\Models\{User, Role, City, Locality, Listing};
use Illuminate\Database\Seeder;

/** Fictional fixtures for the isolated functional browser suite only. */
class FunctionalBrowserSeeder extends Seeder
{
    public const PASSWORD = 'Functional@Demo123';

    /** Roles that get a browser fixture login, plus the accounts that already exist in the demo seed. */
    private const STAFF = ['super_admin', 'moderator', 'support', 'billing', 'property_manager', 'tenant'];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Functional fixtures require a local or testing environment.');
        }
        $this->call(MarketplaceDemoSeeder::class);
        foreach (self::STAFF as $role) {
            $user = User::firstOrCreate(['email' => "$role@functional.test"], [
                'name' => "Fictional $role", 'password' => self::PASSWORD, 'status' => 'active',
            ]);
            $user->roles()->syncWithoutDetaching(Role::where('slug', $role)->pluck('id'));
        }
        $city = City::where('slug', 'bengaluru')->firstOrFail();
        $locality = Locality::where('city_id', $city->id)->firstOrFail();
        Listing::firstOrCreate(['slug' => 'functional-property'], [
            'owner_id' => User::where('email', 'property_manager@functional.test')->value('id'),
            'type' => 'flat', 'city_id' => $city->id, 'locality_id' => $locality->id,
            'title' => 'Fictional Functional Test Flat', 'rent' => 20000, 'deposit' => 40000, 'status' => 'approved',
        ]);

        // /auth/login allows 10 attempts per minute per IP — a real security control the browser suite must not dilute.
        // Hand the suite ready-made tokens instead, the same way E2eMarketplaceSeeder does, so browser journeys never
        // spend the login budget and the limit keeps its production value.
        if ($file = env('E2E_TOKENS_FILE')) {
            $existing = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
            $emails = [
                ...array_map(fn (string $role) => "$role@functional.test", self::STAFF),
                'active.vendor@domlur.test',
            ];
            foreach ($emails as $email) {
                $existing[$email] = User::where('email', $email)->firstOrFail()->createToken('functional-browser')->plainTextToken;
            }
            file_put_contents($file, json_encode($existing));
        }
    }
}
