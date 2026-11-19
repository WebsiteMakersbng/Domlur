<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The formal apply-to-rent pipeline — distinct from the lightweight
     * `leads` table, which stays for casual "I'm interested" messages.
     * `kyc_pending` exists for forward-compatibility only; no real KYC
     * logic runs against it yet.
     */
    public function up(): void
    {
        Schema::create('property_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->enum('status', [
                'applied', 'under_review', 'shortlisted', 'kyc_pending', 'approved', 'rejected', 'withdrawn',
            ])->default('applied');
            $table->timestamps();

            $table->index(['listing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_applications');
    }
};
