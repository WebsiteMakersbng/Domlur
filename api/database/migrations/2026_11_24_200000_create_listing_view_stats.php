<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 7. Listing views were never recorded before this migration, so they are stored as a per-listing DAILY COUNTER
 * (no visitor id, no IP, no user agent: aggregate only). marketplace_metric_starts remembers the day counting began so the
 * vendor Performance page can say "not recorded before <date>" instead of showing misleading zeros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_listing_daily_views', function (Blueprint $table) {
            $table->foreignId('listing_id')->constrained('catalog_listings')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->primary(['listing_id', 'day']);
            $table->index('day');
        });

        Schema::create('marketplace_metric_starts', function (Blueprint $table) {
            $table->string('metric', 40)->primary();
            $table->date('started_on');
        });
        DB::table('marketplace_metric_starts')->insert(['metric' => 'listing_views', 'started_on' => now()->utc()->toDateString()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_metric_starts');
        Schema::dropIfExists('catalog_listing_daily_views');
    }
};
