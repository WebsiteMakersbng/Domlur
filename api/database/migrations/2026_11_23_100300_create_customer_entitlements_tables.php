<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer plan windows (the customer-side twin of vendor_entitlements) and the per-window ledger of
 * distinct contact reveals. The reveal endpoint itself is slice 4; this slice owns the allowance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('marketplace_plans');
            $table->foreignId('order_id')->nullable()->unique()->constrained('marketplace_orders')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active');   // active | revoked
            $table->string('source', 20)->default('purchase');
            $table->unsignedInteger('reveal_limit');            // snapshot of the plan's allowance
            $table->timestamps();
            $table->index(['user_id', 'status', 'starts_at', 'ends_at']);
        });

        Schema::create('customer_contact_reveals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_entitlement_id')->constrained('customer_entitlements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('catalog_listing_id')->constrained('catalog_listings')->cascadeOnDelete();
            $table->timestamp('revealed_at');
            // "Distinct per period": revealing the same listing again inside one window never costs another reveal.
            $table->unique(['customer_entitlement_id', 'catalog_listing_id'], 'reveal_once_per_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contact_reveals');
        Schema::dropIfExists('customer_entitlements');
    }
};
