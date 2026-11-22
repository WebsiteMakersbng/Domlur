<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Links a purchased vendor window to its order. Unique: one order can never grant two windows. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_entitlements', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->unique()->after('granted_by')->constrained('marketplace_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_entitlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
