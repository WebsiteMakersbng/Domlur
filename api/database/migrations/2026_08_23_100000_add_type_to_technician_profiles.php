<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Freeform, not an enum — matches maintenance_tickets.category's own
     *  convention, so adding a new specialization later never needs a migration. */
    public function up(): void
    {
        Schema::table('technician_profiles', function (Blueprint $table) {
            $table->string('type', 60)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('technician_profiles', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
