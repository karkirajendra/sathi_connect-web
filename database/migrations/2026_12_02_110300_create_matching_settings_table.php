<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1B — versioned, immutable matching configurations.
 *
 * `active_mode` is a stored generated column equal to `mode` only while the
 * row is active; its UNIQUE index lets MySQL itself guarantee at most one
 * active configuration per mode (NULLs do not collide). The activation
 * service still performs the swap inside a locked transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matching_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version');
            $table->string('mode', 20);
            $table->json('weights');
            $table->json('thresholds');
            $table->boolean('is_active')->default(false);
            $table->string('active_mode', 20)->nullable()->storedAs('IF(`is_active`, `mode`, NULL)');
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mode', 'version']);
            $table->unique('active_mode');
        });

        SchemaConstraints::check('matching_settings', 'matching_settings_mode_chk', SchemaConstraints::in('mode', ['friend', 'local', 'trip', 'ride']));
        SchemaConstraints::check('matching_settings', 'matching_settings_version_chk', '`version` >= 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('matching_settings');
    }
};
