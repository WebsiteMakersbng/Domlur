<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Distinct from gender_preference — present in the legacy schema, missing from ours. */
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('preferred_tenant', 60)->nullable()->after('gender_preference');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn('preferred_tenant');
        });
    }
};
