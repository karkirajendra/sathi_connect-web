<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - ride_series: a repeating ride (e.g. weekdays at 08:30). Dated rides are
 *   generated a fortnight ahead through the normal create + publish path.
 * - ride_status_updates: one-tap trip updates ("leaving now", "running late",
 *   "at stop", "I'm here"). No location is stored — only the chosen status.
 * - notification_preferences: per-category channel (off / in-app / push) and
 *   quiet hours for phone notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('host_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('activity_category_id')->nullable()->constrained('activity_categories')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->string('vehicle_type', 20);
            $table->unsignedTinyInteger('passenger_seats');
            $table->string('notes', 300)->nullable();
            $table->json('options');
            $table->json('stops'); // [{location_id, offset_min}]
            $table->time('depart_time'); // local time of the first stop
            $table->string('timezone', 64);
            $table->unsignedTinyInteger('weekdays'); // bit (n-1) = ISO weekday n
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('generated_until')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->index(['status', 'generated_until']);
            $table->index('host_user_id');
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->foreignId('ride_series_id')->nullable()->after('host_user_id')->constrained('ride_series')->nullOnDelete();
        });

        Schema::create('ride_status_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedSmallInteger('delay_minutes')->nullable();
            $table->foreignId('ride_stop_id')->nullable()->constrained('ride_stops')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ride_id', 'id']);
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->json('channels');
            $table->time('quiet_start')->nullable();
            $table->time('quiet_end')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('ride_status_updates');
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ride_series_id');
        });
        Schema::dropIfExists('ride_series');
    }
};
