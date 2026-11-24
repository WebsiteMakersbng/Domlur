<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 8. An edit to a LIVE (approved) banner is staged as a revision for staff approval; the public keeps seeing the
 * approved banner untouched until then. Additive: one new table, catalog_banners is not altered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_banner_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('banner_id')->constrained('catalog_banners')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('alt_text', 200);
            $table->string('target_url', 500);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            // NULL = keep the live banner's artwork. Set only when the vendor uploaded a replacement (private disk).
            $table->string('image_path')->nullable();
            $table->string('image_mime', 30)->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | withdrawn
            // = banner_id while pending, NULL otherwise: the unique index allows at most ONE pending revision per banner, race-safe.
            $table->unsignedBigInteger('pending_for')->nullable()->unique();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_banner_revisions');
    }
};
