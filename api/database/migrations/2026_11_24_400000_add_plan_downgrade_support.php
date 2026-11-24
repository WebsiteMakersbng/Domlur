<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 9 — plan downgrades. Additive only.
 *  - listings/banners get a "paused" bookkeeping trio (status itself stays a string: `paused` is a new value).
 *  - banners get approved_at (first approval; revisions do not touch it) so "oldest approved" is well defined.
 *  - vendor_entitlements.transition_applied_at makes applying a new window's limits idempotent.
 *  - vendor_entitlement_keeps stores what the vendor chose to keep for an upcoming, lower-limit window.
 *  - a second SANDBOX vendor plan (smaller) so a downgrade can actually be bought in the sandbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_listings', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable();
            $table->string('pause_reason', 40)->nullable();
            $table->boolean('edited_while_paused')->default(false);
        });
        Schema::table('catalog_banners', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable();
            $table->string('pause_reason', 40)->nullable();
            $table->boolean('edited_while_paused')->default(false);
            $table->timestamp('approved_at')->nullable();
        });
        DB::table('catalog_banners')->where('status', 'approved')->update(['approved_at' => DB::raw('COALESCE(reviewed_at, submitted_at, created_at)')]);

        Schema::table('vendor_entitlements', function (Blueprint $table) {
            $table->timestamp('transition_applied_at')->nullable();
        });
        // Windows that already started were never subject to a transition: do not retroactively pause anything on deploy.
        DB::table('vendor_entitlements')->where('starts_at', '<=', now())->update(['transition_applied_at' => now()]);

        Schema::create('vendor_entitlement_keeps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entitlement_id')->constrained('vendor_entitlements')->cascadeOnDelete();
            $table->string('item_type', 10); // listing | banner
            $table->unsignedBigInteger('item_id');
            $table->timestamps();
            $table->unique(['entitlement_id', 'item_type', 'item_id']);
        });

        $now = now();
        DB::table('marketplace_plans')->insert([
            'code' => 'vendor_lite_30d', 'audience' => 'vendor', 'name' => 'Vendor Lite plan (30 days, sandbox)', 'duration_days' => 30,
            'price_paise' => 49900, 'currency' => 'INR', 'reveal_limit' => null, 'listing_limit' => 2, 'banner_limit' => 0,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('marketplace_plans')->where('code', 'vendor_lite_30d')->delete();
        Schema::dropIfExists('vendor_entitlement_keeps');
        Schema::table('vendor_entitlements', fn (Blueprint $t) => $t->dropColumn('transition_applied_at'));
        Schema::table('catalog_banners', fn (Blueprint $t) => $t->dropColumn(['paused_at', 'pause_reason', 'edited_while_paused', 'approved_at']));
        Schema::table('catalog_listings', fn (Blueprint $t) => $t->dropColumn(['paused_at', 'pause_reason', 'edited_while_paused']));
    }
};
