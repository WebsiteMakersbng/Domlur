<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor ownership + review trail on catalog listings, and pending content revisions.
 * Additive: new nullable columns only. vendor_id NULL = the slice 1 / demo listings, which stay as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('id')->constrained('vendors')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->index(['vendor_id', 'status']);
        });

        // An edit to LIVE content never changes what the public sees until staff approve it.
        Schema::create('catalog_listing_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('catalog_listings')->cascadeOnDelete();
            $table->json('data');
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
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
        Schema::dropIfExists('catalog_listing_revisions');
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->dropIndex(['vendor_id', 'status']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn(['submitted_at', 'reviewed_at', 'review_reason']);
        });
    }
};
