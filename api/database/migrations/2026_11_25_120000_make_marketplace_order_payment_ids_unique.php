<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One gateway payment can settle only one order. The payment processor already checks this under a row lock;
// the unique index makes the database refuse a double settlement too. Null (not yet paid) is allowed many times.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->dropIndex(['provider_payment_id']);
            $table->unique('provider_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->dropUnique(['provider_payment_id']);
            $table->index('provider_payment_id');
        });
    }
};
