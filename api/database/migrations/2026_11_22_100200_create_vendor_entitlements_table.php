<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dated vendor access windows with a snapshot of the limits that applied.
 * Slice 2 fills this by audited manual grants (and test data); slice 3 adds paid
 * checkout that writes the same rows (source = payment). Content visibility and
 * quotas read ONLY from here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active'); // active | revoked
            $table->string('source', 20)->default('manual'); // manual | test | payment (slice 3)
            $table->unsignedInteger('listing_limit');
            $table->unsignedInteger('banner_limit');
            $table->text('reason')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vendor_id', 'status', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_entitlements');
    }
};
