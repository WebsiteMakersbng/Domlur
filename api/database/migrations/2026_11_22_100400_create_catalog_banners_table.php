<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled sponsored banners. The image is stored on the PRIVATE disk and only
 * streamed by an endpoint that re-checks eligibility, so an unapproved or
 * expired creative is never reachable by guessing a URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('alt_text', 200);
            $table->string('image_path');
            $table->string('image_mime', 30);
            $table->string('target_url', 500);
            $table->string('placement', 30)->default('home_top');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            // draft | pending | approved | rejected | stopped
            $table->string('status', 20)->default('draft');
            $table->text('review_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['placement', 'status', 'starts_at', 'ends_at']);
            $table->index(['vendor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_banners');
    }
};
