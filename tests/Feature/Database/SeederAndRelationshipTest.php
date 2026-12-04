<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Ride\ReservationStatus;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Chat\Conversation;
use App\Models\Matching\MatchingSetting;
use App\Models\Rbac\Permission;
use App\Models\Rbac\Role;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Social\Connection;
use App\Models\User\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MatchingSettingSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Phase 1 acceptance: seeders produce the blueprint fixture set, all
 * cross-table invariants hold, relationships resolve, reference seeders are
 * idempotent and never create administrators.
 */
final class SeederAndRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_seed_matches_blueprint_fixture_counts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(30, User::query()->count());
        $this->assertSame(1, AdminUser::query()->count(), 'only the local development super-admin');
        $this->assertTrue(AdminUser::query()->where('email', 'admin@sathiconnect.com')->firstOrFail()->isSuperAdmin());
        $this->assertSame(8, ActivityCategory::query()->count()); // blueprint: 6–8 categories
        $this->assertSame(15, Interest::query()->count());
        $this->assertSame(25, Location::query()->count());
        $this->assertSame(4, MatchingSetting::query()->where('is_active', true)->count());
        $this->assertSame(17, Permission::query()->count());
        $this->assertSame(3, Role::query()->where('is_system', true)->count());

        $byKind = fn (CategoryKind $kind): int => Activity::query()
            ->whereHas('category', fn ($q) => $q->where('kind', $kind->value))->count();

        $this->assertSame(15, Ride::query()->count());
        $this->assertSame(15, $byKind(CategoryKind::Ride));
        $this->assertSame(10, $byKind(CategoryKind::Trip));
        $this->assertSame(5, Activity::query()->whereHas('category', fn ($q) => $q->where('slug', 'morning-walk'))->count());
        $this->assertSame(10, $byKind(CategoryKind::Local) - 5);

        foreach (['pending', 'accepted', 'rejected'] as $status) {
            $this->assertGreaterThan(0, DB::table('join_requests')->where('status', $status)->count(), "no {$status} join requests");
        }
        $this->assertGreaterThan(0, DB::table('blocks')->count());
        $this->assertGreaterThan(0, DB::table('connections')->where('status', 'accepted')->count());
    }

    public function test_seeded_data_respects_every_cross_table_invariant(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Activity::query()->withCount([
            'activeMembers',
            'members as host_count' => fn ($q) => $q->where('role', 'host'),
        ])->get() as $activity) {
            $this->assertLessThanOrEqual($activity->capacity, $activity->active_members_count, "activity {$activity->id} over capacity");
            $this->assertSame(1, $activity->host_count, "activity {$activity->id} host count");

            if ($activity->status !== ActivityStatus::Draft) {
                $this->assertTrue($activity->conversation()->exists(), "activity {$activity->id} has no group chat");
            }
        }

        foreach (Ride::query()->with(['activity', 'stops'])->withCount('confirmedReservations')->get() as $ride) {
            $this->assertLessThanOrEqual($ride->passenger_seats, $ride->confirmed_reservations_count);
            $this->assertSame($ride->passenger_seats + 1, $ride->activity->capacity);
            $this->assertSame(range(0, $ride->stops->count() - 1), $ride->stops->pluck('position')->all());
            $this->assertTrue($ride->stops->first()->estimated_at->equalTo($ride->activity->starts_at));
            $this->assertTrue($ride->stops->last()->estimated_at->equalTo($ride->activity->ends_at));
            $this->assertSame($ride->stops->first()->location_id, $ride->activity->meeting_location_id);
        }

        foreach (RideReservation::query()->with(['pickupStop', 'dropoffStop', 'joinRequest', 'ride'])->get() as $reservation) {
            $this->assertLessThan($reservation->dropoffStop->position, $reservation->pickupStop->position);
            $this->assertSame($reservation->ride->activity_id, $reservation->joinRequest->activity_id);

            if ($reservation->status === ReservationStatus::Confirmed) {
                $this->assertDatabaseHas('activity_members', [
                    'activity_id' => $reservation->ride->activity_id, 'user_id' => $reservation->passenger_user_id, 'status' => 'active',
                ]);
            }
        }

        foreach (Connection::query()->where('status', 'accepted')->with('conversation.members')->get() as $connection) {
            $this->assertNotNull($connection->conversation);
            $this->assertEqualsCanonicalizing(
                [$connection->user_low_id, $connection->user_high_id],
                $connection->conversation->members->pluck('user_id')->all(),
            );
        }

        // Every activity member of a chat-enabled activity can read its group chat.
        $missing = DB::table('activity_members as m')
            ->join('conversations as c', 'c.activity_id', '=', 'm.activity_id')
            ->where('m.status', 'active')
            ->whereNotExists(fn ($q) => $q->from('conversation_members as cm')
                ->whereColumn('cm.conversation_id', 'c.id')->whereColumn('cm.user_id', 'm.user_id'))
            ->count();
        $this->assertSame(0, $missing);
    }

    public function test_reference_seeders_are_idempotent(): void
    {
        $this->seed([RbacSeeder::class, CatalogSeeder::class, MatchingSettingSeeder::class]);
        $counts = fn (): array => [
            DB::table('admin_permissions')->count(), DB::table('admin_roles')->count(), DB::table('admin_permission_role')->count(),
            DB::table('locations')->count(), DB::table('interests')->count(), DB::table('activity_categories')->count(),
            DB::table('matching_settings')->count(),
        ];
        $first = $counts();

        $this->seed([RbacSeeder::class, CatalogSeeder::class, MatchingSettingSeeder::class]);

        $this->assertSame($first, $counts());
    }

    public function test_seeded_matching_weights_sum_to_one_per_mode(): void
    {
        $this->seed(MatchingSettingSeeder::class);

        foreach (MatchingSetting::query()->get() as $setting) {
            $this->assertEqualsWithDelta(1.0, array_sum($setting->weights), 1e-9, $setting->mode->value);
            foreach ($setting->weights as $weight) {
                $this->assertGreaterThanOrEqual(0, $weight);
            }
        }
    }

    public function test_core_relationships_resolve(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ride = Ride::query()->has('confirmedReservations')->with([
            'activity.host.profile', 'activity.category', 'activity.meetingLocation', 'activity.conversation.members',
            'stops.location', 'reservations.passenger', 'reservations.pickupStop',
        ])->firstOrFail();

        $this->assertInstanceOf(User::class, $ride->activity->host);
        $this->assertTrue($ride->activity->category->isRide());
        $this->assertNotNull($ride->activity->host->profile);
        $this->assertSame($ride->activity->meeting_location_id, $ride->stops->first()->location->id);
        $this->assertTrue($ride->activity->isHostedBy($ride->activity->host));

        $host = User::query()->with(['hostedActivities', 'interests', 'preferredCategories', 'availabilities', 'activityMemberships'])
            ->findOrFail($ride->activity->host_user_id);
        $this->assertTrue($host->hostedActivities->contains($ride->activity_id));
        $this->assertNotEmpty($host->interests);

        $connection = Connection::query()->where('status', 'accepted')->with('conversation')->firstOrFail();
        $low = User::query()->findOrFail($connection->user_low_id);
        $this->assertSame($connection->user_high_id, $connection->otherUserId($connection->user_low_id));
        $this->assertTrue($low->connections()->whereKey($connection->id)->exists());
        $this->assertSame(1, Connection::query()->between($connection->user_high_id, $connection->user_low_id)->count());

        $conversation = Conversation::query()->has('messages')->with(['messages.sender', 'members.user'])->firstOrFail();
        $memberIds = $conversation->members->pluck('user_id');
        foreach ($conversation->messages as $message) {
            $this->assertTrue($memberIds->contains($message->sender_user_id));
            $this->assertArrayNotHasKey('body', $message->toArray(), 'message bodies are hidden from default serialization');
        }
    }

    public function test_domain_helpers(): void
    {
        $this->assertSame([3, 9], Connection::canonicalPair(9, 3));
        $this->assertThrows(fn () => Connection::canonicalPair(4, 4), InvalidArgumentException::class);

        $this->assertTrue(ActivityStatus::Draft->canTransitionTo(ActivityStatus::Published));
        $this->assertTrue(ActivityStatus::Published->canTransitionTo(ActivityStatus::Cancelled));
        $this->assertFalse(ActivityStatus::Completed->canTransitionTo(ActivityStatus::Published));
        $this->assertFalse(ActivityStatus::Cancelled->canTransitionTo(ActivityStatus::Published));
        $this->assertFalse(ActivityStatus::Draft->canTransitionTo(ActivityStatus::Completed));
    }
}
