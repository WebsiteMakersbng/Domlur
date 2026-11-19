<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Traces an approved application to the real Lease it produced — previously approval was a dead
 * end, disconnected entirely from actual onboarding. nullOnDelete(): leases are never hard-deleted
 * anywhere in this codebase (only status-changed), so this is a safe default that won't matter in
 * practice, but keeps the application record intact if that ever changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_applications', function (Blueprint $table) {
            $table->foreignId('lease_id')->nullable()->after('status')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('property_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lease_id');
        });
    }
};
