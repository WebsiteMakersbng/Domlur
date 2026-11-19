<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->enum('deposit_status', ['held', 'partially_deducted', 'refunded'])->default('held')->after('deposit_amount');
            $table->json('deposit_deductions')->nullable()->after('deposit_status');
        });
    }

    public function down(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->dropColumn(['deposit_status', 'deposit_deductions']);
        });
    }
};
