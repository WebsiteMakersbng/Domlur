<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public-safe site config ONLY (feature flags, display text). Real
     * secrets — the legacy site kept its Razorpay key and Google client ID
     * in this kind of table, readable via an unauthenticated GET — belong in
     * .env/config instead, never in something an API endpoint can expose.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
