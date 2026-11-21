<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared marketplace listing. Deliberately holds NO contact data: protected
 * business contacts live in their own table (slice 4) so no read path here can
 * ever return them. Vendor ownership is added additively in slice 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('catalog_categories')->restrictOnDelete();
            $table->foreignId('city_id')->constrained('cities');
            $table->foreignId('locality_id')->nullable()->constrained('localities')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 190)->unique();
            $table->string('summary', 280)->nullable();
            $table->text('description')->nullable();
            $table->json('attributes')->nullable();
            // draft | pending | published | rejected | archived
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'status']);
            $table->index(['locality_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_listings');
    }
};
