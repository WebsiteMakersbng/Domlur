<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer reports about a marketplace listing (slice 6). Additive: one new table, nothing existing is altered. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('catalog_listings')->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason_code', 30);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open'); // open | resolved | dismissed
            // "listing:reporter" while open, NULL once handled: a unique index on it makes "one open report per person
            // per listing" race-safe, while a handled report never blocks a fresh one.
            $table->string('open_key', 60)->nullable()->unique();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('listing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_reports');
    }
};
