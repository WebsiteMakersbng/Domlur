<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marketplace staff roles. Additive and idempotent: only inserts rows that do not exist.
 * What each role may do lives in config/permissions.php, not here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach ([['support', 'Support'], ['billing', 'Billing']] as [$slug, $name]) {
            if (! DB::table('roles')->where('slug', $slug)->exists()) {
                DB::table('roles')->insert(['slug' => $slug, 'display_name' => $name, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('user_roles')->whereIn('role_id', DB::table('roles')->whereIn('slug', ['support', 'billing'])->pluck('id'))->delete();
        DB::table('roles')->whereIn('slug', ['support', 'billing'])->delete();
    }
};
