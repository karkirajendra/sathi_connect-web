<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Events\Chat\ConversationEvent;
use App\Events\Notification\NotificationCreated;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Catalog\ActivityCategory;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Models\User\User;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Activity\MembershipService;
use App\Services\Chat\GroupConversationService;
use App\Services\Social\ConnectionService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class MessagingTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([ConversationEvent::class, NotificationCreated::class]);
        $this->seed(CatalogSeeder::class);
    }

    /** @return array{0: User, 1: User, 2: Conversation, 3: Connection} */
    private function connectedPair(): array
    {
        $a = $this->member('a@example.test');
        $b = $this->member('b@example.test');
        $service = app(ConnectionService::class);
        $connection = $service->request($a, $b->id);
        $service->accept($b, $connection);

        return [$a, $b, Conversation::query()->where('connection_id', $connection->id)->firstOrFail(), $connection->fresh()];
    }

    private function send(Conversation $c, string $body, ?string $uuid = null): TestResponse
    {
        return $this->postJson($this->userUrl("api/v1/user/conversations/{$c->id}/messages"), ['client_message_id' => $uuid ?? (string) Str::uuid(), 'body' => $body]);
    }

    /** Published walk hosted by $host with $members accepted. @return array{0: Activity, 1: Conversation} */
    private function group(User $host, array $members): array
    {
        $activity = Activity::factory()->published()->create([
            'host_user_id' => $host->id, 'capacity' => 10,
            'activity_category_id' => ActivityCategory::query()->where('slug', 'morning-walk')->value('id'),
        ]);
        app(GroupConversationService::class)->ensureFor($activity);
        $memberships = app(MembershipService::class);
        foreach ($members as $member) {
            $memberships->accept($host, $activity, $memberships->requestToJoin($member, $activity, null));
        }

        return [$activity->fresh(), Conversation::query()->where('activity_id', $activity->id)->firstOrFail()];
    }

    public function test_direct_message_is_persisted_then_signalled_without_body_and_retries_are_idempotent(): void
    {
        [$a, $b, $conversation] = $this->connectedPair();
        $uuid = (string) Str::uuid();

        $this->loginAs($a);
        $first = $this->send($conversation, 'Namaste! See you at Ratna Park?', $uuid)->assertCreated()
            ->assertJsonPath('data.is_own', true)->assertJsonPath('data.client_message_id', $uuid)->json('data.id');
        $this->send($conversation, 'Namaste! See you at Ratna Park?', $uuid)->assertOk()->assertJsonPath('data.id', $first); // retry

        $this->assertSame(1, Message::query()->count());
        Event::assertDispatchedTimes(ConversationEvent::class, 1);
        Event::assertDispatched(ConversationEvent::class, function (ConversationEvent $e) use ($b, $conversation, $first): bool {
            $payload = $e->broadcastWith();

            return $e->recipientIds === [$b->id]
                && $payload === ['type' => 'message.created', 'conversation_id' => $conversation->id, 'message_id' => $first]
                && $e->broadcastOn()[0]->name === 'private-user.'.$b->id;
        });

        $this->loginAs($b);
        $this->getJson($this->userUrl('api/v1/user/conversations'))->assertOk()
            ->assertJsonPath('data.0.unread_count', 1)->assertJsonPath('data.0.kind', 'direct')
            ->assertJsonPath('data.0.last_message.preview', 'Namaste! See you at Ratna Park?')
            ->assertJsonPath('data.0.title', $a->first_name.' '.mb_substr($a->last_name, 0, 1).'.')
            // The other person, for the photo and the profile link; never private fields.
            ->assertJsonPath('data.0.peer.id', $a->id)->assertJsonPath('data.0.peer.username', $a->username)
            ->assertJsonPath('data.0.peer.avatar_url', null)->assertJsonMissingPath('data.0.peer.email');
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"))->assertOk()
            ->assertJsonPath('data.0.body', 'Namaste! See you at Ratna Park?')
            ->assertJsonPath('data.0.client_message_id', null); // not the sender
        $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/read"), ['message_id' => $first])
            ->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_read_pointer_is_monotonic_and_scoped_to_visible_messages(): void
    {
        [$a, $b, $conversation] = $this->connectedPair();
        $this->loginAs($a);
        $m1 = $this->send($conversation, 'one')->json('data.id');
        $m2 = $this->send($conversation, 'two')->json('data.id');

        $this->loginAs($b);
        $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/read"), ['message_id' => $m2])->assertJsonPath('data.last_read_message_id', $m2);
        $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/read"), ['message_id' => $m1])->assertJsonPath('data.last_read_message_id', $m2);

        [, , $otherConversation] = (function () {
            $c = $this->member('c@example.test');
            $d = $this->member('d@example.test');
            $s = app(ConnectionService::class);
            $s->accept($d, $s->request($c, $d->id));
            $this->loginAs($c);
            $foreign = $this->send(Conversation::query()->latest('id')->firstOrFail(), 'elsewhere')->json('data.id');

            return [$c, $d, $foreign];
        })();
        $this->loginAs($b);
        $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/read"), ['message_id' => $otherConversation])->assertUnprocessable();
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages?before_id={$otherConversation}"))->assertUnprocessable();
    }

    public function test_cursor_history_and_reconnect_catch_up(): void
    {
        [$a, , $conversation] = $this->connectedPair();
        $this->loginAs($a);
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->send($conversation, "msg {$i}")->json('data.id');
        }

        $page = $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages?limit=2"))->assertOk();
        $this->assertSame([$ids[3], $ids[4]], array_column($page->json('data'), 'id'), 'latest page, oldest first');
        $this->assertSame($ids[3], $page->json('meta.next_before_id'));
        $older = $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages?limit=2&before_id={$ids[3]}"));
        $this->assertSame([$ids[1], $ids[2]], array_column($older->json('data'), 'id'));

        $catchUp = $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages?after_id={$ids[1]}"));
        $this->assertSame([$ids[2], $ids[3], $ids[4]], array_column($catchUp->json('data'), 'id'));
    }

    public function test_outsiders_cannot_read_or_send_and_client_ids_cannot_cross_conversations(): void
    {
        [$a, , $conversation] = $this->connectedPair();
        $this->loginAs($this->member('outsider@example.test'));

        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}"))->assertNotFound();
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"))->assertNotFound();
        $this->send($conversation, 'let me in')->assertNotFound();
        $this->assertSame(0, Message::query()->count());

        [, $group] = $this->group($a, []);
        $this->loginAs($a);
        $uuid = (string) Str::uuid();
        $this->send($conversation, 'first', $uuid)->assertCreated();
        $this->send($group, 'same uuid elsewhere', $uuid)->assertConflict()->assertJsonPath('code', 'CLIENT_MESSAGE_ID_REUSED');
    }

    public function test_disconnect_closes_direct_chat_and_reconnecting_starts_a_new_access_window(): void
    {
        [$a, $b, $conversation, $connection] = $this->connectedPair();
        $this->loginAs($a);
        $this->send($conversation, 'before the break')->assertCreated();

        app(ConnectionService::class)->disconnect($a, $connection);
        // Closing ends both memberships: the former member is no longer a member at all (404, existence hidden).
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"))->assertNotFound();
        $this->send($conversation, 'still there?')->assertNotFound();
        $this->getJson($this->userUrl('api/v1/user/conversations'))->assertJsonCount(0, 'data');

        $this->travel(1)->minutes();
        $service = app(ConnectionService::class);
        $service->accept($a, $service->request($b, $a->id));
        $this->loginAs($a);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_group_chat_follows_membership_lifecycle(): void
    {
        $host = $this->member('host@example.test');
        $member = $this->member('member@example.test');
        [$activity, $group] = $this->group($host, [$member]);
        $pending = $this->member('pending@example.test');
        app(MembershipService::class)->requestToJoin($pending, $activity, null);

        $this->loginAs($member);
        $this->send($group, 'Hello group')->assertCreated();
        Event::assertDispatched(ConversationEvent::class, fn ($e) => $e->recipientIds === [$host->id]);

        $this->loginAs($pending);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->assertNotFound(); // pending ≠ member

        app(MembershipService::class)->leave($member, $activity);
        $this->loginAs($member);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->assertNotFound(); // left: immediate loss

        DB::table('activities')->where('id', $activity->id)->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
        app(ActivityLifecycleService::class)->complete($host, $activity->fresh());
        $this->loginAs($host);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->assertOk()->assertJsonCount(1, 'data');
        $this->send($group, 'after completion')->assertForbidden()->assertJsonPath('code', 'CONVERSATION_READ_ONLY');
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}"))->assertJsonPath('data.writable', false);
    }

    public function test_cancelled_group_chat_is_closed(): void
    {
        $host = $this->member('host@example.test');
        [$activity, $group] = $this->group($host, [$this->member('m@example.test')]);
        app(ActivityLifecycleService::class)->cancel($host, $activity, 'Storm warning');

        $this->loginAs($host);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->assertForbidden()->assertJsonPath('code', 'CONVERSATION_CLOSED');
    }

    public function test_blocks_inside_a_group_hide_messages_and_signals_both_ways(): void
    {
        $host = $this->member('host@example.test');
        $x = $this->member('x@example.test');
        $y = $this->member('y@example.test');
        [, $group] = $this->group($host, [$x, $y]);
        Block::query()->forceCreate(['blocker_user_id' => $x->id, 'blocked_user_id' => $y->id]);

        $this->loginAs($y);
        $this->send($group, 'from y')->assertCreated();
        Event::assertDispatched(ConversationEvent::class, fn ($e) => $e->recipientIds === [$host->id]); // not x

        $this->loginAs($x);
        $this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->assertJsonCount(0, 'data');
        $this->getJson($this->userUrl('api/v1/user/conversations'))->assertJsonPath('data.0.unread_count', 0);
        $this->send($group, 'from x')->assertCreated();

        $this->loginAs($y);
        $bodies = array_column($this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->json('data'), 'body');
        $this->assertSame(['from y'], $bodies, 'y never sees x either');
        $this->loginAs($host);
        $this->assertSame(['from y', 'from x'], array_column($this->getJson($this->userUrl("api/v1/user/conversations/{$group->id}/messages"))->json('data'), 'body'));
    }

    public function test_only_the_sender_can_delete_and_a_tombstone_remains(): void
    {
        [$a, $b, $conversation] = $this->connectedPair();
        $this->loginAs($a);
        $id = $this->send($conversation, 'oops')->json('data.id');

        $this->loginAs($b);
        $this->deleteJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages/{$id}"))->assertNotFound();
        $this->loginAs($a);
        $this->deleteJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages/{$id}"))->assertNoContent();

        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"))
            ->assertJsonPath('data.0.deleted', true)->assertJsonPath('data.0.body', null);
        $this->assertNotNull(Message::withTrashed()->find($id)?->deleted_at, 'row kept for moderation evidence');
        Event::assertDispatched(ConversationEvent::class, fn ($e) => $e->type === 'message.deleted' && $e->recipientIds === [$b->id]);
    }

    public function test_message_validation(): void
    {
        [$a, , $conversation] = $this->connectedPair();
        $this->loginAs($a);

        $this->send($conversation, '   ')->assertJsonValidationErrors('body');
        $this->send($conversation, str_repeat('क', 2001))->assertJsonValidationErrors('body');
        $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"), ['client_message_id' => 'not-a-uuid', 'body' => 'x'])
            ->assertJsonValidationErrors('client_message_id');
        $this->send($conversation, '<script>alert(1)</script>')->assertCreated()->assertJsonPath('data.body', '<script>alert(1)</script>'); // stored as text; UI escapes
    }

    public function test_private_channel_authorisation_is_user_only_and_own_channel_only(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => '1']);
        require base_path('routes/channels.php'); // channels register on the broadcaster active at boot (null in tests)
        $user = $this->member('u@example.test');
        DB::table('admin_users')->insert(['id' => $user->id, 'first_name' => 'A', 'last_name' => 'B', 'username' => 'adm', 'email' => 'adm@example.test', 'password' => bcrypt('x')]);

        $auth = fn (string $channel, string $host = 'portal') => $this->postJson(
            ($host === 'portal' ? $this->userUrl('') : $this->adminUrl('')).'api/v1/user/broadcasting/auth',
            ['socket_id' => '1234.5678', 'channel_name' => $channel],
        );

        $auth("private-user.{$user->id}")->assertUnauthorized(); // no session
        $this->loginAs($user);
        $this->assertStringStartsWith('test-key:', (string) $auth("private-user.{$user->id}")->assertOk()->json('auth'));
        $auth('private-user.'.($user->id + 1))->assertForbidden();
        $auth("private-user.{$user->id}", 'admin')->assertNotFound(); // not served on the admin host
        $this->assertSame(1, AdminUser::query()->whereKey($user->id)->count(), 'admin with the same numeric id exists but has no route to subscribe');
    }

    public function test_notifications_are_own_only_and_signalled_without_content(): void
    {
        $a = $this->member('a@example.test');
        $b = $this->member('b@example.test');
        app(ConnectionService::class)->request($a, $b->id);

        Event::assertDispatched(NotificationCreated::class, fn ($e) => $e->userId === $b->id
            && array_keys($e->broadcastWith()) === ['type', 'notification_id', 'notification_type']
            && $e->notificationType === 'connection.requested');

        $this->loginAs($b);
        $list = $this->getJson($this->userUrl('api/v1/user/notifications?filter=unread'))->assertOk()
            ->assertJsonPath('meta.unread_count', 1)->assertJsonPath('data.0.type', 'connection.requested')
            // The portal reads "payload" to build the link (resources/js/utils/notifications.ts).
            ->assertJsonPath('data.0.payload.actor.id', $a->id)->assertJsonMissingPath('data.0.data');
        $id = $list->json('data.0.id');

        $this->loginAs($a);
        $this->postJson($this->userUrl("api/v1/user/notifications/{$id}/read"))->assertNotFound(); // not theirs
        $this->loginAs($b);
        $this->postJson($this->userUrl("api/v1/user/notifications/{$id}/read"))->assertOk()
            ->assertJsonPath('data.read_at', fn ($v) => $v !== null)->assertJsonPath('data.payload.connection_id', fn ($v) => $v > 0);
        $this->postJson($this->userUrl('api/v1/user/notifications/read-all'))->assertOk()->assertJsonPath('data.marked', 0);
    }
}
