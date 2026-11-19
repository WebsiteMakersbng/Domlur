<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * First-class entity replacing the bolted-on listing_id/lease_start/
     * lease_expiry columns on tenant_profiles. A tenant can have sequential
     * leases over time, which those columns couldn't represent.
     */
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_profile_id')->constrained()->cascadeOnDelete();
            // Denormalized alongside tenant_profile_id (same pattern maintenance_tickets already
            // uses) since tenant_profiles is about to lose its own listing_id column.
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedInteger('rent_amount');
            $table->unsignedInteger('deposit_amount')->nullable();
            $table->enum('status', ['active', 'expired', 'terminated'])->default('active');
            $table->timestamp('renewal_requested_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leases');
    }
};
