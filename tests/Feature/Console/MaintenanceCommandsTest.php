<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MaintenanceCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_pending_requests_are_cancelled_without_touching_live_ones_or_activity_status(): void
    {
        $started = JoinRequest::factory()->create();
        DB::table('activities')->where('id', $started->activity_id)->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
        $upcoming = JoinRequest::factory()->create();
        $accepted = JoinRequest::factory()->create(['activity_id' => $started->activity_id, 'status' => 'accepted']);

        $this->artisan('sathi:requests:expire-stale')->expectsOutputToContain('Cancelled 1')->assertSuccessful();

        $this->assertSame('cancelled', $started->fresh()->status->value);
        $this->assertSame('pending', $upcoming->fresh()->status->value);
        $this->assertSame('accepted', $accepted->fresh()->status->value);
        $this->assertSame('published', Activity::query()->findOrFail($started->activity_id)->status->value, 'no fabricated completion');
    }

    public function test_maintenance_schedule_is_registered(): void
    {
        $commands = collect(app(Schedule::class)->events())->map->command->implode(' | ');

        foreach (['auth:clear-resets users', 'auth:clear-resets admins', 'sathi:requests:expire-stale', 'queue:prune-failed'] as $expected) {
            $this->assertStringContainsString($expected, $commands);
        }
    }
}
