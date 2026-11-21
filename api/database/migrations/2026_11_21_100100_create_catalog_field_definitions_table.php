<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Typed attributes per category, configured by staff at runtime (no deploy).
 * `key` and `type` are immutable once created; only label/options/flags change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('catalog_categories')->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('label', 120);
            $table->string('type', 20); // text | number | select | multiselect | boolean
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_field_definitions');
    }
};
