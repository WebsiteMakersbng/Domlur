<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PG (paying guest) is a distinct, common Indian rental category — a room in a
 * shared house with services (food, wifi, laundry) included, aimed at single
 * occupants. It's different from `flatmate` (finding a roommate for an
 * existing flat) and `room` (a bare room with no services). Enum change is
 * drop-and-re-add, matching every other enum migration in this codebase
 * (no doctrine/dbal; app runs MySQL locally, sqlite in tests).
 *
 * `type` is part of the composite index from the listings table's own
 * migration — MySQL silently drops a column's index membership, but sqlite
 * refuses to drop a column still referenced by an index, so the index has to
 * be dropped and recreated explicitly for the migration to run on both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('type_tmp')->nullable()->after('type');
        });
        DB::table('listings')->update(['type_tmp' => DB::raw('type')]);

        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['status', 'city_id', 'type', 'rent']);
            $table->dropColumn('type');
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->enum('type', ['flat', 'room', 'flatmate', 'pg'])->after('owner_id');
        });
        DB::table('listings')->update(['type' => DB::raw('type_tmp')]);

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn('type_tmp');
            $table->index(['status', 'city_id', 'type', 'rent']);
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('type_tmp')->nullable()->after('type');
        });
        DB::table('listings')->update(['type_tmp' => DB::raw("if(type = 'pg', 'room', type)")]);

        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['status', 'city_id', 'type', 'rent']);
            $table->dropColumn('type');
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->enum('type', ['flat', 'room', 'flatmate'])->after('owner_id');
        });
        DB::table('listings')->update(['type' => DB::raw('type_tmp')]);

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn('type_tmp');
            $table->index(['status', 'city_id', 'type', 'rent']);
        });
    }
};
