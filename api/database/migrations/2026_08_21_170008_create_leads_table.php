<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Merges rentx's two near-identical tables (`interests` and the
     * `inquiry.php` endpoint) into one, with a real FK instead of a
     * loosely-typed `propId` varchar.
     */
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('name', 150);
            $table->string('phone', 50);
            $table->text('message')->nullable();
            $table->date('preferred_move_date')->nullable();
            $table->string('occupancy', 50)->nullable();

            $table->enum('source', ['interest', 'inquiry'])->default('interest');
            $table->enum('status', ['new', 'contacted', 'closed'])->default('new');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
