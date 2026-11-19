<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A logged-in lead submitter no longer needs a phone on file — the PM follows up by
 * messaging them in-app instead of calling. Only a guest submission (no account to
 * message) still requires one, enforced in LeadController::store(), not the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('phone', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('phone', 50)->nullable(false)->change();
        });
    }
};
