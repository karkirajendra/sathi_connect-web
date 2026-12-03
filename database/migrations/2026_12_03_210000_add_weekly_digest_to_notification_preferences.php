<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Weekly email digest: opt-in per member, plus when the last one went out (so a rerun never sends twice). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->boolean('weekly_digest')->default(false)->after('quiet_end');
            $table->timestamp('digest_sent_at')->nullable()->after('weekly_digest');
        });
    }

    public function down(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->dropColumn(['weekly_digest', 'digest_sent_at']);
        });
    }
};
