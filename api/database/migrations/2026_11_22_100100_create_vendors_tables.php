<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Directory vendors (businesses) and who may act for them. Additive only.
 *
 * status: draft -> submitted -> verified | rejected ; verified <-> suspended.
 * Contact details live in their own table (vendor_contacts): private to the
 * owning vendor and staff with the review permission, never read by any public path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 190)->unique();
            $table->foreignId('category_id')->constrained('catalog_categories')->restrictOnDelete();
            $table->foreignId('city_id')->constrained('cities');
            $table->foreignId('locality_id')->nullable()->constrained('localities')->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->text('status_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        // Business membership: the ONLY thing that grants a user access to a vendor's records.
        Schema::create('vendor_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->default('owner'); // owner | staff
            $table->timestamps();

            $table->unique(['vendor_id', 'user_id']);
        });

        Schema::create('vendor_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->unique()->constrained('vendors')->cascadeOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            // The vendor's consent that these channels may be shown to paying customers (used by slice 4).
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_contacts');
        Schema::dropIfExists('vendor_members');
        Schema::dropIfExists('vendors');
    }
};
