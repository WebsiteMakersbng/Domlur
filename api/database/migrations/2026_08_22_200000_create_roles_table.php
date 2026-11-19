<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The six roles are seeded here, inside the migration, not in
     * DatabaseSeeder — they're a fixed taxonomy replacing the old `role`
     * enum column, and every environment (including the sqlite test DB
     * under RefreshDatabase, which runs migrations but not seeders) needs
     * them to exist unconditionally.
     */
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('display_name', 80);
            $table->timestamps();
        });

        $now = now();
        DB::table('roles')->insert([
            ['slug' => 'super_admin', 'display_name' => 'Super Admin', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'moderator', 'display_name' => 'Moderator', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'property_manager', 'display_name' => 'Property Manager', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'tenant', 'display_name' => 'Tenant', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'technician', 'display_name' => 'Technician', 'created_at' => $now, 'updated_at' => $now],
            // Base role every signup gets — browse/favorite/apply only.
            ['slug' => 'user', 'display_name' => 'User', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
