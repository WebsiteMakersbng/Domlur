<?php

use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lets the step-by-step "Post your ad" page group a category's fields and show each one only when it applies:
//  step       type | intent | details | price (where the field is asked; null means details)
//  show_when  {"key": "property_type", "in": ["Flat", "Villa"]}: shown (and validated) only for those values
//  unit       a short unit shown next to number inputs, e.g. "sq ft"
// Existing categories also gain the richer field set, once, without removing anything staff configured.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_field_definitions', function (Blueprint $table) {
            $table->string('step', 16)->nullable();
            $table->json('show_when')->nullable();
            $table->string('unit', 16)->nullable();
        });

        if (DB::table('catalog_categories')->exists()) {
            (new MarketplaceCategorySeeder)->syncFields(appendOptions: true);
        }
    }

    public function down(): void
    {
        Schema::table('catalog_field_definitions', function (Blueprint $table) {
            $table->dropColumn(['step', 'show_when', 'unit']);
        });
    }
};
