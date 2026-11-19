<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Replaces rentx's single `last_payment_status` field with a real ledger. */
    public function up(): void
    {
        Schema::create('rent_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->date('period_month');
            $table->enum('status', ['due', 'paid', 'overdue'])->default('due');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_profile_id', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_payments');
    }
};
