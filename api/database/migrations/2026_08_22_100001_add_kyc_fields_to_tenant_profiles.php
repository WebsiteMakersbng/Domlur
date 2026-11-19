<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The legacy app had a one-way "Approve KYC" alert-button and nothing
     * else — no reject reason, no self-service profile fields. Adding what
     * a real KYC review flow needs.
     */
    public function up(): void
    {
        Schema::table('tenant_profiles', function (Blueprint $table) {
            $table->string('occupation', 120)->nullable()->after('user_id');
            $table->string('budget_locality', 120)->nullable()->after('occupation');
            $table->text('kyc_rejection_reason')->nullable()->after('kyc_document_path');
            $table->timestamp('kyc_reviewed_at')->nullable()->after('kyc_rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_profiles', function (Blueprint $table) {
            $table->dropColumn(['occupation', 'budget_locality', 'kyc_rejection_reason', 'kyc_reviewed_at']);
        });
    }
};
