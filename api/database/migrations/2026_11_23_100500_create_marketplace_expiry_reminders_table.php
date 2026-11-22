<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reminder ledger. The unique key is what makes a reminder go out once per window, threshold, recipient and channel. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_expiry_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                       // customer | vendor
            $table->unsignedBigInteger('entitlement_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('days_before');       // 7 | 3 | 1
            $table->timestamp('in_app_sent_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'entitlement_id', 'user_id', 'days_before'], 'reminder_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_expiry_reminders');
    }
};
