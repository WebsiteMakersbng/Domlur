<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One optional video per service, kept on the private disk like its photos.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->string('video_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->dropColumn('video_path');
        });
    }
};
