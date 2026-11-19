<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Drop-and-re-add, matching every other enum change in this codebase — no doctrine/dbal installed. */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('type');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->enum('type', ['notice', 'water_shutdown', 'maintenance', 'community', 'emergency'])->default('notice')->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('type');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->enum('type', ['notice', 'water_shutdown', 'maintenance', 'community'])->default('notice')->after('body');
        });
    }
};
