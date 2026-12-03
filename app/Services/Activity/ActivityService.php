<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\DTOs\Activity\ActivityData;
use App\DTOs\Activity\ItineraryStopData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Exceptions\ApiException;
use App\Jobs\MatchRideAlerts;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\ItineraryStop;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\Ride\Ride;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Services\Chat\GroupConversationService;
use App\Support\Database\Tx;

/**
 * Authoring of local/trip activities and publication of any activity
 * (blueprint §16.1). The host is always the authenticated user, and
 * activity + host membership are created together.
 */
final class ActivityService
{
    /** Fields frozen after the first acceptance (blueprint §6). */
    private const array MATERIAL = [
        'activity_category_id', 'starts_at', 'ends_at', 'meeting_location_id',
        'destination_location_id', 'experience_required', 'estimated_cost_minor',
    ];

    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly ActivityRules $rules,
        private readonly GroupConversationService $groups,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $host, ActivityData $data): Activity
    {
        return Tx::run(function () use ($host, $data): Activity {
            $activity = new Activity;
            $activity->forceFill($data->fields + [
                'host_user_id' => $host->id,
                'status' => ActivityStatus::Draft,
                'currency' => 'NPR',
            ])->save();

            ActivityMember::query()->forceCreate([
                'activity_id' => $activity->id, 'user_id' => $host->id,
                'role' => MemberRole::Host, 'status' => MemberStatus::Active, 'joined_at' => now(),
            ]);

            if ($data->interestIds !== null) {
                $activity->interests()->sync($data->interestIds);
            }

            $this->audit->record('activity.created', $host, $activity);

            return $activity;
        });
    }

    public function update(User $host, Activity $activity, ActivityData $data): Activity
    {
        return Tx::run(function () use ($host, $activity, $data): Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Draft, ActivityStatus::Published);

            if ($activity->category->isRide()) {
                // Ride times/places derive from stops; edit via PATCH /rides/{ride}.
                $allowed = array_intersect_key($data->fields, array_flip(['title', 'description']));
                if (count($allowed) !== count($data->fields)) {
                    throw ApiException::conflict('Edit ride details through the ride endpoint.', 'USE_RIDE_ENDPOINT');
                }
            }

            $fields = $data->fields;
            $merged = array_merge($activity->only(['starts_at', 'ends_at']), array_intersect_key($fields, array_flip(['starts_at', 'ends_at'])));
            if ($merged['ends_at']->lte($merged['starts_at'])) {
                throw ApiException::invalid('ends_at', 'The end must be after the start.');
            }

            if ($this->rules->hasHadParticipants($activity)) {
                foreach (self::MATERIAL as $column) {
                    if (array_key_exists($column, $fields) && $this->differs($activity->getAttribute($column), $fields[$column])) {
                        throw ApiException::conflict('This detail is locked after the first participant was accepted. Cancel and repost instead.', 'ACTIVITY_LOCKED');
                    }
                }
                if (isset($fields['capacity']) && (int) $fields['capacity'] < (int) $activity->capacity) {
                    throw ApiException::conflict('Capacity can only be increased after participants were accepted.', 'ACTIVITY_LOCKED');
                }
                if ($data->interestIds !== null) {
                    throw ApiException::conflict('Tags are locked after the first participant was accepted.', 'ACTIVITY_LOCKED');
                }
            }

            if (isset($fields['capacity']) && (int) $fields['capacity'] < $this->rules->activeMemberCount($activity)) {
                throw ApiException::conflict('Capacity cannot be below the current number of members.', 'CAPACITY_CONFLICT');
            }

            $activity->forceFill($fields)->save();
            if ($data->interestIds !== null) {
                $activity->interests()->sync($data->interestIds);
            }
            $this->audit->record('activity.updated', $host, $activity, ['fields' => array_keys($fields)]);

            return $activity;
        });
    }

    /** @param list<ItineraryStopData> $stops */
    public function replaceItinerary(User $host, Activity $activity, array $stops): Activity
    {
        return Tx::run(function () use ($host, $activity, $stops): Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Draft, ActivityStatus::Published);

            if ($activity->category->isRide()) {
                throw ApiException::conflict('Rides use ordered ride stops, not an itinerary.', 'USE_RIDE_ENDPOINT');
            }
            if ($this->rules->hasHadParticipants($activity)) {
                throw ApiException::conflict('The itinerary is locked after the first participant was accepted.', 'ACTIVITY_LOCKED');
            }

            foreach ($stops as $i => $stop) {
                if ($stop->plannedAt !== null && ($stop->plannedAt->lt($activity->starts_at) || $stop->plannedAt->gt($activity->ends_at))) {
                    throw ApiException::invalid("stops.{$i}.planned_at", 'Planned times must fall within the activity.');
                }
            }

            ItineraryStop::query()->where('activity_id', $activity->id)->delete();
            foreach ($stops as $position => $stop) {
                ItineraryStop::query()->forceCreate([
                    'activity_id' => $activity->id, 'location_id' => $stop->locationId,
                    'position' => $position, 'planned_at' => $stop->plannedAt, 'notes' => $stop->notes,
                ]);
            }

            return $activity;
        });
    }

    /** Draft → published after full re-validation; creates the group chat with the host. */
    public function publish(User $host, Activity $activity): Activity
    {
        return Tx::run(function () use ($host, $activity): Activity {
            [$activity, $ride] = $this->locks->lock((int) $activity->id);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Draft);
            $this->rules->assertNotStarted($activity);

            $category = ActivityCategory::query()->find($activity->activity_category_id);
            if ($category === null || ! $category->is_active) {
                throw ApiException::conflict('This category is no longer available.', 'CATEGORY_INACTIVE');
            }
            $locationIds = array_filter([$activity->meeting_location_id, $activity->destination_location_id]);
            if (Location::query()->whereIn('id', $locationIds)->where('is_active', true)->count() !== count($locationIds)) {
                throw ApiException::conflict('A selected place is no longer available.', 'LOCATION_INACTIVE');
            }

            if ($category->isRide()) {
                $this->assertPublishableRide($activity, $ride);
            } elseif ($activity->capacity < 2 || $activity->capacity > 30) {
                throw ApiException::conflict('Capacity must be between 2 and 30.', 'INVALID_CAPACITY');
            }

            $activity->forceFill(['status' => ActivityStatus::Published, 'published_at' => $activity->published_at ?? now()])->save();
            $this->groups->ensureFor($activity);
            $this->audit->record('activity.published', $host, $activity);
            if ($category->isRide()) {
                MatchRideAlerts::dispatch((int) $activity->id); // after commit
            }

            return $activity;
        });
    }

    private function assertPublishableRide(Activity $activity, ?Ride $ride): void
    {
        if ($ride === null) {
            throw ApiException::conflict('Add ride details before publishing.', 'RIDE_INCOMPLETE');
        }

        $stops = RideStop::query()->where('ride_id', $ride->id)->orderBy('position')->get();
        $valid = $stops->count() >= 2 && $stops->count() <= 10
            && $stops->pluck('position')->all() === range(0, $stops->count() - 1)
            && $stops->sliding(2)->every(fn ($pair) => $pair->last()->estimated_at->gt($pair->first()->estimated_at))
            && (int) $stops->first()->location_id === (int) $activity->meeting_location_id
            && (int) $stops->last()->location_id === (int) $activity->destination_location_id
            && $stops->first()->estimated_at->equalTo($activity->starts_at)
            && $stops->last()->estimated_at->equalTo($activity->ends_at)
            && (int) $ride->contribution_minor === 0
            && (int) $activity->capacity === (int) $ride->passenger_seats + 1;

        if (! $valid) {
            throw ApiException::conflict('The ride route or seats are inconsistent. Update the ride and try again.', 'RIDE_INVALID');
        }
    }

    private function differs(mixed $current, mixed $new): bool
    {
        if ($current instanceof \DateTimeInterface && $new instanceof \DateTimeInterface) {
            return $current->getTimestamp() !== $new->getTimestamp();
        }
        if ($current instanceof \BackedEnum) {
            $current = $current->value;
        }

        return (string) $current !== (string) ($new instanceof \BackedEnum ? $new->value : $new);
    }
}
