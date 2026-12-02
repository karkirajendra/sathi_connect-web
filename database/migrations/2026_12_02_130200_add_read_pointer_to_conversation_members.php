<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1D — read pointer FK, added after `messages` exists. The composite
 * key forces the pointer to reference a message of the SAME conversation.
 * A NULL pointer (nothing read yet) is not checked (MATCH SIMPLE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_members', function (Blueprint $table): void {
            $table->foreign(['conversation_id', 'last_read_message_id'], 'conversation_members_last_read_fk')
                ->references(['conversation_id', 'id'])->on('messages')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_members', function (Blueprint $table): void {
            $table->dropForeign('conversation_members_last_read_fk');
        });
    }
};
