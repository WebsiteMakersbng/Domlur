<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketplace plan catalogue (slice 3). Separate from rent payments. A plan row is immutable in practice:
 * a price or allowance change is a NEW row, because every purchase snapshots its limits into the
 * entitlement it creates. The two rows below are SANDBOX/DEMO values (allowances agreed for the demo;
 * prices are placeholders awaiting the client's decision).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('audience', 20);               // customer | vendor
            $table->string('name');
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->unsignedInteger('price_paise');        // integer paise, never floats
            $table->string('currency', 3)->default('INR');
            $table->unsignedInteger('reveal_limit')->nullable();   // customer plans
            $table->unsignedInteger('listing_limit')->nullable();  // vendor plans
            $table->unsignedInteger('banner_limit')->nullable();   // vendor plans
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('marketplace_plans')->insert([
            ['code' => 'customer_30d', 'audience' => 'customer', 'name' => 'Customer plan (30 days, sandbox)', 'duration_days' => 30,
                'price_paise' => 9900, 'currency' => 'INR', 'reveal_limit' => 10, 'listing_limit' => null, 'banner_limit' => null,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'vendor_30d', 'audience' => 'vendor', 'name' => 'Vendor plan (30 days, sandbox)', 'duration_days' => 30,
                'price_paise' => 99900, 'currency' => 'INR', 'reveal_limit' => null, 'listing_limit' => 5, 'banner_limit' => 1,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_plans');
    }
};
