<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tenancy period/terms now live on `leases`; tenant_profiles keeps only identity/KYC fields. */
    public function up(): void
    {
        Schema::table('tenant_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('listing_id');
            $table->dropColumn(['lease_start', 'lease_expiry']);
        });
    }

    public function down(): void
    {
        Schema::table('tenant_profiles', function (Blueprint $table) {
            $table->foreignId('listing_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->date('lease_start')->nullable();
            $table->date('lease_expiry')->nullable();
        });
    }
};
