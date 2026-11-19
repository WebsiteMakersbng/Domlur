<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant previously had no way to propose a time at all — only the PM's
 * later updateStatus() call ever set a date (scheduled_at). This captures
 * what the tenant actually asked for, so the PM has a real starting point
 * instead of guessing, and scheduled_at remains the PM's own confirmation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_requests', function (Blueprint $table) {
            $table->timestamp('preferred_at')->nullable()->after('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('visit_requests', function (Blueprint $table) {
            $table->dropColumn('preferred_at');
        });
    }
};
