<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1D — mutual connections stored as a canonical pair
 * (user_low_id < user_high_id) so (A,B) and (B,A) collide on one UNIQUE key,
 * and one-directional blocks (row deleted on unblock; the audit log keeps
 * the history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_low_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_high_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['user_low_id', 'user_high_id']);
            $table->index(['user_low_id', 'status']);
            $table->index(['user_high_id', 'status']);
        });

        SchemaConstraints::check('connections', 'connections_canonical_pair_chk', '`user_low_id` < `user_high_id`');
        SchemaConstraints::check('connections', 'connections_requester_endpoint_chk', '`requested_by_user_id` IN (`user_low_id`, `user_high_id`)');
        SchemaConstraints::check('connections', 'connections_status_chk', SchemaConstraints::in('status', ['pending', 'accepted', 'rejected', 'cancelled', 'disconnected']));

        Schema::create('blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blocker_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['blocker_user_id', 'blocked_user_id']);
            $table->index(['blocked_user_id', 'blocker_user_id']);
        });

        SchemaConstraints::check('blocks', 'blocks_no_self_chk', '`blocker_user_id` <> `blocked_user_id`');
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
        Schema::dropIfExists('connections');
    }
};
