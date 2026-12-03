<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Models\Chat\Conversation;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Social\ConnectionNotification;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class SocialTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
    }

    private function person(string $email, bool $discoverable = true, array $attributes = []): User
    {
        return User::factory()->withProfile(Profile::factory()->state(['discovery_enabled' => $discoverable, 'show_area' => false]))
            ->create(['email' => $email] + $attributes);
    }

    private function actingAsPerson(User $user): void
    {
        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => $user->email, 'password' => 'password'])->assertOk();
    }

    public function test_discovery_lists_only_eligible_opted_in_unblocked_people_with_public_fields(): void
    {
        $me = $this->person('me@example.test');
        $visible = $this->person('visible@example.test', attributes: ['mobile' => '+9779800000000']);
        $this->person('hidden@example.test', discoverable: false);
        $this->person('inactive@example.test', attributes: ['is_active' => false]);
        $this->person('unverified@example.test', attributes: ['email_verified_at' => null]);
        $blocker = $this->person('blocker@example.test');
        $blocked = $this->person('blocked@example.test');
        $minor = $this->person('minor@example.test');
        $minor->profile->forceFill(['adult_confirmed_at' => null])->save();
        $this->actingAsPerson($me);
        $this->postJson($this->userUrl('api/v1/user/blocks'), ['target_user_id' => $blocked->id])->assertCreated();
        Block::query()->forceCreate(['blocker_user_id' => $blocker->id, 'blocked_user_id' => $me->id]);

        $response = $this->getJson($this->userUrl('api/v1/user/people'))->assertOk();

        $this->assertSame([$visible->id], array_column($response->json('data'), 'id'));
        $person = $response->json('data.0');
        foreach (['email', 'mobile', 'last_name', 'budget_max_minor', 'availabilities', 'timezone', 'password'] as $private) {
            $this->assertArrayNotHasKey($private, $person, "leaks {$private}");
        }
        $this->assertNull($person['area'], 'area hidden unless show_area');
        $this->assertStringNotContainsString('9800000000', $response->getContent());
    }

    public function test_profile_view_hides_blocked_and_non_discoverable_people_but_shows_connections(): void
    {
        $me = $this->person('me@example.test');
        $private = $this->person('private@example.test', discoverable: false);
        $friend = $this->person('friend@example.test', discoverable: false);
        [$low, $high] = Connection::canonicalPair($me->id, $friend->id);
        Connection::query()->forceCreate(['user_low_id' => $low, 'user_high_id' => $high, 'requested_by_user_id' => $friend->id, 'status' => 'accepted']);
        $this->actingAsPerson($me);

        $this->getJson($this->userUrl("api/v1/user/people/{$private->id}"))->assertNotFound();
        $this->getJson($this->userUrl("api/v1/user/people/{$friend->id}"))->assertOk()->assertJsonPath('data.connection.status', 'accepted');
        $this->getJson($this->userUrl('api/v1/user/people/999999'))->assertNotFound();
    }

    public function test_full_connection_lifecycle_with_direct_chat(): void
    {
        $a = $this->person('a@example.test');
        $b = $this->person('b@example.test');

        $this->actingAsPerson($a);
        $id = $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $b->id])->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.direction', 'outgoing')->json('data.id');
        Notification::assertSentTo($b, ConnectionNotification::class);

        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/accept"))->assertForbidden(); // requester cannot accept
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $b->id])->assertConflict()->assertJsonPath('code', 'CONNECTION_PENDING');

        $this->actingAsPerson($b);
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $a->id])
            ->assertConflict()->assertJsonPath('code', 'CONNECTION_REQUEST_INCOMING'); // reciprocal request is not consent
        $this->getJson($this->userUrl('api/v1/user/connections?direction=incoming&status=pending'))->assertJsonCount(1, 'data');
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/accept"))->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/accept"))->assertConflict();

        $conversation = Conversation::query()->where('connection_id', $id)->firstOrFail();
        $this->assertNull($conversation->closed_at);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $conversation->members()->whereNull('left_at')->pluck('user_id')->all());
        $this->assertSame(1, Connection::query()->count(), 'one canonical row');

        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/disconnect"))->assertOk()->assertJsonPath('data.status', 'disconnected');
        $this->assertNotNull($conversation->fresh()->closed_at);
        $this->assertSame(0, $conversation->members()->whereNull('left_at')->count());

        // Resubmission reuses the same row; re-acceptance opens a NEW access window.
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $a->id])->assertCreated()->assertJsonPath('data.id', $id);
        $this->actingAsPerson($a);
        $this->travel(1)->minutes();
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/accept"))->assertOk();
        $this->assertNull($conversation->fresh()->closed_at);
        $this->assertTrue($conversation->members()->where('user_id', $a->id)->firstOrFail()->joined_at->gt($conversation->created_at));
    }

    public function test_reject_and_cancel_are_role_restricted_and_outsiders_get_404(): void
    {
        $a = $this->person('a@example.test');
        $b = $this->person('b@example.test');
        $outsider = $this->person('c@example.test');

        $this->actingAsPerson($a);
        $id = $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $b->id])->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/reject"))->assertForbidden();

        $this->actingAsPerson($outsider);
        foreach (['accept', 'reject', 'cancel', 'disconnect'] as $action) {
            $this->postJson($this->userUrl("api/v1/user/connections/{$id}/{$action}"))->assertNotFound();
        }

        $this->actingAsPerson($b);
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/cancel"))->assertForbidden();
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/reject"))->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertNull(Conversation::query()->where('connection_id', $id)->first(), 'no chat without acceptance');
    }

    public function test_cannot_connect_with_self_ineligible_or_blocking_users_and_block_is_not_revealed(): void
    {
        $me = $this->person('me@example.test');
        $inactive = $this->person('off@example.test', attributes: ['is_active' => false]);
        $blocker = $this->person('blocker@example.test');
        Block::query()->forceCreate(['blocker_user_id' => $blocker->id, 'blocked_user_id' => $me->id]);
        $this->actingAsPerson($me);

        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $me->id])->assertUnprocessable();
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $inactive->id])->assertNotFound();
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $blocker->id])
            ->assertNotFound()->assertJsonPath('code', 'NOT_FOUND'); // indistinguishable from "no such user"
    }

    public function test_blocking_ends_the_connection_closes_chat_and_unblocking_does_not_reconnect(): void
    {
        $a = $this->person('a@example.test');
        $b = $this->person('b@example.test');
        $this->actingAsPerson($a);
        $id = $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $b->id])->json('data.id');
        $this->actingAsPerson($b);
        $this->postJson($this->userUrl("api/v1/user/connections/{$id}/accept"))->assertOk();

        $this->postJson($this->userUrl('api/v1/user/blocks'), ['target_user_id' => $a->id])->assertCreated()->assertJsonPath('data.user_id', $a->id);
        $this->postJson($this->userUrl('api/v1/user/blocks'), ['target_user_id' => $a->id])->assertOk(); // idempotent repeat: 200, same row
        $this->assertSame(1, Block::query()->count());
        $this->assertSame('disconnected', Connection::query()->findOrFail($id)->status->value);
        $this->assertNotNull(Conversation::query()->where('connection_id', $id)->firstOrFail()->closed_at);
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $a->id])->assertConflict()->assertJsonPath('code', 'USER_BLOCKED');
        $this->postJson($this->userUrl('api/v1/user/blocks'), ['target_user_id' => $b->id])->assertUnprocessable();

        $this->getJson($this->userUrl('api/v1/user/blocks'))->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.email');
        $this->deleteJson($this->userUrl("api/v1/user/blocks/{$a->id}"))->assertNoContent();
        $this->deleteJson($this->userUrl("api/v1/user/blocks/{$a->id}"))->assertNotFound();
        $this->assertSame('disconnected', Connection::query()->findOrFail($id)->status->value, 'no automatic reconnection');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.unblocked', 'actor_user_id' => $b->id]);
    }

    public function test_dashboard_returns_real_counts(): void
    {
        $a = $this->person('a@example.test');
        $b = $this->person('b@example.test');
        $this->actingAsPerson($b);
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $a->id]);
        $this->actingAsPerson($a);

        $this->getJson($this->userUrl('api/v1/user/dashboard'))->assertOk()
            ->assertJsonPath('data.counts.incoming_connection_requests', 1)
            ->assertJsonPath('data.counts.hosting_upcoming', 0)
            ->assertJsonPath('data.counts.unread_messages', 0)
            ->assertJsonPath('data.upcoming', []);
    }

    public function test_dashboard_checklist_tracks_setup_steps(): void
    {
        $a = $this->person('a@example.test');
        $a->forceFill(['identity_verified_at' => null, 'image' => null])->save();
        $a->profile->forceFill(['bio' => null, 'discovery_enabled' => false])->save();
        $a->interests()->detach();
        $this->actingAsPerson($a);

        $this->getJson($this->userUrl('api/v1/user/dashboard'))->assertOk()
            ->assertJsonPath('data.checklist', ['photo' => false, 'about' => false, 'interests' => false, 'identity' => 'missing', 'first_plan' => false, 'discoverable' => false]);

        $a->forceFill(['identity_verified_at' => now()])->save();
        $a->profile->forceFill(['discovery_enabled' => true])->save();
        $this->getJson($this->userUrl('api/v1/user/dashboard'))
            ->assertJsonPath('data.checklist.identity', 'verified')->assertJsonPath('data.checklist.discoverable', true);
    }
}
