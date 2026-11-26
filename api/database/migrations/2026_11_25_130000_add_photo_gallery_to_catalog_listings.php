<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A service can show several photos. photo_paths holds them in order (the first is the cover); photo_path stays as
// the cover so every existing reader keeps working. Rows with only photo_path read as a one-photo gallery.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->json('photo_paths')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->dropColumn('photo_paths');
        });
    }
};
