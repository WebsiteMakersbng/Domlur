<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marketplace orders (slice 3). Not related to rent_payments; the two never share rows, routes or secrets. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('plan_id')->constrained('marketplace_plans');
            $table->string('audience', 20);                                  // customer | vendor
            $table->foreignId('user_id')->constrained('users');               // the payer
            $table->foreignId('vendor_id')->nullable()->constrained('vendors');
            $table->unsignedInteger('amount_paise');                           // snapshot of the plan price
            $table->string('currency', 3)->default('INR');
            $table->string('status', 20)->default('created');                 // created | pending | failed | paid
            $table->string('provider', 20)->default('sandbox');
            $table->string('provider_order_id')->nullable()->unique();
            $table->string('provider_payment_id')->nullable()->index();
            $table->string('failure_code', 60)->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['audience', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_orders');
    }
};
