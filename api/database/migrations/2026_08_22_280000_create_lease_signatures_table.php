<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom lightweight e-signature — typed name + consent checkbox + timestamp + IP,
 * not a certified third-party signature. Additive, not gating: a lease works exactly
 * as it does today whether or not it's been signed, so this can't break onboarding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lease_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('signed_name');
            $table->string('ip_address')->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();

            $table->unique(['lease_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lease_signatures');
    }
};
