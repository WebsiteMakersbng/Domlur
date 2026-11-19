<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PG listings in India offer rooms at different sharing tiers (1-sharing =
 * private room, 2-sharing = two occupants share a room, up to 6-sharing).
 * Each tier has its own rent and deposit. This table stores those per-tier
 * prices alongside the parent listing.
 *
 * The parent listing's own `rent` / `deposit` columns continue to hold the
 * minimum (cheapest) sharing tier's values so that browse cards, search
 * filters, and any non-PG code paths remain unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pg_sharing_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')
                ->constrained('listings')
                ->cascadeOnDelete();

            // 1 = private / single occupant, 6 = six occupants sharing one room.
            $table->unsignedTinyInteger('sharing');

            // Rent and deposit for this sharing tier in Indian rupees (paise
            // are never used in Indian rental pricing).
            $table->unsignedBigInteger('rent');
            $table->unsignedBigInteger('deposit')->nullable();

            $table->timestamps();

            // Each listing can have at most one row per sharing level.
            $table->unique(['listing_id', 'sharing']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pg_sharing_options');
    }
};
