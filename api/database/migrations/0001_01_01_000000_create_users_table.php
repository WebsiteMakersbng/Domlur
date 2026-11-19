<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('phone')->nullable()->unique();

            // Primary identity provider is Firebase (Google + phone/SMS OTP) — verified
            // server-side via the Firebase Admin SDK before a Sanctum token is issued.
            // See App\Services\Auth\FirebaseTokenVerifier.
            $table->string('firebase_uid')->nullable()->unique();

            // Only staff (admin/moderator) accounts set a password; everyone else
            // authenticates purely through Firebase.
            $table->string('password')->nullable();

            $table->enum('role', ['super_admin', 'moderator', 'owner', 'tenant'])->default('tenant');
            $table->enum('status', ['active', 'suspended'])->default('active');

            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();

            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index('role');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('sessions');
    }
};
