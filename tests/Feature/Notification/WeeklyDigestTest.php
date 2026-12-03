<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\Notification\NotificationPreference;
use App\Models\User\User;
use App\Notifications\Digest\WeeklyDigestNotification;
use App\Services\Notification\WeeklyDigest;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Opt-in weekly email: content, once a week, nothing when empty, signed opt-out. */
final class WeeklyDigestTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(CatalogSeeder::class);
    }

    private function hostPlan(User $host): int
    {
        $this->loginAs($host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), [
            'category_id' => ActivityCategory::query()->where('slug', 'hiking')->value('id'),
            'title' => 'Nagarkot [view] hike',
            'description' => 'Fictional test hike from the public bus park.',
            'meeting_location_id' => Location::query()->where('slug', 'budhanilkantha-temple')->value('id'),
            'starts_at' => $this->ktm(3, 6),
            'ends_at' => $this->ktm(3, 12),
            'capacity' => 4,
        ])->assertCreated()->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk();

        return $id;
    }

    public function test_digest_is_opt_in_sent_once_a_week_and_skipped_when_empty(): void
    {
        Notification::fake();
        $host = $this->member('host@example.test');
        $quiet = $this->member('quiet@example.test');
        $off = $this->member('off@example.test');
        $id = $this->hostPlan($host);

        // Someone asks to join → the host has a pending request.
        $this->loginAs($this->member('guest@example.test'));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertCreated();

        // Opt in through the settings API; default is off.
        $this->loginAs($host);
        $this->getJson($this->userUrl('api/v1/user/notification-preferences'))->assertOk()->assertJsonPath('data.weekly_digest', false);
        $channels = $this->getJson($this->userUrl('api/v1/user/notification-preferences'))->json('data.channels');
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => $channels, 'weekly_digest' => true])
            ->assertOk()->assertJsonPath('data.weekly_digest', true);
        NotificationPreference::query()->create(['user_id' => $quiet->id, 'channels' => [], 'weekly_digest' => true]);

        $this->artisan('sathi:digest:weekly')->assertSuccessful();

        Notification::assertSentTo($host, WeeklyDigestNotification::class, function (WeeklyDigestNotification $n) use ($host): bool {
            $mail = $n->toMail($host);
            $text = implode("\n", $mail->introLines).implode("\n", $mail->outroLines);

            return count($n->digest['upcoming']) === 1 && $n->digest['upcoming'][0]['hosting']
                && $n->digest['pending_requests'] === 1
                && str_contains($text, 'Nagarkot \[view\] hike')   // member-written title can't become a link
                && str_contains($n->unsubscribeUrl, '/digest/unsubscribe/'.$host->id);
        });
        Notification::assertNotSentTo($off, WeeklyDigestNotification::class);
        $this->assertSame(1, Notification::sent($host, WeeklyDigestNotification::class)->count());

        // A second run the same week sends nothing more.
        $this->artisan('sathi:digest:weekly')->assertSuccessful();
        $this->assertSame(1, Notification::sent($host, WeeklyDigestNotification::class)->count());

        // A week later it goes out again.
        $this->travel(7)->days();
        $this->artisan('sathi:digest:weekly')->assertSuccessful();
        $this->assertSame(2, Notification::sent($host, WeeklyDigestNotification::class)->count());
    }

    public function test_signed_link_turns_the_email_off_and_a_tampered_one_does_not(): void
    {
        $user = $this->member('reader@example.test');
        NotificationPreference::query()->create(['user_id' => $user->id, 'channels' => [], 'weekly_digest' => true]);
        $other = $this->member('other@example.test');
        NotificationPreference::query()->create(['user_id' => $other->id, 'channels' => [], 'weekly_digest' => true]);

        $url = WeeklyDigest::unsubscribeUrl($user);
        $tampered = str_replace('/unsubscribe/'.$user->id, '/unsubscribe/'.$other->id, $url);

        $this->get($tampered)->assertForbidden();
        $this->assertTrue((bool) NotificationPreference::query()->find($other->id)->weekly_digest);

        $this->get($url)->assertOk();
        $this->assertFalse((bool) NotificationPreference::query()->find($user->id)->weekly_digest);
    }
}
