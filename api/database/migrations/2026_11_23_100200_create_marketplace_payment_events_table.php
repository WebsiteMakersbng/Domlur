<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every signature-verified provider event, stored once. (provider, event_id) is unique: repeats are detected here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id', 120);
            $table->string('type', 60);
            $table->string('provider_order_id')->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained('marketplace_orders')->nullOnDelete();
            $table->json('payload');
            $table->string('status', 20)->default('received');  // received | processed | ignored | rejected | unmatched
            $table->string('outcome', 120)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_payment_events');
    }
};
