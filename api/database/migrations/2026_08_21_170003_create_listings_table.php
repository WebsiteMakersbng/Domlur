<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The single source of truth for property data. The legacy rentx app
     * read listings from either this kind of table OR a static JSON file
     * depending on which code path ran — this table replaces both.
     */
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['flat', 'room', 'flatmate']);
            $table->foreignId('city_id')->constrained();
            $table->foreignId('locality_id')->constrained();

            $table->string('title', 200);
            $table->string('slug', 220);
            $table->text('description')->nullable();

            $table->unsignedInteger('rent');
            $table->unsignedInteger('deposit')->nullable();
            $table->unsignedInteger('maintenance')->default(0);

            $table->unsignedTinyInteger('bhk')->nullable();
            $table->enum('furnishing', ['unfurnished', 'semi_furnished', 'furnished'])->default('semi_furnished');
            $table->enum('gender_preference', ['male', 'female', 'any'])->default('any');
            $table->unsignedTinyInteger('spots')->default(1);
            $table->date('available_from')->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'expired'])->default('pending');

            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();

            // Proximity fields — a genuinely useful feature carried over from rentx.
            $table->string('metro_distance', 100)->nullable();
            $table->string('bus_distance', 100)->nullable();
            $table->string('grocery_distance', 100)->nullable();
            $table->string('hospital_distance', 100)->nullable();

            $table->unsignedInteger('views')->default(0);
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamp('bumped_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'city_id', 'type', 'rent']);
            $table->index('locality_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
