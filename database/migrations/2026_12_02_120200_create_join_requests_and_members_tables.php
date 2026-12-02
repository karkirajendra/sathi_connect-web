<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1C — join requests and group membership.
 *
 * - One request row per (activity, requester); resubmission resets that row.
 * - UNIQUE(id, requester_user_id) is the target of the ride_reservations
 *   composite FK that forces passenger == requester.
 * - `host_activity_id` (stored generated) + UNIQUE guarantees exactly one
 *   host membership per activity at the database level. Generated columns
 *   cannot sit on a CASCADE FK in MySQL, so `activity_id` is RESTRICT here
 *   (published activities are never hard-deleted anyway).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('join_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->foreignId('requester_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('message', 300)->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'requester_user_id']);
            $table->unique(['id', 'requester_user_id']);
            $table->index(['activity_id', 'status']);
            $table->index(['requester_user_id', 'status']);
        });

        SchemaConstraints::check('join_requests', 'join_requests_status_chk', SchemaConstraints::in('status', ['pending', 'accepted', 'rejected', 'cancelled']));

        Schema::create('activity_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 16);
            $table->string('status', 16)->default('active');
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->unsignedBigInteger('host_activity_id')->nullable()
                ->storedAs("IF(`role` = 'host', `activity_id`, NULL)");
            $table->timestamps();

            $table->unique(['activity_id', 'user_id']);
            $table->unique('host_activity_id');
            $table->index(['activity_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        SchemaConstraints::check('activity_members', 'activity_members_role_chk', SchemaConstraints::in('role', ['host', 'participant']));
        SchemaConstraints::check('activity_members', 'activity_members_status_chk', SchemaConstraints::in('status', ['active', 'left', 'removed']));
        SchemaConstraints::check('activity_members', 'activity_members_host_active_chk', "`role` <> 'host' OR `status` = 'active'");
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_members');
        Schema::dropIfExists('join_requests');
    }
};
