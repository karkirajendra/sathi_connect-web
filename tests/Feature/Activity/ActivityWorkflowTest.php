<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Models\Activity\Activity;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Chat\Conversation;
use App\Models\Social\Block;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class ActivityWorkflowTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
        $this->host = $this->member('host@example.test');
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'category_id' => ActivityCategory::query()->where('slug', 'hiking')->value('id'),
            'title' => 'Shivapuri sunrise hike',
            'description' => 'Fictional test hike from the public temple gate.',
            'meeting_location_id' => Location::query()->where('slug', 'budhanilkantha-temple')->value('id'),
            'destination_location_id' => Location::query()->where('slug', 'shivapuri-gate')->value('id'),
            'starts_at' => $this->ktm(3, 6),
            'ends_at' => $this->ktm(3, 12),
            'capacity' => 3,
            'estimated_cost_minor' => 50_000,
            'interest_ids' => Interest::query()->whereIn('slug', ['hiking', 'photography'])->pluck('id')->all(),
        ];
    }

    /** Host creates + publishes; returns the activity id. */
    private function published(array $overrides = []): int
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload($overrides))->assertCreated()->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk()->assertJsonPath('data.status', 'published');

        return $id;
    }

    private function requestJoin(User $user, int $activityId): int
    {
        $this->loginAs($user);

        return $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests"), ['message' => 'Count me in'])
            ->assertCreated()->json('data.id');
    }

    private function accept(int $activityId, int $requestId): TestResponse
    {
        $this->loginAs($this->host);

        return $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$requestId}/accept"));
    }

    public function test_host_creates_draft_with_membership_and_times_stored_in_utc(): void
    {
        $this->loginAs($this->host);
        $response = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload() + ['host_user_id' => 999, 'status' => 'published'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.host.id', $this->host->id)
            ->assertJsonPath('data.available_spots', 2)
            ->assertJsonPath('data.viewer.role', 'host')
            ->assertJsonCount(2, 'data.interests');

        $activity = Activity::query()->findOrFail($response->json('data.id'));
        $this->assertSame(now('Asia/Kathmandu')->startOfDay()->addDays(3)->setTime(6, 0)->utc()->toDateTimeString(), $activity->getRawOriginal('starts_at'));
        $this->assertSame(1, $activity->members()->where('role', 'host')->where('user_id', $this->host->id)->count());
    }

    public function test_create_validation(): void
    {
        $this->loginAs($this->host);
        $rideCategory = ActivityCategory::query()->where('kind', 'ride')->value('id');

        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['category_id' => $rideCategory]))->assertJsonValidationErrors('category_id');
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['starts_at' => now()->subHour()->toIso8601String()]))->assertJsonValidationErrors('starts_at');
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['ends_at' => $this->ktm(3, 5)]))->assertJsonValidationErrors('ends_at');
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['capacity' => 1]))->assertJsonValidationErrors('capacity');
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['capacity' => 31]))->assertJsonValidationErrors('capacity');
    }

    public function test_drafts_are_invisible_to_others_and_publication_creates_group_chat(): void
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload())->json('data.id');

        $this->loginAs($this->member('other@example.test'));
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}"))->assertNotFound();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertNotFound();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertNotFound();

        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertConflict();

        $conversation = Conversation::query()->where('activity_id', $id)->firstOrFail();
        $this->assertSame([$this->host->id], $conversation->members()->pluck('user_id')->all());
    }

    public function test_discovery_lists_published_upcoming_non_ride_activities_and_hides_blocked_hosts(): void
    {
        $visible = $this->published();
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['title' => 'Draft only']))->assertCreated();
        $blockedHost = $this->member('blockedhost@example.test');
        $this->loginAs($blockedHost);
        $hidden = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['title' => 'Hidden']))->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$hidden}/publish"))->assertOk();

        $viewer = $this->member('viewer@example.test');
        Block::query()->forceCreate(['blocker_user_id' => $blockedHost->id, 'blocked_user_id' => $viewer->id]);
        $this->loginAs($viewer);

        $ids = array_column($this->getJson($this->userUrl('api/v1/user/activities'))->assertOk()->json('data'), 'id');
        $this->assertSame([$visible], $ids);
        $this->getJson($this->userUrl("api/v1/user/activities/{$hidden}"))->assertNotFound();
        $this->assertSame([], $this->getJson($this->userUrl('api/v1/user/activities?budget_max_minor=10000'))->json('data'));
        $this->assertSame([$visible], array_column($this->getJson($this->userUrl('api/v1/user/activities?kind=trip&q=Shivapuri'))->json('data'), 'id'));
    }

    public function test_discovery_filters_by_nearby_location_ids_and_sorts(): void
    {
        $budhanilkantha = Location::query()->where('slug', 'budhanilkantha-temple')->value('id');
        $other = Location::query()->whereKeyNot($budhanilkantha)->value('id');
        $cheap = $this->published(['title' => 'Cheap later', 'estimated_cost_minor' => 10_000, 'starts_at' => $this->ktm(4, 6), 'ends_at' => $this->ktm(4, 9)]);
        $pricey = $this->published(['title' => 'Pricey sooner', 'estimated_cost_minor' => 90_000]);
        $elsewhere = $this->published(['title' => 'Elsewhere', 'meeting_location_id' => $other, 'estimated_cost_minor' => null]);

        $this->loginAs($this->member('viewer@example.test'));
        $ids = fn (string $query): array => array_column($this->getJson($this->userUrl("api/v1/user/activities?{$query}"))->assertOk()->json('data'), 'id');

        $this->assertEqualsCanonicalizing([$cheap, $pricey], $ids("location_ids[]={$budhanilkantha}"));
        $this->assertEqualsCanonicalizing([$cheap, $pricey, $elsewhere], $ids("location_ids[]={$budhanilkantha}&location_ids[]={$other}"));
        $this->assertSame([$cheap, $pricey, $elsewhere], $ids('sort=cost_low'), 'unknown cost sorts last');
        $this->assertSame([$pricey, $cheap, $elsewhere], $ids('sort=cost_high'));
        $this->assertSame($cheap, $ids('sort=soonest')[2]);
        $this->assertSame([$elsewhere, $pricey, $cheap], $ids('sort=newest'));

        $this->getJson($this->userUrl('api/v1/user/activities?sort=password'))->assertUnprocessable();
        $this->getJson($this->userUrl('api/v1/user/activities?location_ids[]=abc'))->assertUnprocessable();
    }

    public function test_join_accept_creates_membership_and_chat_access_once(): void
    {
        $id = $this->published();
        $alice = $this->member('alice@example.test');
        $requestId = $this->requestJoin($alice, $id);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertConflict()->assertJsonPath('code', 'REQUEST_PENDING');
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}/members"))->assertNotFound(); // pending isn't membership

        $this->accept($id, $requestId)->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->accept($id, $requestId)->assertConflict()->assertJsonPath('code', 'REQUEST_NOT_PENDING'); // double click
        Notification::assertSentTo($alice, ActivityNotification::class, fn ($n) => $n->event === 'request_accepted');

        $this->assertSame(1, DB::table('activity_members')->where('activity_id', $id)->where('user_id', $alice->id)->where('status', 'active')->count());
        $conversation = Conversation::query()->where('activity_id', $id)->firstOrFail();
        $this->assertEqualsCanonicalizing([$this->host->id, $alice->id], $conversation->members()->whereNull('left_at')->pluck('user_id')->all());

        $this->loginAs($alice);
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}"))->assertJsonPath('data.viewer.membership', 'active')->assertJsonPath('data.available_spots', 1);
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}/members"))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->userUrl('api/v1/user/join-requests?direction=outgoing'))->assertJsonPath('data.0.status', 'accepted');
    }

    public function test_capacity_counts_host_and_full_activities_reject_requests_and_acceptance(): void
    {
        $id = $this->published(['capacity' => 2]);
        $first = $this->requestJoin($this->member('a@example.test'), $id);
        $second = $this->requestJoin($this->member('b@example.test'), $id); // pending does not reserve capacity

        $this->accept($id, $first)->assertOk();
        $this->accept($id, $second)->assertConflict()->assertJsonPath('code', 'ACTIVITY_FULL');

        $this->loginAs($this->member('c@example.test'));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertConflict()->assertJsonPath('code', 'ACTIVITY_FULL');
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}"))->assertJsonPath('data.is_full', true);
    }

    public function test_forged_nested_request_id_from_another_activity_is_not_found(): void
    {
        $a = $this->published(['title' => 'A activity']);
        $b = $this->published(['title' => 'B activity']);
        $requestOnA = $this->requestJoin($this->member('x@example.test'), $a);

        $this->accept($b, $requestOnA)->assertNotFound();
        $this->assertSame('pending', DB::table('join_requests')->where('id', $requestOnA)->value('status'));
    }

    public function test_non_host_cannot_decide_and_requester_can_cancel(): void
    {
        $id = $this->published();
        $requester = $this->member('r@example.test');
        $requestId = $this->requestJoin($requester, $id);

        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests/{$requestId}/accept"))->assertForbidden();
        $this->loginAs($this->member('stranger@example.test'));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests/{$requestId}/cancel"))->assertNotFound();
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertForbidden();

        $this->loginAs($requester);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests/{$requestId}/cancel"))->assertOk()->assertJsonPath('data.status', 'cancelled');
        // Resubmission reuses the same row.
        $this->assertSame($requestId, $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertCreated()->json('data.id'));
    }

    public function test_experience_requirement_unknown_level_does_not_qualify(): void
    {
        $id = $this->published(['experience_required' => 'advanced']);

        $this->loginAs($this->member('beginner@example.test', 'beginner'));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertConflict()->assertJsonPath('code', 'EXPERIENCE_REQUIRED');
        $this->loginAs($this->member('unknown@example.test', null));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertConflict()->assertJsonPath('code', 'EXPERIENCE_REQUIRED');
        $this->loginAs($this->member('pro@example.test', 'advanced'));
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertCreated();
    }

    public function test_acceptance_refuses_a_requester_blocked_with_an_existing_member(): void
    {
        $id = $this->published(['capacity' => 5]);
        $member = $this->member('member@example.test');
        $this->accept($id, $this->requestJoin($member, $id))->assertOk();

        $other = $this->member('other@example.test');
        $requestId = $this->requestJoin($other, $id);
        Block::query()->forceCreate(['blocker_user_id' => $member->id, 'blocked_user_id' => $other->id]);

        $this->accept($id, $requestId)->assertConflict()->assertJsonPath('code', 'BLOCKED_PAIR_IN_GROUP');
    }

    public function test_leave_and_remove_release_capacity_and_chat_access(): void
    {
        $id = $this->published(['capacity' => 3]);
        $leaver = $this->member('leaver@example.test');
        $removed = $this->member('removed@example.test');
        $this->accept($id, $this->requestJoin($leaver, $id))->assertOk();
        $this->accept($id, $this->requestJoin($removed, $id))->assertOk();
        $conversation = Conversation::query()->where('activity_id', $id)->firstOrFail();

        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/leave"))->assertConflict()->assertJsonPath('code', 'HOST_CANNOT_LEAVE');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/members/{$removed->id}/remove"), [])->assertJsonValidationErrors('reason');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/members/{$removed->id}/remove"), ['reason' => 'Repeatedly late'])->assertNoContent();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/members/{$this->host->id}/remove"), ['reason' => 'x x x'])->assertConflict();

        $this->loginAs($leaver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/leave"))->assertNoContent();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/leave"))->assertConflict()->assertJsonPath('code', 'NOT_A_MEMBER');

        $this->assertSame([$this->host->id], $conversation->members()->whereNull('left_at')->pluck('user_id')->all());
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}"))->assertJsonPath('data.available_spots', 2);
        $this->assertSame('left', DB::table('activity_members')->where('activity_id', $id)->where('user_id', $leaver->id)->value('status'));

        $this->loginAs($removed);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/requests"))->assertForbidden()->assertJsonPath('code', 'REMOVED_BY_HOST');
        Notification::assertSentTo($removed, ActivityNotification::class, fn ($n) => $n->event === 'member_removed' && $n->reason === 'Repeatedly late');
    }

    public function test_material_fields_lock_after_first_acceptance(): void
    {
        $id = $this->published(['capacity' => 4]);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}"), [])->assertStatus(405);
        $this->patchJson($this->userUrl("api/v1/user/activities/{$id}"), ['starts_at' => $this->ktm(4, 6), 'ends_at' => $this->ktm(4, 12)])->assertOk();

        $this->accept($id, $this->requestJoin($this->member('p@example.test'), $id))->assertOk();

        $this->patchJson($this->userUrl("api/v1/user/activities/{$id}"), ['starts_at' => $this->ktm(5, 6), 'ends_at' => $this->ktm(5, 12)])
            ->assertConflict()->assertJsonPath('code', 'ACTIVITY_LOCKED');
        $this->patchJson($this->userUrl("api/v1/user/activities/{$id}"), ['capacity' => 3])->assertConflict();
        $this->putJson($this->userUrl("api/v1/user/activities/{$id}/itinerary"), ['stops' => []])->assertConflict();
        $this->patchJson($this->userUrl("api/v1/user/activities/{$id}"), ['title' => 'Renamed hike', 'capacity' => 6])->assertOk()
            ->assertJsonPath('data.title', 'Renamed hike')->assertJsonPath('data.capacity', 6);
    }

    public function test_cancel_closes_chat_cancels_pending_and_notifies_participants(): void
    {
        $id = $this->published(['capacity' => 4]);
        $participant = $this->member('p@example.test');
        $this->accept($id, $this->requestJoin($participant, $id))->assertOk();
        $pending = $this->requestJoin($this->member('q@example.test'), $id);

        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/cancel"), ['reason' => 'Heavy rain forecast'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/cancel"), ['reason' => 'again'])->assertConflict();

        $this->assertSame('cancelled', DB::table('join_requests')->where('id', $pending)->value('status'));
        $this->assertNotNull(Conversation::query()->where('activity_id', $id)->value('closed_at'));
        Notification::assertSentTo($participant, ActivityNotification::class, fn ($n) => $n->event === 'cancelled' && $n->reason === 'Heavy rain forecast');
        $this->assertDatabaseHas('audit_logs', ['action' => 'activity.cancelled', 'actor_user_id' => $this->host->id, 'subject_id' => $id]);
    }

    public function test_complete_only_after_end(): void
    {
        $id = $this->published();
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/complete"))->assertConflict()->assertJsonPath('code', 'ACTIVITY_NOT_ENDED');

        $this->travel(5)->days();
        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/complete"))->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_itinerary_replace_validates_times(): void
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload())->json('data.id');
        $loc = Location::query()->limit(2)->pluck('id')->all();

        $this->putJson($this->userUrl("api/v1/user/activities/{$id}/itinerary"), ['stops' => [['location_id' => $loc[0], 'planned_at' => $this->ktm(9, 6)]]])
            ->assertUnprocessable();
        $this->putJson($this->userUrl("api/v1/user/activities/{$id}/itinerary"), ['stops' => [
            ['location_id' => $loc[0], 'planned_at' => $this->ktm(3, 6), 'notes' => 'Gate'],
            ['location_id' => $loc[1]],
        ]])->assertOk()->assertJsonCount(2, 'data.itinerary')->assertJsonPath('data.itinerary.0.notes', 'Gate');
    }

    public function test_account_closure_cancels_hosted_activities_and_withdraws_memberships(): void
    {
        $hosted = $this->published(['capacity' => 4]);
        $participant = $this->member('p@example.test');
        $this->accept($hosted, $this->requestJoin($participant, $hosted))->assertOk();

        $otherHost = $this->member('otherhost@example.test');
        $this->loginAs($otherHost);
        $joined = $this->postJson($this->userUrl('api/v1/user/activities'), $this->payload(['title' => 'Other']))->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$joined}/publish"))->assertOk();
        $this->loginAs($this->host);
        $requestId = $this->postJson($this->userUrl("api/v1/user/activities/{$joined}/requests"))->json('data.id');
        $this->loginAs($otherHost);
        $this->postJson($this->userUrl("api/v1/user/activities/{$joined}/requests/{$requestId}/accept"))->assertOk();

        $this->loginAs($this->host);
        $this->postJson($this->userUrl('api/v1/user/profile/close-account'), ['password' => 'password', 'confirmation' => 'CLOSE'])->assertNoContent();

        $this->assertSame('cancelled', DB::table('activities')->where('id', $hosted)->value('status'));
        $this->assertSame('left', DB::table('activity_members')->where('activity_id', $joined)->where('user_id', $this->host->id)->value('status'));
        Notification::assertSentTo($participant, ActivityNotification::class, fn ($n) => $n->event === 'cancelled');
    }
}
