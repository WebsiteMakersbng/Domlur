<?php

use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds structured job application fields (experience & joining availability) to marketplace_enquiries
 * and syncs the additional optional Jobs attributes (qualification, work_shift, skills) into existing databases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_enquiries', function (Blueprint $table) {
            $table->string('applicant_experience', 40)->nullable()->after('offer_amount');
            $table->string('applicant_availability', 40)->nullable()->after('applicant_experience');
        });

        if (DB::table('catalog_categories')->exists()) {
            (new MarketplaceCategorySeeder)->syncFields(appendOptions: true);
        }
    }

    public function down(): void
    {
        Schema::table('marketplace_enquiries', function (Blueprint $table) {
            $table->dropColumn(['applicant_experience', 'applicant_availability']);
        });
    }
};
