<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deliberately NOT a true polymorphic table. The three reviewable
     * "types" only resolve to two actual models (Listing, and User
     * twice-over for property_manager and technician) — a plain
     * reviewable_type/reviewable_id morph can't tell "reviewed as PM"
     * apart from "reviewed as technician" when a user holds both roles,
     * so a discriminator column is required regardless. Given that, two
     * plain nullable FKs plus the enum is simpler than morphTo() for the
     * same "one table" result.
     */
    public function up(): void
    {
        Schema::dropIfExists('reviews');

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->enum('review_type', ['listing', 'property_manager', 'technician']);
            $table->foreignId('listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('reviewee_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('overall_rating');
            // Per-type breakdown: property {cleanliness,amenities,location}, PM
            // {responsiveness,support}, technician {work_quality,resolution_speed}.
            $table->json('dimensions')->nullable();
            $table->text('body')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();

            $table->index(['review_type', 'listing_id']);
            $table->index(['review_type', 'reviewee_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });
    }
};
