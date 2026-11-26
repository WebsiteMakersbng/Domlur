<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Visitor reports about a property listing ("Report this ad"). Additive: one new table, nothing existing is altered. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason_code', 30);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open'); // open | resolved | dismissed
            // "listing:reporter" while open, NULL once handled: one open report per person per listing, race-safe.
            $table->string('open_key', 60)->nullable()->unique();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_reports');
    }
};
