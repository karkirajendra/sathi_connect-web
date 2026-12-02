<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1D — conversations, membership (the authorization record) and
 * messages.
 *
 *  - A conversation has exactly one parent matching its kind
 *    (direct -> connection, activity -> activity); each parent has at most one.
 *  - messages(conversation_id, sender_user_id) references
 *    conversation_members(conversation_id, user_id): only someone who holds
 *    (or held) membership of that conversation can be a sender. Current
 *    membership/blocks are still checked by ChatService at send time.
 *  - The read pointer FK is added in the next migration, after `messages`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->foreignId('connection_id')->nullable()->unique()->constrained('connections')->restrictOnDelete();
            $table->foreignId('activity_id')->nullable()->unique()->constrained('activities')->restrictOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'last_message_at']);
        });

        SchemaConstraints::check('conversations', 'conversations_kind_chk', SchemaConstraints::in('kind', ['direct', 'activity']));
        SchemaConstraints::check(
            'conversations',
            'conversations_single_parent_chk',
            "(`kind` = 'direct' AND `connection_id` IS NOT NULL AND `activity_id` IS NULL)"
            ." OR (`kind` = 'activity' AND `activity_id` IS NOT NULL AND `connection_id` IS NULL)",
        );

        Schema::create('conversation_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
            $table->index(['user_id', 'left_at']);
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->restrictOnDelete();
            $table->unsignedBigInteger('sender_user_id');
            $table->char('client_message_id', 36);
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['sender_user_id', 'client_message_id']);
            $table->unique(['conversation_id', 'id']);

            $table->foreign('sender_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['conversation_id', 'sender_user_id'], 'messages_sender_membership_fk')
                ->references(['conversation_id', 'user_id'])->on('conversation_members')->restrictOnDelete();
        });

        SchemaConstraints::check('messages', 'messages_body_length_chk', 'CHAR_LENGTH(`body`) BETWEEN 1 AND 2000');
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_members');
        Schema::dropIfExists('conversations');
    }
};
