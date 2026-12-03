<?php

declare(strict_types=1);

namespace Tests\Feature\Push;

use App\Models\Push\PushSubscription;
use App\Models\User\User;
use App\Services\Notification\NotificationPreferences;
use App\Services\Push\PushNotificationService;
use App\Services\Push\PushSender;
use App\Services\Social\ConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Browser push: opt-in per browser, safe endpoints only, content-free payloads (owner request 2026-12-03). */
final class PushNotificationTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    /** @var object{enabled: bool, sent: list<array{ids: list<int>, payload: array<string, mixed>}>, gone: list<int>} */
    private object $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = new class implements PushSender
        {
            public bool $on = true;

            /** @var list<array{ids: list<int>, payload: array<string, mixed>}> */
            public array $sent = [];

            /** @var list<int> */
            public array $gone = [];

            public function enabled(): bool
            {
                return $this->on;
            }

            public function send(iterable $subscriptions, array $payload): array
            {
                $ids = [];
                foreach ($subscriptions as $s) {
                    $ids[] = (int) $s->id;
                }
                $this->sent[] = ['ids' => $ids, 'payload' => $payload];

                return array_values(array_intersect($this->gone, $ids));
            }
        };
        $this->app->instance(PushSender::class, $this->sender);
        config(['services.webpush.public_key' => 'BPublicKeyForTests', 'services.webpush.private_key' => 'private']);
    }

    /** @return array<string, mixed> */
    private function browser(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg']];
    }

    public function test_member_turns_push_on_and_off_and_secrets_are_never_returned(): void
    {
        $this->getJson($this->userUrl('api/v1/user/push'))->assertUnauthorized();
        $member = $this->member('a@example.test');
        $this->loginAs($member);

        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser(), ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile'])
            ->assertCreated()->assertJsonPath('data.label', 'Chrome on Android');
        // Same browser again: updated, not duplicated.
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser())->assertCreated();
        $this->assertSame(1, PushSubscription::query()->count());

        $show = $this->getJson($this->userUrl('api/v1/user/push'))->assertOk()
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.public_key', 'BPublicKeyForTests')->assertJsonCount(1, 'data.devices');
        $this->assertStringNotContainsString('fcm.googleapis.com', $show->getContent());
        $this->assertStringNotContainsString('tBHItJI5', $show->getContent());

        $this->postJson($this->userUrl('api/v1/user/push/subscriptions/remove'), ['endpoint' => $this->browser()['endpoint']])
            ->assertOk()->assertJsonPath('data.removed', true);
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_only_real_push_services_are_accepted_as_endpoints(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // many attempts on purpose
        $this->loginAs($this->member('a@example.test'));
        foreach ([
            'http://fcm.googleapis.com/fcm/send/x',          // not https
            'https://127.0.0.1/hook',                          // internal address
            'https://169.254.169.254/latest/meta-data',        // cloud metadata
            'https://evil.example/fcm.googleapis.com',         // lookalike path
            'https://fcm.googleapis.com.evil.example/x',       // lookalike host
            'https://fcm.googleapis.com:8443/x',               // custom port
            'https://user:pass@fcm.googleapis.com/x',          // credentials
        ] as $endpoint) {
            $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser($endpoint))->assertJsonValidationErrors('endpoint');
        }
        foreach (['https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/QK', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $endpoint) {
            $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser($endpoint))->assertCreated();
        }
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), ['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => '<script>', 'auth' => 'x']])
            ->assertJsonValidationErrors('keys.p256dh');
    }

    public function test_new_notification_is_pushed_without_private_content_and_gone_devices_are_dropped(): void
    {
        $a = $this->member('a@example.test');
        $b = $this->member('b@example.test');
        $this->loginAs($b);
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser())->assertCreated();
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser('https://web.push.apple.com/old-phone'))->assertCreated();
        $oldPhone = PushSubscription::query()->where('endpoint_hash', PushSubscription::hashEndpoint('https://web.push.apple.com/old-phone'))->value('id');
        $this->sender->gone = [(int) $oldPhone];

        app(ConnectionService::class)->request($a, $b->id);

        $this->assertCount(1, $this->sender->sent);
        $payload = $this->sender->sent[0]['payload'];
        $this->assertSame('New connection request', $payload['title']);
        $this->assertSame("@{$a->username} wants to connect.", $payload['body']);
        $this->assertSame('/app/connections', $payload['url']);
        $this->assertSame(['title', 'body', 'url', 'tag', 'notification_id'], array_keys($payload));
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $oldPhone]);
        $this->assertNotNull(PushSubscription::query()->where('user_id', $b->id)->value('last_used_at'));

        // Nobody else's devices are touched; members without push get no job at all.
        app(ConnectionService::class)->request($b, $this->member('c@example.test')->id);
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_payloads_link_to_the_right_page_and_never_include_message_text_or_reasons(): void
    {
        $push = app(PushNotificationService::class);

        $message = $push->payload('n1', ['type' => 'message.created', 'conversation_id' => 44, 'message_id' => 9, 'body' => 'secret text']);
        $this->assertSame(['New message', '/app/messages?conversation=44', 'chat-44'], [$message['title'], $message['url'], $message['tag']]);
        $this->assertStringNotContainsString('secret', json_encode($message));

        $removed = $push->payload('n2', ['type' => 'activity.member_removed', 'activity_id' => 7, 'activity_title' => 'Shivapuri hike', 'reason' => 'private moderation note']);
        $this->assertSame(['Removed from a plan', 'Shivapuri hike', '/app/activities/7'], [$removed['title'], $removed['body'], $removed['url']]);
        $this->assertStringNotContainsString('moderation', json_encode($removed));

        $this->assertSame('/app/requests', $push->payload('n3', ['type' => 'activity.join_requested', 'activity_id' => 7, 'activity_title' => 'Hike'])['url']);
        $this->assertSame('/app/verification', $push->payload('n4', ['type' => 'identity.rejected', 'reason' => 'blurry photo'])['url']);
        $this->assertStringNotContainsString('blurry', json_encode($push->payload('n4', ['type' => 'identity.rejected', 'reason' => 'blurry photo'])));
        $this->assertSame('/app/notifications', $push->payload('n5', ['type' => 'something.new'])['url']);
    }

    public function test_devices_are_private_to_their_owner_and_push_can_be_switched_off_server_side(): void
    {
        $a = $this->member('a@example.test');
        $this->loginAs($a);
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser())->assertCreated();
        $device = (int) PushSubscription::query()->value('id');

        $this->loginAs($this->member('b@example.test'));
        $this->deleteJson($this->userUrl("api/v1/user/push/devices/{$device}"))->assertNotFound();
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions/remove'), ['endpoint' => $this->browser()['endpoint']])->assertJsonPath('data.removed', false);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $device]);

        $this->loginAs($a);
        $this->postJson($this->userUrl('api/v1/user/push/test'))->assertOk()->assertJsonPath('data.sent', 1);
        $this->assertSame('Notifications are on', $this->sender->sent[0]['payload']['title']);
        $this->deleteJson($this->userUrl("api/v1/user/push/devices/{$device}"))->assertOk();

        $this->sender->on = false;
        $this->getJson($this->userUrl('api/v1/user/push'))->assertJsonPath('data.enabled', false)->assertJsonPath('data.public_key', null);
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser())->assertStatus(503)->assertJsonPath('code', 'PUSH_NOT_CONFIGURED');
    }

    public function test_a_member_keeps_at_most_ten_devices(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $member = $this->member('a@example.test');
        $this->loginAs($member);
        for ($i = 1; $i <= PushNotificationService::MAX_DEVICES + 2; $i++) {
            $this->travel(1)->seconds();
            $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser("https://fcm.googleapis.com/fcm/send/device-{$i}"))->assertCreated();
        }
        $this->assertSame(PushNotificationService::MAX_DEVICES, PushSubscription::query()->where('user_id', $member->id)->count());
        $this->assertDatabaseMissing('push_subscriptions', ['endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/device-1')]);
        $this->assertInstanceOf(User::class, PushSubscription::query()->first()->user);
    }

    public function test_categories_and_quiet_hours_decide_what_reaches_the_phone(): void
    {
        $a = $this->member('pa@example.test');
        $b = $this->member('pb@example.test');
        $this->loginAs($b);
        $this->postJson($this->userUrl('api/v1/user/push/subscriptions'), $this->browser())->assertCreated();

        // Connections: in-app only → stored for the bell, nothing pushed.
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => ['connections' => 'app']])->assertOk()
            ->assertJsonPath('data.channels.connections', 'app')->assertJsonPath('data.channels.messages', 'push');
        app(ConnectionService::class)->request($a, $b->id);
        $this->assertCount(0, $this->sender->sent);
        $this->assertSame(1, $b->notifications()->count());

        // Off → not even stored.
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => ['connections' => 'off']])->assertOk();
        app(ConnectionService::class)->request($this->member('pc@example.test'), $b->id);
        $this->assertSame(1, $b->notifications()->count());

        // Quiet hours silence the phone only (22:00–07:00 Kathmandu = 16:15–01:15 UTC).
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => ['connections' => 'push'], 'quiet_start' => '22:00', 'quiet_end' => '07:00'])->assertOk();
        $this->travelTo(now()->setTimezone('Asia/Kathmandu')->setTime(23, 30));
        app(ConnectionService::class)->request($this->member('pd@example.test'), $b->id);
        $this->assertCount(0, $this->sender->sent);
        $this->assertSame(2, $b->notifications()->count());

        $this->travelTo(now()->setTimezone('Asia/Kathmandu')->addDay()->setTime(9, 0));
        app(ConnectionService::class)->request($this->member('pe@example.test'), $b->id);
        $this->assertCount(1, $this->sender->sent);

        $this->loginAs($b); // the session expired during the time jump
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => ['nonsense' => 'push']])->assertStatus(422);
        $this->putJson($this->userUrl('api/v1/user/notification-preferences'), ['channels' => ['messages' => 'loud']])->assertJsonValidationErrors('channels.messages');
    }

    public function test_essential_notices_ignore_preferences(): void
    {
        $prefs = app(NotificationPreferences::class);
        $user = $this->member('ess@example.test');
        $prefs->save((int) $user->id, array_fill_keys(array_keys(NotificationPreferences::CATEGORIES), 'off'), '00:00', '23:59');

        foreach (['activity.cancelled', 'activity.member_removed', 'identity.rejected', 'report.resolved'] as $type) {
            $this->assertNull(NotificationPreferences::categoryFor($type), $type);
            $this->assertTrue($prefs->allowsInApp((int) $user->id, $type));
            $this->assertTrue($prefs->allowsPush((int) $user->id, $type));
        }
        $this->assertFalse($prefs->allowsInApp((int) $user->id, 'message.created'));
        $this->assertSame('requests', NotificationPreferences::categoryFor('activity.seat_booked'));
        $this->assertSame('rides', NotificationPreferences::categoryFor('activity.ride_status'));
        $this->assertSame('plan_updates', NotificationPreferences::categoryFor('activity.member_left'));
    }
}
