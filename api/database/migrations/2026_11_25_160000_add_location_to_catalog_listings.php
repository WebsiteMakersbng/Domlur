<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The optional exact pin of a service. Public pages only ever see an approximate area unless the viewer holds an
// active customer pass (see CatalogPresenter::location).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->dropColumn(['lat', 'lng']);
        });
    }
};
