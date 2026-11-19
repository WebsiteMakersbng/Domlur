<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * user_roles is now the single source of truth for role assignment.
     * No production data exists to preserve, so this is a plain drop —
     * not a backfill migration (confirmed with the project owner).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['super_admin', 'moderator', 'owner', 'tenant'])->default('tenant');
        });
    }
};
