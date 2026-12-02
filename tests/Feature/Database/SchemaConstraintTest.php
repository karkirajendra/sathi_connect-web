<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\AdminUser\AdminUser;
use App\Models\Catalog\Location;
use App\Models\Ride\Ride;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 1 acceptance: foreign keys, unique keys and CHECK constraints are
 * enforced by MySQL itself. Writes use the query builder deliberately, so the
 * database (not model or service code) is what rejects invalid rows.
 */
final class SchemaConstraintTest extends TestCase
{
    use RefreshDatabase;

    private function now(): string
    {
        return now()->toDateTimeString();
    }

    // ------------------------------------------------------------- identity

    public function test_same_email_can_exist_once_per_identity_table_as_distinct_principals(): void
    {
        $user = User::factory()->create(['email' => 'shared@example.test']);
        $admin = AdminUser::factory()->create(['email' => 'shared@example.test']);

        $this->assertNotSame($user::class, $admin::class);
        $this->assertSame('users', $user->getTable());
        $this->assertSame('admin_users', $admin->getTable());
        $this->assertDatabaseHas('users', ['email' => 'shared@example.test']);
        $this->assertDatabaseHas('admin_users', ['email' => 'shared@example.test']);
    }

    public function test_email_and_username_are_unique_within_a_table_even_after_soft_delete(): void
    {
        $user = User::factory()->create(['email' => 'sita@example.test', 'username' => 'sita']);
        $user->delete();

        $this->assertSoftDeleted($user);
        $this->assertDatabaseRejects(fn () => User::factory()->create(['email' => 'sita@example.test']));
        $this->assertDatabaseRejects(fn () => User::factory()->create(['username' => 'sita']));
        $this->assertDatabaseRejects(fn () => AdminUser::factory()->count(2)->create(['username' => 'staff_same']));
    }

    public function test_emails_and_usernames_are_normalised_so_case_variants_collide(): void
    {
        $user = User::factory()->create(['email' => '  Hari.Thapa@Example.TEST ', 'username' => ' Hari_T ']);

        $this->assertSame('hari.thapa@example.test', $user->getRawOriginal('email'));
        $this->assertSame('hari_t', $user->getRawOriginal('username'));
        $this->assertDatabaseRejects(fn () => User::factory()->create(['email' => 'HARI.THAPA@example.test']));
    }

    public function test_admin_and_user_id_sequences_are_independent(): void
    {
        DB::table('users')->insert($this->rawIdentity(['id' => 5000, 'username' => 'u5000', 'email' => 'u5000@example.test']));
        DB::table('admin_users')->insert($this->rawIdentity(['id' => 5000, 'username' => 'a5000', 'email' => 'u5000@example.test']));

        $this->assertSame('u5000', User::query()->findOrFail(5000)->username);
        $this->assertSame('a5000', AdminUser::query()->findOrFail(5000)->username);
    }

    public function test_audit_log_allows_at_most_one_actor(): void
    {
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();

        DB::table('audit_logs')->insert(['actor_user_id' => $user->id, 'action' => 'user.login', 'occurred_at' => $this->now()]);
        DB::table('audit_logs')->insert(['action' => 'system.cleanup', 'occurred_at' => $this->now()]);

        $this->assertDatabaseRejects(fn () => DB::table('audit_logs')->insert([
            'actor_user_id' => $user->id, 'actor_admin_user_id' => $admin->id, 'action' => 'x', 'occurred_at' => $this->now(),
        ]));
    }

    public function test_rbac_pivots_are_unique(): void
    {
        $admin = AdminUser::factory()->create();
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'r1']);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'p.one', 'module' => 'p']);

        DB::table('admin_role_user')->insert(['admin_user_id' => $admin->id, 'admin_role_id' => $roleId]);
        DB::table('admin_permission_role')->insert(['admin_role_id' => $roleId, 'admin_permission_id' => $permissionId]);

        $this->assertDatabaseRejects(fn () => DB::table('admin_role_user')->insert(['admin_user_id' => $admin->id, 'admin_role_id' => $roleId]));
        $this->assertDatabaseRejects(fn () => DB::table('admin_permission_role')->insert(['admin_role_id' => $roleId, 'admin_permission_id' => $permissionId]));
    }

    // ------------------------------------------------------ catalog/profile

    public function test_catalog_constraints(): void
    {
        $this->assertDatabaseRejects(fn () => Location::factory()->create(['latitude' => 91]));
        $this->assertDatabaseRejects(fn () => Location::factory()->create(['longitude' => -181]));
        $this->assertDatabaseRejects(fn () => DB::table('activity_categories')->insert(['name' => 'X', 'slug' => 'x', 'kind' => 'taxi']));

        Location::factory()->create(['slug' => 'dup']);
        $this->assertDatabaseRejects(fn () => Location::factory()->create(['slug' => 'dup']));
    }

    public function test_profile_constraints(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(fn () => DB::table('profiles')->insert(['user_id' => $user->id]), 'second profile for one user');

        $other = User::factory()->create();
        DB::table('profiles')->where('user_id', $other->id)->delete();
        $this->assertDatabaseRejects(fn () => DB::table('profiles')->insert(['user_id' => $other->id, 'preferred_radius_km' => 50.5]));
        $this->assertDatabaseRejects(fn () => DB::table('profiles')->insert(['user_id' => $other->id, 'preferred_radius_km' => 0]));
        $this->assertDatabaseRejects(fn () => DB::table('profiles')->insert(['user_id' => $other->id, 'experience_level' => 'expert']));
    }

    public function test_availability_interval_must_be_positive(): void
    {
        $user = User::factory()->create();
        $at = now()->addDay();

        $this->assertDatabaseRejects(fn () => DB::table('availabilities')->insert([
            'user_id' => $user->id, 'starts_at' => $at, 'ends_at' => $at,
        ]));
    }

    public function test_only_one_active_matching_setting_per_mode(): void
    {
        $row = fn (int $version, bool $active): array => [
            'mode' => 'friend', 'version' => $version, 'weights' => '{}', 'thresholds' => '{}', 'is_active' => $active,
        ];

        DB::table('matching_settings')->insert($row(1, true));
        DB::table('matching_settings')->insert($row(2, false));
        DB::table('matching_settings')->insert(['mode' => 'ride'] + $row(1, true));

        $this->assertDatabaseRejects(fn () => DB::table('matching_settings')->insert($row(3, true)), 'second active friend config');
        $this->assertDatabaseRejects(fn () => DB::table('matching_settings')->insert($row(2, false)), 'duplicate mode/version');
        $this->assertDatabaseRejects(fn () => DB::table('matching_settings')->insert(['mode' => 'taxi'] + $row(1, false)));
    }

    // ----------------------------------------------------------- activities

    public function test_activity_constraints(): void
    {
        $this->assertDatabaseRejects(fn () => Activity::factory()->create(['ends_at' => now()->addDays(3)->setTime(5, 0)]));
        $this->assertDatabaseRejects(fn () => Activity::factory()->create(['capacity' => 1]));
        $valid = Activity::factory()->create();
        $this->assertDatabaseRejects(fn () => DB::table('activities')->where('id', $valid->id)->update(['status' => 'archived']));
        $this->assertDatabaseRejects(fn () => Activity::factory()->create(['status' => 'published', 'published_at' => null]));
        $this->assertDatabaseRejects(fn () => Activity::factory()->create(['status' => 'cancelled', 'cancelled_at' => null]));
        $this->assertDatabaseRejects(fn () => DB::table('activities')->where('id', $valid->id)->update(['experience_required' => 'expert']));
    }

    public function test_exactly_one_host_membership_per_activity(): void
    {
        $activity = Activity::factory()->create();
        $other = User::factory()->create();

        $this->assertSame(1, $activity->members()->where('role', 'host')->count());
        $this->assertDatabaseRejects(fn () => DB::table('activity_members')->insert([
            'activity_id' => $activity->id, 'user_id' => $other->id, 'role' => 'host', 'status' => 'active', 'joined_at' => $this->now(),
        ]));
        $this->assertDatabaseRejects(fn () => DB::table('activity_members')->insert([
            'activity_id' => $activity->id, 'user_id' => $activity->host_user_id, 'role' => 'participant', 'status' => 'active', 'joined_at' => $this->now(),
        ]), 'duplicate activity/user membership');

        // A participant row is fine; a host can never be in a non-active state.
        DB::table('activity_members')->insert([
            'activity_id' => $activity->id, 'user_id' => $other->id, 'role' => 'participant', 'status' => 'active', 'joined_at' => $this->now(),
        ]);
        $this->assertDatabaseRejects(fn () => DB::table('activity_members')
            ->where('activity_id', $activity->id)->where('role', 'host')->update(['status' => 'left']));
    }

    public function test_join_request_is_unique_per_activity_and_requester(): void
    {
        $request = JoinRequest::factory()->create();

        $this->assertDatabaseRejects(fn () => JoinRequest::factory()->create([
            'activity_id' => $request->activity_id, 'requester_user_id' => $request->requester_user_id,
        ]));
        $this->assertDatabaseRejects(fn () => DB::table('join_requests')->where('id', $request->id)->update(['status' => 'approved']));
    }

    // ---------------------------------------------------------------- rides

    public function test_ride_and_stop_constraints(): void
    {
        $locations = Location::factory()->count(3)->create();
        $ride = Ride::factory()->withRoute($locations->all())->create();

        $this->assertSame([0, 1, 2], $ride->stops()->pluck('position')->all());
        $this->assertDatabaseRejects(fn () => Ride::factory()->create(['activity_id' => $ride->activity_id]), 'second ride for one activity');
        $this->assertDatabaseRejects(fn () => Ride::factory()->create(['passenger_seats' => 7]));
        $this->assertDatabaseRejects(fn () => Ride::factory()->create(['passenger_seats' => 0]));
        $this->assertDatabaseRejects(fn () => DB::table('rides')->where('id', $ride->id)->update(['vehicle_type' => 'bus']));

        $stop = fn (int $position, int $locationId): array => [
            'ride_id' => $ride->id, 'location_id' => $locationId, 'position' => $position, 'estimated_at' => $this->now(),
        ];
        $this->assertDatabaseRejects(fn () => DB::table('ride_stops')->insert($stop(1, Location::factory()->create()->id)), 'duplicate position');
        $this->assertDatabaseRejects(fn () => DB::table('ride_stops')->insert($stop(3, $locations[0]->id)), 'duplicate location (loop)');
        $this->assertDatabaseRejects(fn () => DB::table('ride_stops')->insert($stop(10, Location::factory()->create()->id)), 'more than 10 stops');
    }

    public function test_reservation_stops_must_belong_to_the_same_ride(): void
    {
        [$ride, $request] = $this->rideWithPendingRequest();
        $foreignRide = Ride::factory()->withRoute(Location::factory()->count(2)->create()->all())->create();
        $foreignStop = $foreignRide->stops()->firstOrFail();
        $stops = $ride->stops()->get();

        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            $this->reservationRow($ride, $request, $foreignStop->id, $stops[1]->id),
        ), 'pickup stop from another ride');
        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            $this->reservationRow($ride, $request, $stops[0]->id, $foreignStop->id),
        ), 'dropoff stop from another ride');

        DB::table('ride_reservations')->insert($this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id));
        $this->assertDatabaseCount('ride_reservations', 1);
    }

    public function test_reservation_passenger_must_be_the_join_requester_and_rows_are_unique(): void
    {
        [$ride, $request] = $this->rideWithPendingRequest();
        $stops = $ride->stops()->get();
        $impostor = User::factory()->create();

        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            ['passenger_user_id' => $impostor->id] + $this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id),
        ), 'passenger differs from requester');
        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            $this->reservationRow($ride, $request, $stops[1]->id, $stops[1]->id),
        ), 'pickup equals dropoff');
        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            ['requested_pickup_from' => now()->addHour(), 'requested_pickup_to' => now()] + $this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id),
        ), 'inverted pickup window');
        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            ['status' => 'confirmed', 'confirmed_at' => null] + $this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id),
        ), 'confirmed without confirmed_at');

        DB::table('ride_reservations')->insert($this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id));
        $this->assertDatabaseRejects(fn () => DB::table('ride_reservations')->insert(
            $this->reservationRow($ride, $request, $stops[0]->id, $stops[1]->id),
        ), 'second reservation for one join request');
    }

    // --------------------------------------------------------------- social

    public function test_connection_pairs_are_canonical_and_unique(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->sortBy('id')->values()->all();
        $row = fn (int $low, int $high, int $by): array => [
            'user_low_id' => $low, 'user_high_id' => $high, 'requested_by_user_id' => $by, 'status' => 'pending',
        ];

        $this->assertDatabaseRejects(fn () => DB::table('connections')->insert($row($b->id, $a->id, $a->id)), 'low > high');
        $this->assertDatabaseRejects(fn () => DB::table('connections')->insert($row($a->id, $a->id, $a->id)), 'self connection');
        $outsider = User::factory()->create();
        $this->assertDatabaseRejects(fn () => DB::table('connections')->insert($row($a->id, $b->id, $outsider->id)), 'requester not an endpoint');

        DB::table('connections')->insert($row($a->id, $b->id, $b->id));
        $this->assertDatabaseRejects(fn () => DB::table('connections')->insert($row($a->id, $b->id, $a->id)), 'reciprocal duplicate');
        $this->assertDatabaseRejects(fn () => DB::table('connections')->where('user_low_id', $a->id)->update(['status' => 'friends']));
    }

    public function test_blocks_are_unique_and_never_self(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->assertDatabaseRejects(fn () => DB::table('blocks')->insert(['blocker_user_id' => $a->id, 'blocked_user_id' => $a->id]));
        DB::table('blocks')->insert(['blocker_user_id' => $a->id, 'blocked_user_id' => $b->id]);
        DB::table('blocks')->insert(['blocker_user_id' => $b->id, 'blocked_user_id' => $a->id]);
        $this->assertDatabaseRejects(fn () => DB::table('blocks')->insert(['blocker_user_id' => $a->id, 'blocked_user_id' => $b->id]));
    }

    // ----------------------------------------------------------------- chat

    public function test_conversation_has_exactly_one_parent_matching_its_kind(): void
    {
        $activity = Activity::factory()->published()->create();

        $this->assertDatabaseRejects(fn () => DB::table('conversations')->insert(['kind' => 'direct', 'activity_id' => $activity->id]));
        $this->assertDatabaseRejects(fn () => DB::table('conversations')->insert(['kind' => 'activity']));
        $this->assertDatabaseRejects(fn () => DB::table('conversations')->insert(['kind' => 'broadcast', 'activity_id' => $activity->id]));

        DB::table('conversations')->insert(['kind' => 'activity', 'activity_id' => $activity->id]);
        $this->assertDatabaseRejects(fn () => DB::table('conversations')->insert(['kind' => 'activity', 'activity_id' => $activity->id]), 'second group chat');
    }

    public function test_messages_require_sender_membership_valid_body_and_idempotency_key(): void
    {
        [$conversationId, $member, $outsider] = $this->groupConversation();
        $message = fn (int $sender, string $body, ?string $clientId = null): array => [
            'conversation_id' => $conversationId, 'sender_user_id' => $sender,
            'client_message_id' => $clientId ?? (string) Str::uuid(), 'body' => $body,
        ];

        $this->assertDatabaseRejects(fn () => DB::table('messages')->insert($message($outsider->id, 'hi')), 'non-member sender');
        $this->assertDatabaseRejects(fn () => DB::table('messages')->insert($message($member->id, '')), 'empty body');
        $this->assertDatabaseRejects(fn () => DB::table('messages')->insert($message($member->id, str_repeat('क', 2001))), '2001 characters');

        DB::table('messages')->insert($message($member->id, str_repeat('क', 2000), 'c0ffee00-0000-4000-8000-000000000001'));
        $this->assertDatabaseRejects(
            fn () => DB::table('messages')->insert($message($member->id, 'retry', 'c0ffee00-0000-4000-8000-000000000001')),
            'duplicate client_message_id for the same sender',
        );
    }

    public function test_read_pointer_must_reference_a_message_in_the_same_conversation(): void
    {
        [$conversationId, $member] = $this->groupConversation();
        [$otherConversationId, $otherMember] = $this->groupConversation();

        $foreignMessageId = DB::table('messages')->insertGetId([
            'conversation_id' => $otherConversationId, 'sender_user_id' => $otherMember->id,
            'client_message_id' => (string) Str::uuid(), 'body' => 'elsewhere',
        ]);
        $ownMessageId = DB::table('messages')->insertGetId([
            'conversation_id' => $conversationId, 'sender_user_id' => $member->id,
            'client_message_id' => (string) Str::uuid(), 'body' => 'here',
        ]);

        $pointer = fn (int $messageId) => DB::table('conversation_members')
            ->where('conversation_id', $conversationId)->where('user_id', $member->id)
            ->update(['last_read_message_id' => $messageId]);

        $this->assertDatabaseRejects(fn () => $pointer($foreignMessageId));
        $this->assertSame(1, $pointer($ownMessageId));
    }

    // --------------------------------------------------------------- safety

    public function test_report_has_exactly_one_target_and_valid_codes(): void
    {
        [$reporter, $target] = User::factory()->count(2)->create()->all();
        $activity = Activity::factory()->published()->create();
        $base = ['reporter_user_id' => $reporter->id, 'reason_code' => 'spam'];

        $this->assertDatabaseRejects(fn () => DB::table('reports')->insert($base), 'no target');
        $this->assertDatabaseRejects(fn () => DB::table('reports')->insert($base + ['reported_user_id' => $target->id, 'activity_id' => $activity->id]), 'two targets');
        $this->assertDatabaseRejects(fn () => DB::table('reports')->insert($base + ['reported_user_id' => $reporter->id]), 'self report');
        $this->assertDatabaseRejects(fn () => DB::table('reports')->insert(['reason_code' => 'dislike'] + $base + ['reported_user_id' => $target->id]));
        $this->assertDatabaseRejects(fn () => DB::table('reports')->insert(['status' => 'closed'] + $base + ['reported_user_id' => $target->id]));

        DB::table('reports')->insert($base + ['activity_id' => $activity->id]);
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_review_constraints(): void
    {
        $activity = Activity::factory()->completed()->create();
        $reviewer = User::factory()->create();
        $row = fn (array $overrides = []): array => $overrides + [
            'activity_id' => $activity->id, 'reviewer_user_id' => $reviewer->id,
            'reviewee_user_id' => $activity->host_user_id, 'rating' => 5,
        ];

        $this->assertDatabaseRejects(fn () => DB::table('reviews')->insert($row(['rating' => 6])));
        $this->assertDatabaseRejects(fn () => DB::table('reviews')->insert($row(['rating' => 0])));
        $this->assertDatabaseRejects(fn () => DB::table('reviews')->insert($row(['reviewee_user_id' => $reviewer->id])), 'self review');
        $this->assertDatabaseRejects(fn () => DB::table('reviews')->insert($row(['status' => 'deleted'])));

        DB::table('reviews')->insert($row());
        $this->assertDatabaseRejects(fn () => DB::table('reviews')->insert($row(['rating' => 3])), 'duplicate review');
    }

    public function test_moderation_action_has_exactly_one_target(): void
    {
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $activity = Activity::factory()->create();
        $base = ['admin_user_id' => $admin->id, 'action' => 'user_suspended', 'reason' => 'Test', 'occurred_at' => $this->now()];

        $this->assertDatabaseRejects(fn () => DB::table('moderation_actions')->insert($base), 'no target');
        $this->assertDatabaseRejects(fn () => DB::table('moderation_actions')->insert($base + ['target_user_id' => $user->id, 'target_activity_id' => $activity->id]));
        $this->assertDatabaseRejects(fn () => DB::table('moderation_actions')->insert(['action' => 'user_deleted'] + $base + ['target_user_id' => $user->id]));

        DB::table('moderation_actions')->insert($base + ['target_user_id' => $user->id]);
        $this->assertDatabaseCount('moderation_actions', 1);
    }

    // -------------------------------------------------------------- expenses

    public function test_expense_constraints(): void
    {
        $activity = Activity::factory()->published()->create();
        $payer = $activity->host_user_id;
        $other = User::factory()->create()->id;

        $this->assertDatabaseRejects(fn () => DB::table('expenses')->insert([
            'activity_id' => $activity->id, 'paid_by_user_id' => $payer, 'created_by_user_id' => $payer,
            'title' => 'Bus', 'amount_minor' => 0, 'incurred_at' => $this->now(),
        ]), 'zero amount');
        $this->assertDatabaseRejects(fn () => DB::table('settlements')->insert([
            'activity_id' => $activity->id, 'from_user_id' => $payer, 'to_user_id' => $payer, 'amount_minor' => 100,
        ]), 'self settlement');

        $expenseId = DB::table('expenses')->insertGetId([
            'activity_id' => $activity->id, 'paid_by_user_id' => $payer, 'created_by_user_id' => $payer,
            'title' => 'Bus', 'amount_minor' => 200_000, 'incurred_at' => $this->now(),
        ]);
        DB::table('expense_shares')->insert(['expense_id' => $expenseId, 'user_id' => $other, 'amount_minor' => 100_000]);
        $this->assertDatabaseRejects(fn () => DB::table('expense_shares')->insert(['expense_id' => $expenseId, 'user_id' => $other, 'amount_minor' => 1]));
    }

    // ------------------------------------------------------ delete policies

    public function test_referenced_identities_and_catalog_rows_cannot_be_hard_deleted(): void
    {
        $activity = Activity::factory()->published()->create();

        $this->assertDatabaseRejects(fn () => DB::table('users')->where('id', $activity->host_user_id)->delete(), 'host user');
        $this->assertDatabaseRejects(fn () => DB::table('locations')->where('id', $activity->meeting_location_id)->delete(), 'meeting location');
        $this->assertDatabaseRejects(fn () => DB::table('activity_categories')->where('id', $activity->activity_category_id)->delete(), 'category');
        $this->assertDatabaseRejects(fn () => DB::table('activities')->where('id', $activity->id)->delete(), 'activity with members');
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<string, mixed> */
    private function rawIdentity(array $overrides): array
    {
        return $overrides + ['first_name' => 'Test', 'last_name' => 'Person', 'password' => bcrypt('x')];
    }

    /** @return array{0: Ride, 1: JoinRequest} */
    private function rideWithPendingRequest(): array
    {
        $ride = Ride::factory()->withRoute(Location::factory()->count(3)->create()->all())->create();
        $request = JoinRequest::factory()->create(['activity_id' => $ride->activity_id]);

        return [$ride, $request];
    }

    /** @return array<string, mixed> */
    private function reservationRow(Ride $ride, JoinRequest $request, int $pickupId, int $dropoffId): array
    {
        return [
            'ride_id' => $ride->id,
            'join_request_id' => $request->id,
            'passenger_user_id' => $request->requester_user_id,
            'pickup_ride_stop_id' => $pickupId,
            'dropoff_ride_stop_id' => $dropoffId,
            'requested_pickup_from' => now(),
            'requested_pickup_to' => now()->addMinutes(30),
            'status' => 'pending',
        ];
    }

    /** @return array{0: int, 1: User, 2: User} conversation id, member, outsider */
    private function groupConversation(): array
    {
        $activity = Activity::factory()->ofKind(CategoryKind::Local)->published()->create();
        $conversationId = DB::table('conversations')->insertGetId(['kind' => 'activity', 'activity_id' => $activity->id]);
        $member = $activity->host()->firstOrFail();
        DB::table('conversation_members')->insert(['conversation_id' => $conversationId, 'user_id' => $member->id, 'joined_at' => $this->now()]);

        return [$conversationId, $member, User::factory()->create()];
    }
}
