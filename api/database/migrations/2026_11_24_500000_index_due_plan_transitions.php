<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Public reads ask "is any started window not applied yet?" on every request; keep that one query cheap. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_entitlements', function (Blueprint $table) {
            $table->index(['transition_applied_at', 'status', 'starts_at'], 'vendor_entitlements_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_entitlements', fn (Blueprint $t) => $t->dropIndex('vendor_entitlements_due_idx'));
    }
};
