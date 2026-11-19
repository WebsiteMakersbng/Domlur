<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replaces rentx's `tenant_records` — a second identity table that
     * duplicated and drifted from `platform_users`. Here a tenant is a
     * `users` row with role=tenant; this table only holds the
     * tenant-specific extension data, linked by a real FK.
     */
    public function up(): void
    {
        Schema::create('tenant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();

            $table->enum('kyc_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->string('kyc_document_path')->nullable();

            $table->date('lease_start')->nullable();
            $table->date('lease_expiry')->nullable();
            $table->string('emergency_contact', 50)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_profiles');
    }
};
