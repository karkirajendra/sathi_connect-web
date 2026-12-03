<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Chat\ConversationKind;
use App\Enums\Ride\ReservationStatus;
use App\Enums\Ride\VehicleType;
use App\Enums\Safety\ReportReason;
use App\Enums\Safety\ReportStatus;
use App\Enums\Safety\ReviewStatus;
use App\Enums\Social\ConnectionStatus;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\ItineraryStop;
use App\Models\Activity\JoinRequest;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;
use App\Models\Chat\Message;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStop;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Models\User\Availability;
use App\Models\User\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * LOCAL/TESTING demo fixtures (never production): 30 fictional adults,
 * 15 planned rides, 10 trips, 5 morning walks, 10 other activities, plus
 * accepted / pending / rejected requests, connections, blocks, chat, reports
 * and reviews. Every record respects the same invariants the services will
 * enforce (one host, capacity, confirmed seats <= passenger seats, members
 * mirrored into conversations, ordered pickup < dropoff).
 *
 * Seeded Faker, so a fresh run reproduces the same fixture shape. All instants are converted to UTC before
 * persistence: Eloquent formats a Carbon in ITS OWN timezone, so a
 * Kathmandu-zoned instant must never be saved unconverted.
 *
 * Password: DEMO_USER_PASSWORD if set, otherwise a random one printed once.
 */
class DemoSeeder extends Seeder
{
    private const string TZ = 'Asia/Kathmandu';

    /** User indexes kept out of activities: blocked pair, suspended, not adult-confirmed. */
    private const array NON_PARTICIPANTS = [26, 27, 28, 29];

    /** @var Collection<int, User> */
    private Collection $users;

    /** @var array<string, Location> */
    private array $locations = [];

    /** @var array<string, ActivityCategory> */
    private array $categories = [];

    private CarbonImmutable $today;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must never run in production.');
        }

        fake()->seed(20261202);
        $this->today = CarbonImmutable::now(self::TZ)->startOfDay();

        $password = (string) (env('DEMO_USER_PASSWORD') ?: Str::password(16, symbols: false));

        DB::transaction(function () use ($password): void {
            $this->locations = Location::query()->get()->keyBy('slug')->all();
            $this->categories = ActivityCategory::query()->get()->keyBy('slug')->all();

            if (count($this->locations) < 20 || count($this->categories) < 7) {
                throw new RuntimeException('Run CatalogSeeder before DemoSeeder.');
            }

            $this->seedUsers(Hash::make($password));
            $this->seedWalks();
            $this->seedTrips();
            $this->seedMiscActivities();
            $this->seedRides();
            $this->seedSocialGraph();
            $this->seedSafety();
        });

        if (! env('DEMO_USER_PASSWORD')) {
            $this->command?->warn("Demo users (local only) share the generated password: {$password}");
        }
    }

    // ------------------------------------------------------------------ users

    private function seedUsers(string $passwordHash): void
    {
        $this->users = User::factory()->count(30)->create(['password' => $passwordHash])->values();
        $interestIds = Interest::query()->pluck('id')->all();
        $categoryIds = collect($this->categories)->pluck('id')->all();
        $locationIds = collect($this->locations)->pluck('id')->all();

        foreach ($this->users as $index => $user) {
            $user->profile->forceFill([
                'location_id' => fake()->randomElement($locationIds),
                'discovery_enabled' => $index < 24,
                'show_area' => $index < 18,
                'adult_confirmed_at' => $index === 29 ? null : now(),
            ])->save();

            $user->interests()->sync(fake()->randomElements($interestIds, fake()->numberBetween(2, 5)));
            $user->preferredCategories()->sync(fake()->randomElements($categoryIds, fake()->numberBetween(1, 3)));

            // Two or three non-overlapping morning/evening windows this week.
            foreach (fake()->randomElements(range(1, 7), fake()->numberBetween(2, 3)) as $dayOffset) {
                $morning = fake()->boolean();
                $start = $this->local($dayOffset, $morning ? 6 : 17);

                Availability::query()->forceCreate([
                    'user_id' => $user->id,
                    'starts_at' => $start,
                    'ends_at' => $start->addHours(3),
                ]);
            }
        }

        // Suspended account: retains history, cannot authenticate (Phase 2).
        $this->users[28]->forceFill(['is_active' => false])->save();
    }

    // ------------------------------------------------------------- activities

    private function seedWalks(): void
    {
        $walks = [
            ['Sunrise walk around Ratna Park', 'ratna-park'],
            ['Swayambhu stairs morning climb', 'swayambhu-main-stairs'],
            ['Boudha kora morning walk', 'boudhanath-stupa-gate'],
            ['Jawalakhel easy morning loop', 'jawalakhel-chowk'],
            ['Tinkune park brisk walk', 'tinkune'],
        ];

        foreach ($walks as $i => [$title, $meeting]) {
            $activity = $this->createActivity(
                host: $this->users[$i],
                category: 'morning-walk',
                title: $title,
                meeting: $meeting,
                start: $this->local($i + 1, 6),
                hours: 1.5,
                capacity: 8,
                status: ActivityStatus::Published,
                interests: ['running', 'yoga'],
            );

            $this->populate($activity, accepted: 2 + $i % 2, pending: 1, rejected: $i % 2);
        }
    }

    private function seedTrips(): void
    {
        $trips = [
            ['Shivapuri summit day hike', 'hiking', 'budhanilkantha-temple', 'shivapuri-gate', 8, ExperienceLevel::Intermediate, 80_000],
            ['Chandragiri ridge hike', 'hiking', 'kalanki-chowk', 'chandragiri-cable-car-base', 10, ExperienceLevel::Beginner, 150_000],
            ['Nagarkot sunrise overnight trip', 'trip-sharing', 'koteshwor-chowk', 'nagarkot-view-tower', 6, null, 350_000],
            ['Godawari botanical garden outing', 'trip-sharing', 'lagankhel-bus-park', 'godawari-botanical-garden', 8, null, 60_000],
            ['Sundarijal to Chisapani trek start', 'hiking', 'chabahil-chowk', 'sundarijal-trailhead', 6, ExperienceLevel::Advanced, 200_000],
            ['Bhaktapur heritage day trip', 'trip-sharing', 'koteshwor-chowk', 'bhaktapur-durbar-square', 10, null, 100_000],
            ['Champadevi-style Kirtipur ridge hike', 'hiking', 'tu-gate-kirtipur', 'chandragiri-cable-car-base', 8, ExperienceLevel::Intermediate, 50_000],
        ];

        foreach ($trips as $i => [$title, $category, $meeting, $destination, $capacity, $experience, $cost]) {
            $activity = $this->createActivity(
                host: $this->users[5 + $i],
                category: $category,
                title: $title,
                meeting: $meeting,
                destination: $destination,
                start: $this->local(4 + $i, 7),
                hours: 8,
                capacity: $capacity,
                status: ActivityStatus::Published,
                cost: $cost,
                experience: $experience,
                interests: ['hiking', 'photography', 'travel'],
            );

            $this->itinerary($activity, [$meeting, $destination]);
            $this->populate($activity, accepted: 2, pending: 1, rejected: $i === 0 ? 1 : 0);
        }

        // Two completed trips (with reviews) and one draft.
        foreach ([['Phulchoki-style Godawari hike (completed)', 'godawari-botanical-garden'], ['Swayambhu photo walk trip (completed)', 'swayambhu-main-stairs']] as $j => [$title, $meeting]) {
            $start = $this->local(-6 - $j, 7);
            $activity = $this->createActivity(
                host: $this->users[12 + $j],
                category: 'trip-sharing',
                title: $title,
                meeting: $meeting,
                start: $start,
                hours: 6,
                capacity: 6,
                status: ActivityStatus::Completed,
                cost: 40_000,
                interests: ['photography', 'travel'],
            );

            $members = $this->populate($activity, accepted: 3, pending: 0, rejected: 0);
            $this->reviews($activity, $members);
        }

        $this->createActivity(
            host: $this->users[14],
            category: 'hiking',
            title: 'Draft: Jamacho monastery hike',
            meeting: 'balaju-chowk',
            start: $this->local(14, 7),
            hours: 7,
            capacity: 8,
            status: ActivityStatus::Draft,
            interests: ['hiking'],
        );
    }

    private function seedMiscActivities(): void
    {
        $misc = [
            ['Ring-road evening cycling loop', 'cycling', 'kalanki-chowk', ActivityStatus::Published, 6],
            ['Patan heritage cycle ride', 'cycling', 'patan-durbar-square', ActivityStatus::Published, 5],
            ['Weekend Bhaktapur cycle', 'cycling', 'suryabinayak-chowk', ActivityStatus::Draft, 6],
            ['Futsal friendly 5-a-side', 'sports', 'new-baneshwor-chowk', ActivityStatus::Published, 10],
            ['Badminton doubles evening', 'sports', 'pulchowk', ActivityStatus::Published, 4],
            ['Cricket practice at TU ground', 'sports', 'tu-gate-kirtipur', ActivityStatus::Cancelled, 12],
            ['Thamel coffee and book swap', 'coffee-social', 'thamel-chowk', ActivityStatus::Published, 3],
            ['Language exchange coffee', 'coffee-social', 'jawalakhel-chowk', ActivityStatus::Published, 6],
            ['Board games afternoon', 'coffee-social', 'maharajgunj-chowk', ActivityStatus::Draft, 6],
            ['Photography meetup at Boudha', 'coffee-social', 'boudhanath-stupa-gate', ActivityStatus::Published, 8],
        ];

        foreach ($misc as $i => [$title, $category, $meeting, $status, $capacity]) {
            $activity = $this->createActivity(
                host: $this->users[($i + 15) % 26],
                category: $category,
                title: $title,
                meeting: $meeting,
                start: $this->local(2 + $i, 17),
                hours: 2,
                capacity: $capacity,
                status: $status,
                interests: $category === 'cycling' ? ['cycling'] : ($category === 'sports' ? ['football', 'badminton'] : ['coffee', 'music']),
            );

            if ($status === ActivityStatus::Published) {
                // "Thamel coffee" (capacity 3) is deliberately filled: host + 2.
                $this->populate($activity, accepted: min(2, $capacity - 1), pending: $i % 2, rejected: 0);
            }
        }
    }

    // ------------------------------------------------------------------ rides

    private function seedRides(): void
    {
        $corridors = [
            ['koteshwor-chowk', 'tinkune', 'new-baneshwor-chowk', 'ratna-park'],
            ['kalanki-chowk', 'ratna-park', 'new-baneshwor-chowk', 'koteshwor-chowk'],
            ['lagankhel-bus-park', 'pulchowk', 'new-baneshwor-chowk'],
            ['bhaktapur-durbar-square', 'suryabinayak-chowk', 'koteshwor-chowk', 'tinkune'],
            ['boudhanath-stupa-gate', 'chabahil-chowk', 'maharajgunj-chowk', 'balaju-chowk'],
            ['gongabu-bus-park', 'balaju-chowk', 'thamel-chowk', 'ratna-park'],
            ['tu-gate-kirtipur', 'kalanki-chowk', 'ratna-park'],
            ['budhanilkantha-temple', 'maharajgunj-chowk', 'thamel-chowk'],
        ];

        for ($i = 0; $i < 15; $i++) {
            $route = $corridors[$i % count($corridors)];
            $seats = [1, 2, 3, 4, 2][$i % 5];
            $isDraft = $i >= 13;
            $start = $this->local(1 + intdiv($i, 3), [8, 9, 18][$i % 3], 15 * ($i % 4));

            $ride = $this->createRide(
                host: $this->users[$i % 26],
                route: $route,
                start: $start,
                seats: $seats,
                status: $isDraft ? ActivityStatus::Draft : ActivityStatus::Published,
            );

            if ($isDraft) {
                continue;
            }

            // Ride #4 (seats 2) is fully booked; others leave seats free.
            $confirmed = $i === 4 ? $seats : min($seats, $i % 3);
            $this->reserveSeats($ride, $confirmed, pending: $i % 2, rejected: $i % 4 === 0 ? 1 : 0);
        }
    }

    // ----------------------------------------------------------------- social

    private function seedSocialGraph(): void
    {
        $pairs = [
            [0, 1, ConnectionStatus::Accepted], [0, 2, ConnectionStatus::Accepted], [1, 3, ConnectionStatus::Accepted],
            [4, 5, ConnectionStatus::Accepted], [6, 7, ConnectionStatus::Accepted], [8, 9, ConnectionStatus::Accepted],
            [10, 11, ConnectionStatus::Accepted], [12, 13, ConnectionStatus::Accepted],
            [2, 14, ConnectionStatus::Pending], [15, 3, ConnectionStatus::Pending], [16, 17, ConnectionStatus::Pending],
            [18, 0, ConnectionStatus::Pending], [19, 20, ConnectionStatus::Pending],
            [21, 22, ConnectionStatus::Rejected], [23, 1, ConnectionStatus::Rejected], [26, 5, ConnectionStatus::Rejected],
        ];

        foreach ($pairs as [$from, $to, $status]) {
            $requester = $this->users[$from];
            $recipient = $this->users[$to];
            [$low, $high] = Connection::canonicalPair((int) $requester->id, (int) $recipient->id);

            $connection = Connection::query()->forceCreate([
                'user_low_id' => $low,
                'user_high_id' => $high,
                'requested_by_user_id' => $requester->id,
                'status' => $status,
                'responded_at' => $status === ConnectionStatus::Pending ? null : now(),
            ]);

            if ($status === ConnectionStatus::Accepted) {
                $conversation = Conversation::query()->forceCreate([
                    'kind' => ConversationKind::Direct,
                    'connection_id' => $connection->id,
                ]);
                $this->joinConversation($conversation, $requester, now());
                $this->joinConversation($conversation, $recipient, now());
                $this->chat($conversation, [$requester, $recipient], [
                    'Hi! Saw we both like weekend hikes.',
                    'Yes! Are you joining the Shivapuri hike?',
                    'Planning to. See you at the temple gate.',
                ]);
            }
        }

        // users[26] blocks users[27]; users[3] blocks the suspended users[28].
        foreach ([[26, 27], [3, 28]] as [$blocker, $blocked]) {
            Block::query()->forceCreate([
                'blocker_user_id' => $this->users[$blocker]->id,
                'blocked_user_id' => $this->users[$blocked]->id,
            ]);
        }
    }

    private function seedSafety(): void
    {
        Report::query()->forceCreate([
            'reporter_user_id' => $this->users[26]->id,
            'reported_user_id' => $this->users[27]->id,
            'reason_code' => ReportReason::Harassment,
            'details' => 'Fictional demo case: repeated unwanted connection requests.',
            'status' => ReportStatus::Open,
        ]);

        $cancelled = Activity::query()->where('status', ActivityStatus::Cancelled->value)->firstOrFail();
        Report::query()->forceCreate([
            'reporter_user_id' => $this->users[2]->id,
            'activity_id' => $cancelled->id,
            'reason_code' => ReportReason::MisleadingActivity,
            'details' => 'Fictional demo case: venue did not match the description.',
            'status' => ReportStatus::Open,
        ]);

        // A message report can only come from a recipient of that message.
        $message = Message::query()->orderBy('id')->firstOrFail();
        $recipient = ConversationMember::query()
            ->where('conversation_id', $message->conversation_id)
            ->where('user_id', '<>', $message->sender_user_id)
            ->firstOrFail();

        Report::query()->forceCreate([
            'reporter_user_id' => $recipient->user_id,
            'message_id' => $message->id,
            'reason_code' => ReportReason::Spam,
            'details' => null,
            'status' => ReportStatus::Open,
        ]);
    }

    // ---------------------------------------------------------------- helpers

    /** Kathmandu wall-clock time $days from today, converted to UTC. */
    private function local(int $days, int $hour, int $minute = 0): CarbonImmutable
    {
        return $this->today->addDays($days)->setTime($hour, $minute)->utc();
    }

    /**
     * @param  list<string>  $interests  interest slugs
     */
    private function createActivity(
        User $host,
        string $category,
        string $title,
        string $meeting,
        CarbonImmutable $start,
        float $hours,
        int $capacity,
        ActivityStatus $status,
        ?string $destination = null,
        ?int $cost = null,
        ?ExperienceLevel $experience = null,
        array $interests = [],
    ): Activity {
        $publishedAt = $status === ActivityStatus::Draft ? null : $start->subDays(3)->min(CarbonImmutable::now());

        $activity = Activity::factory()->create([
            'host_user_id' => $host->id,
            'activity_category_id' => $this->categories[$category]->id,
            'title' => $title,
            'description' => 'Fictional demo activity. Meet at the public meeting point; details are shared in the group chat after approval.',
            'meeting_location_id' => $this->locations[$meeting]->id,
            'destination_location_id' => $destination ? $this->locations[$destination]->id : null,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes((int) round($hours * 60)),
            'capacity' => $capacity,
            'estimated_cost_minor' => $cost,
            'experience_required' => $experience,
            'status' => $status,
            'published_at' => $publishedAt,
            'cancelled_at' => $status === ActivityStatus::Cancelled ? now() : null,
            'completed_at' => $status === ActivityStatus::Completed ? $start->addMinutes((int) round($hours * 60) + 30) : null,
            'created_at' => $publishedAt?->subDay() ?? now(),
        ]);

        if ($interests !== []) {
            $activity->interests()->sync(Interest::query()->whereIn('slug', $interests)->pluck('id')->all());
        }

        // Published (and later states) carry a group conversation with the host.
        if ($status !== ActivityStatus::Draft) {
            $conversation = Conversation::query()->forceCreate([
                'kind' => ConversationKind::Activity,
                'activity_id' => $activity->id,
                'closed_at' => $status === ActivityStatus::Cancelled ? now() : null,
            ]);
            $this->joinConversation($conversation, $host, $publishedAt ?? CarbonImmutable::now());
        }

        return $activity;
    }

    /** @param list<string> $slugs */
    private function itinerary(Activity $activity, array $slugs): void
    {
        foreach ($slugs as $position => $slug) {
            ItineraryStop::query()->forceCreate([
                'activity_id' => $activity->id,
                'location_id' => $this->locations[$slug]->id,
                'position' => $position,
                'planned_at' => $activity->starts_at->copy()->addHours($position * 2),
                'notes' => $position === 0 ? 'Gather at the public meeting point.' : null,
            ]);
        }
    }

    /**
     * Accepted members (<= capacity - 1), pending and rejected requests drawn
     * from distinct eligible non-host users.
     *
     * @return list<User> accepted participants
     */
    private function populate(Activity $activity, int $accepted, int $pending, int $rejected): array
    {
        $accepted = min($accepted, $activity->capacity - 1);
        $candidates = $this->eligibleUsers()->reject(fn (User $u): bool => $u->id === $activity->host_user_id)->shuffle()->values();
        $decisionAt = CarbonImmutable::parse($activity->published_at ?? CarbonImmutable::now())->addHours(6)->min(CarbonImmutable::now());

        $members = [];
        foreach ($candidates->take($accepted) as $user) {
            $this->joinRequest($activity, $user, JoinRequestStatus::Accepted, $decisionAt);
            $this->addMember($activity, $user, $decisionAt);
            $members[] = $user;
        }

        foreach ($candidates->slice($accepted, $pending) as $user) {
            $this->joinRequest($activity, $user, JoinRequestStatus::Pending, null);
        }

        foreach ($candidates->slice($accepted + $pending, $rejected) as $user) {
            $this->joinRequest($activity, $user, JoinRequestStatus::Rejected, $decisionAt);
        }

        if ($members !== [] && $activity->conversation()->exists()) {
            $conversation = $activity->conversation()->firstOrFail();
            $this->chat($conversation, [$activity->host()->firstOrFail(), $members[0]], [
                'Welcome! We meet at the public meeting point 10 minutes early.',
                'Thanks for accepting, see you there.',
            ]);
        }

        return $members;
    }

    /** @param list<string> $route location slugs, in travel order */
    private function createRide(User $host, array $route, CarbonImmutable $start, int $seats, ActivityStatus $status): Ride
    {
        $minutesApart = 12;
        $endsAt = $start->addMinutes($minutesApart * (count($route) - 1));
        $from = $this->locations[$route[0]];
        $to = $this->locations[$route[array_key_last($route)]];

        $activity = $this->createActivity(
            host: $host,
            category: 'planned-carpool',
            title: "Carpool: {$from->name} to {$to->name}",
            meeting: $route[0],
            destination: $route[array_key_last($route)],
            start: $start,
            hours: ($endsAt->getTimestamp() - $start->getTimestamp()) / 3600,
            capacity: $seats + 1,
            status: $status,
        );

        $ride = Ride::query()->forceCreate([
            'activity_id' => $activity->id,
            'vehicle_type' => $seats > 4 ? VehicleType::Van : VehicleType::Car,
            'passenger_seats' => $seats,
            'contribution_minor' => 0,
            'notes' => 'Free planned carpool. Public pickup points only.',
        ] + self::rideOptions((int) $activity->id));

        foreach ($route as $position => $slug) {
            RideStop::query()->forceCreate([
                'ride_id' => $ride->id,
                'location_id' => $this->locations[$slug]->id,
                'position' => $position,
                'estimated_at' => $start->addMinutes($minutesApart * $position),
            ]);
        }

        return $ride;
    }

    private function reserveSeats(Ride $ride, int $confirmed, int $pending, int $rejected): void
    {
        $activity = $ride->activity()->firstOrFail();
        $stops = $ride->stops()->get()->values();
        $candidates = $this->eligibleUsers()->reject(fn (User $u): bool => $u->id === $activity->host_user_id)->shuffle()->values();
        $decisionAt = CarbonImmutable::parse($activity->published_at)->addHours(2)->min(CarbonImmutable::now());

        $plan = array_merge(
            array_fill(0, $confirmed, ReservationStatus::Confirmed),
            array_fill(0, $pending, ReservationStatus::Pending),
            array_fill(0, $rejected, ReservationStatus::Rejected),
        );

        foreach ($plan as $n => $status) {
            $passenger = $candidates[$n];
            // Ordered segment: pickup strictly before dropoff.
            $pickupIndex = $n % ($stops->count() - 1);
            $pickup = $stops[$pickupIndex];
            $dropoff = $stops[fake()->numberBetween($pickupIndex + 1, $stops->count() - 1)];

            $requestStatus = match ($status) {
                ReservationStatus::Confirmed => JoinRequestStatus::Accepted,
                ReservationStatus::Pending => JoinRequestStatus::Pending,
                default => JoinRequestStatus::Rejected,
            };

            $request = $this->joinRequest($activity, $passenger, $requestStatus, $status === ReservationStatus::Pending ? null : $decisionAt);

            RideReservation::query()->forceCreate([
                'ride_id' => $ride->id,
                'join_request_id' => $request->id,
                'passenger_user_id' => $passenger->id,
                'pickup_ride_stop_id' => $pickup->id,
                'dropoff_ride_stop_id' => $dropoff->id,
                'requested_pickup_from' => $pickup->estimated_at->copy()->subMinutes(15),
                'requested_pickup_to' => $pickup->estimated_at->copy()->addMinutes(15),
                'status' => $status,
                'confirmed_at' => $status === ReservationStatus::Confirmed ? $decisionAt : null,
            ]);

            if ($status === ReservationStatus::Confirmed) {
                $this->addMember($activity, $passenger, $decisionAt);
            }
        }
    }

    private function joinRequest(Activity $activity, User $user, JoinRequestStatus $status, ?CarbonImmutable $decidedAt): JoinRequest
    {
        return JoinRequest::query()->forceCreate([
            'activity_id' => $activity->id,
            'requester_user_id' => $user->id,
            'status' => $status,
            'message' => fake()->optional(0.6)->randomElement(['Count me in!', 'First time joining, is that okay?', 'I know the route well.']),
            'decided_by_user_id' => $decidedAt ? $activity->host_user_id : null,
            'decided_at' => $decidedAt,
        ]);
    }

    /** Membership and group chat access are always granted together. */
    private function addMember(Activity $activity, User $user, CarbonImmutable $joinedAt): void
    {
        ActivityMember::query()->forceCreate([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'role' => MemberRole::Participant,
            'status' => MemberStatus::Active,
            'joined_at' => $joinedAt,
        ]);

        $conversation = Conversation::query()->where('activity_id', $activity->id)->first();
        if ($conversation !== null) {
            $this->joinConversation($conversation, $user, $joinedAt);
        }
    }

    private function joinConversation(Conversation $conversation, User $user, CarbonImmutable|\DateTimeInterface $joinedAt): void
    {
        ConversationMember::query()->forceCreate([
            'conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'joined_at' => $joinedAt,
        ]);
    }

    /**
     * Alternating messages between members; the first speaker's read pointer
     * advances to the last message so unread counts differ realistically.
     *
     * @param  list<User>  $speakers
     * @param  list<string>  $lines
     */
    private function chat(Conversation $conversation, array $speakers, array $lines): void
    {
        $sentAt = CarbonImmutable::now()->subHours(count($lines) + 1);
        $last = null;

        foreach ($lines as $n => $body) {
            $sender = $speakers[$n % count($speakers)];
            $last = Message::query()->forceCreate([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $sender->id,
                'client_message_id' => (string) Str::uuid(),
                'body' => $body,
                'created_at' => $sentAt->addMinutes($n * 7),
                'updated_at' => $sentAt->addMinutes($n * 7),
            ]);
        }

        if ($last !== null) {
            $conversation->forceFill(['last_message_at' => $last->created_at])->save();
            ConversationMember::query()
                ->where('conversation_id', $conversation->id)
                ->where('user_id', $speakers[0]->id)
                ->update(['last_read_message_id' => $last->id]);
        }
    }

    /** @param list<User> $participants */
    private function reviews(Activity $activity, array $participants): void
    {
        foreach ($participants as $participant) {
            Review::query()->forceCreate([
                'activity_id' => $activity->id,
                'reviewer_user_id' => $participant->id,
                'reviewee_user_id' => $activity->host_user_id,
                'rating' => fake()->numberBetween(4, 5),
                'comment' => fake()->randomElement(['Well organised and on time.', 'Friendly group, clear meeting point.', null]),
                'status' => ReviewStatus::Visible,
            ]);
        }
    }

    /** @return Collection<int, User> */
    private function eligibleUsers(): Collection
    {
        return $this->users->reject(fn (User $u, int $i): bool => in_array($i, self::NON_PARTICIPANTS, true));
    }

    /** Varied, fictional car details and preferences so search filters have something to show. */
    private static function rideOptions(int $seed): array
    {
        $cars = [['Hyundai i20', 'White'], ['Suzuki Swift', 'Red'], ['Toyota Hiace', 'Silver'], ['Kia Picanto', 'Blue'], ['Tata Nexon', 'Grey']];
        [$model, $colour] = $cars[$seed % count($cars)];

        return [
            'instant_booking' => $seed % 3 === 0,
            'vehicle_model' => $model,
            'vehicle_colour' => $colour,
            'plate_suffix' => (string) (1000 + ($seed * 379) % 9000),
            'smoking_allowed' => false,
            'pets_allowed' => $seed % 4 === 1,
            'luggage' => ['small', 'medium', 'large', 'small'][$seed % 4],
            'quiet_ride' => $seed % 2 === 0,
        ];
    }
}
