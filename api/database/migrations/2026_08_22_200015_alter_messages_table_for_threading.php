<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** recipient_id is dropped — the recipient set is now conversation_participants. */
    public function up(): void
    {
        // MySQL/InnoDB won't drop the composite index while the FK constraint
        // still relies on it — the constraint has to go first, in its own
        // schema call, same ordering fix as rent_payments' lease migration.
        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign(['recipient_id']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['recipient_id', 'read_at']);
            $table->dropColumn('recipient_id');
            $table->foreignId('conversation_id')->after('id')->constrained()->cascadeOnDelete();
            $table->string('attachment_path')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn('attachment_path');
            $table->foreignId('recipient_id')->after('sender_id')->constrained('users')->cascadeOnDelete();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['recipient_id', 'read_at']);
        });
    }
};
