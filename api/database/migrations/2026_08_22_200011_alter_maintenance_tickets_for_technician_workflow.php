<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Richer job lifecycle for a technician working a ticket, matching the
     * product plan's own wording. No doctrine/dbal is installed, so this is
     * a drop-and-re-add rather than ->change() on the enum — safe here
     * since there's no data to lose.
     */
    public function up(): void
    {
        Schema::table('maintenance_tickets', function (Blueprint $table) {
            $table->dropColumn('status');
        });

        Schema::table('maintenance_tickets', function (Blueprint $table) {
            $table->enum('status', [
                'open', 'assigned', 'accepted', 'in_progress', 'waiting_parts', 'completed', 'closed',
            ])->default('open')->after('urgency');
            $table->timestamp('accepted_at')->nullable()->after('assigned_to');
            $table->text('technician_notes')->nullable()->after('accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_tickets', function (Blueprint $table) {
            $table->dropColumn(['status', 'accepted_at', 'technician_notes']);
        });

        Schema::table('maintenance_tickets', function (Blueprint $table) {
            $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])->default('open');
        });
    }
};
