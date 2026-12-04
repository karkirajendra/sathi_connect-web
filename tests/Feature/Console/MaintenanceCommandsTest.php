<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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

    public function test_plans_are_auto_completed_24_hours_after_they_end_and_only_then(): void
    {
        Notification::fake();
        $old = Activity::factory()->published()->create(['starts_at' => now()->subHours(30), 'ends_at' => now()->subHours(25)]);
        $recent = Activity::factory()->published()->create(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHours(2)]);
        $cancelled = Activity::factory()->cancelled()->create(['starts_at' => now()->subHours(30), 'ends_at' => now()->subHours(25)]);
        $pending = JoinRequest::factory()->create(['activity_id' => $old->id]);

        $this->artisan('sathi:activities:auto-complete')->expectsOutputToContain('Auto-completed 1')->assertSuccessful();

        $old->refresh();
        $this->assertSame('completed', $old->status->value);
        $this->assertNotNull($old->completed_at);
        $this->assertSame('published', $recent->fresh()->status->value, 'not yet 24 hours after the end');
        $this->assertSame('cancelled', $cancelled->fresh()->status->value);
        $this->assertSame('cancelled', $pending->fresh()->status->value, 'leftover requests are closed');
        $this->assertDatabaseHas('audit_logs', ['action' => 'activity.auto_completed', 'subject_id' => $old->id]);
        Notification::assertSentTo(User::query()->findOrFail($old->host_user_id), fn (ActivityNotification $n) => $n->event === 'auto_completed');

        // Running again changes nothing.
        $this->artisan('sathi:activities:auto-complete')->expectsOutputToContain('Auto-completed 0')->assertSuccessful();
    }

    public function test_maintenance_schedule_is_registered(): void
    {
        $commands = collect(app(Schedule::class)->events())->map->command->implode(' | ');

        foreach (['auth:clear-resets users', 'auth:clear-resets admins', 'sathi:requests:expire-stale', 'sathi:activities:auto-complete', 'queue:prune-failed'] as $expected) {
            $this->assertStringContainsString($expected, $commands);
        }
    }
}
