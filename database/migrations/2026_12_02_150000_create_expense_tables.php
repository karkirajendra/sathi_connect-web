<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1F — OPTIONAL expense ledger (Phase 7B). Records and suggestions
 * only; no payment processing. Integer paisa, single currency. If Phase 7B is
 * cut from scope, delete this migration with its models/factories and update
 * docs (the A6 settlement algorithm then does not count as implemented).
 *
 * "Shares sum to the expense amount" spans rows; ExpenseService enforces it
 * transactionally.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->foreignId('paid_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('NPR');
            $table->timestamp('incurred_at');
            $table->string('status', 16)->default('active');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->index(['activity_id', 'status']);
        });

        SchemaConstraints::check('expenses', 'expenses_amount_chk', '`amount_minor` > 0');
        SchemaConstraints::check('expenses', 'expenses_status_chk', SchemaConstraints::in('status', ['active', 'voided']));

        Schema::create('expense_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained('expenses')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['expense_id', 'user_id']);
            $table->index(['user_id', 'expense_id']);
        });

        Schema::create('settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16)->default('proposed');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['activity_id', 'status']);
        });

        SchemaConstraints::check('settlements', 'settlements_not_self_chk', '`from_user_id` <> `to_user_id`');
        SchemaConstraints::check('settlements', 'settlements_amount_chk', '`amount_minor` > 0');
        SchemaConstraints::check('settlements', 'settlements_status_chk', SchemaConstraints::in('status', ['proposed', 'confirmed', 'cancelled']));
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('expense_shares');
        Schema::dropIfExists('expenses');
    }
};
