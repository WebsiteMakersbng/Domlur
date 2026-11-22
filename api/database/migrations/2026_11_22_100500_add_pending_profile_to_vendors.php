<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A verified business that edits its public name or description does not change what the public
 * sees: the edit waits here until staff with vendors.review approve it. Additive and reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->json('pending_profile')->nullable()->after('status_reason');
            $table->timestamp('pending_profile_at')->nullable()->after('pending_profile');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['pending_profile', 'pending_profile_at']);
        });
    }
};
