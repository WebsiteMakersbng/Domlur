<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site visit requests and price offers a signed-in customer sends to the business behind a marketplace listing.
 * Additive: one new table. Every foreign key restricts deletes, so a request is never silently lost.
 * No contact detail is stored or exchanged here: the business replies through its Enquiries inbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('catalog_listings')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 10); // visit | offer
            $table->date('preferred_date')->nullable();
            $table->string('time_slot', 12)->nullable(); // morning | afternoon | evening
            $table->unsignedInteger('offer_amount')->nullable(); // whole rupees
            $table->text('note')->nullable();
            $table->string('status', 12)->default('new'); // new | accepted | declined | closed
            $table->text('vendor_reply')->nullable();
            $table->timestamp('responded_at')->nullable();
            // "listing:user:kind" while the request is open (new or accepted), NULL once declined or closed: a unique index
            // makes "one open request of a kind per person per listing" race-safe, while a finished one never blocks a new one.
            $table->string('open_key', 80)->nullable()->unique();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_enquiries');
    }
};
