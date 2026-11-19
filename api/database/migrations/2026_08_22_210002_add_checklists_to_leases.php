<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->json('move_in_checklist')->nullable()->after('status');
            $table->json('move_out_checklist')->nullable()->after('move_in_checklist');
        });
    }

    public function down(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->dropColumn(['move_in_checklist', 'move_out_checklist']);
        });
    }
};
