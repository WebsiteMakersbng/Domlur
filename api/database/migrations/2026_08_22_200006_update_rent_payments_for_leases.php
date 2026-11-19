<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A payment belongs to a specific lease now, not directly to a tenant profile. */
    public function up(): void
    {
        // MySQL/InnoDB won't drop a unique index while a FK constraint still
        // relies on it (the composite index's leading column backs the FK) —
        // the constraint has to go first, in its own schema call.
        Schema::table('rent_payments', function (Blueprint $table) {
            $table->dropForeign(['tenant_profile_id']);
        });

        Schema::table('rent_payments', function (Blueprint $table) {
            $table->dropUnique(['tenant_profile_id', 'period_month']);
            $table->dropColumn('tenant_profile_id');
        });

        Schema::table('rent_payments', function (Blueprint $table) {
            $table->foreignId('lease_id')->after('id')->constrained()->cascadeOnDelete();
            $table->unique(['lease_id', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::table('rent_payments', function (Blueprint $table) {
            $table->dropForeign(['lease_id']);
        });

        Schema::table('rent_payments', function (Blueprint $table) {
            $table->dropUnique(['lease_id', 'period_month']);
            $table->dropColumn('lease_id');
        });

        Schema::table('rent_payments', function (Blueprint $table) {
            $table->foreignId('tenant_profile_id')->after('id')->constrained()->cascadeOnDelete();
            $table->unique(['tenant_profile_id', 'period_month']);
        });
    }
};
