<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * STAGING DEMO DATA ONLY. Loads the fictional demo catalogue, staff and vendors, then replaces the well-known demo
 * passwords with STAGING_DEMO_PASSWORD so a public staging host never has guessable logins. Also creates two demo
 * customers (one with no pass) for the checkout journey.
 *
 * Refuses to run in production, and refuses to run without a strong STAGING_DEMO_PASSWORD (16+ characters).
 * Idempotent. Run: STAGING_DEMO_PASSWORD=... php artisan db:seed --class=MarketplaceStagingSeeder
 */
class MarketplaceStagingSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('MarketplaceStagingSeeder must not run in production.');

            return;
        }
        $password = (string) env('STAGING_DEMO_PASSWORD', '');
        if (strlen($password) < 16) {
            $this->command?->error('Set STAGING_DEMO_PASSWORD (16+ characters) before seeding staging.');

            return;
        }

        $this->call(MarketplaceDemoSeeder::class);

        $hash = Hash::make($password);
        User::where('email', 'like', '%.demo@domlur.test')->orWhere('email', 'like', '%.vendor@domlur.test')->update(['password' => $hash]);

        foreach (['customer.nopass@domlur.test' => 'Demo Customer (no pass)', 'customer.shopper@domlur.test' => 'Demo Customer (shopper)'] as $email => $name) {
            $u = User::firstOrNew(['email' => $email]);
            $u->forceFill(['name' => $name, 'password' => $hash])->save();
            if (method_exists($u, 'assignRole') && ! $u->roles()->where('slug', 'tenant')->exists()) {
                $u->assignRole('tenant');
            }
        }
        $this->command?->info('Staging demo data ready. Logins: *.demo@domlur.test, *.vendor@domlur.test, customer.*@domlur.test (password from STAGING_DEMO_PASSWORD).');
    }
}
