<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Ride\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStatusUpdate;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Illuminate\Support\Collection;

/**
 * Trip status without live tracking: the driver taps "leaving now", "running
 * late", "at <stop>" or "trip finished"; a passenger taps "I'm here" or
 * "running late". Everyone else on the ride is notified. Only members of the
 * ride can post or read, and only around the trip (2 h before departure
 * until 2 h after the planned arrival).
 */
final class RideStatusService
{
    public const array DRIVER = ['leaving', 'late', 'at_stop', 'finished'];

    public const array PASSENGER = ['here', 'late'];

    public const array DELAYS = [5, 10, 15, 20, 30, 45, 60];

    private const int WINDOW_BEFORE_MIN = 120;

    private const int WINDOW_AFTER_MIN = 120;

    private const int REPEAT_GAP_SECONDS = 60;

    public function post(User $user, Ride $ride, string $status, ?int $delay, ?int $stopId): RideStatusUpdate
    {
        $activity = Activity::query()->findOrFail($ride->activity_id);
        $isDriver = $this->assertMember($user, $activity);
        if ($activity->status !== ActivityStatus::Published) {
            throw ApiException::conflict('Trip updates are only for upcoming rides.', 'RIDE_NOT_ACTIVE');
        }
        if (! $this->windowOpen($activity)) {
            throw ApiException::conflict('Trip updates open two hours before departure.', 'NOT_TRIP_TIME');
        }
        if (! in_array($status, $isDriver ? self::DRIVER : self::PASSENGER, true)) {
            throw ApiException::invalid('status', 'That update is not available to you on this ride.');
        }
        if ($status === 'late' && ! in_array($delay, self::DELAYS, true)) {
            throw ApiException::invalid('delay_minutes', 'Choose how late you will be.');
        }

        if ($status === 'at_stop') {
            if ($stopId === null || ! RideStop::query()->where('ride_id', $ride->id)->whereKey($stopId)->exists()) {
                throw ApiException::invalid('ride_stop_id', 'Choose a stop on this ride.');
            }
        } elseif ($status === 'here') {
            // A passenger is "here" at their own pickup stop.
            $stopId = RideReservation::query()->where('ride_id', $ride->id)->where('passenger_user_id', $user->id)
                ->where('status', ReservationStatus::Confirmed->value)->value('pickup_ride_stop_id');
        } else {
            $stopId = null;
        }

        $recent = RideStatusUpdate::query()->where('ride_id', $ride->id)->where('user_id', $user->id)->where('status', $status)
            ->where('created_at', '>', now()->subSeconds(self::REPEAT_GAP_SECONDS))->exists();
        if ($recent) {
            throw ApiException::conflict('You just sent that update.', 'TOO_SOON');
        }

        $update = RideStatusUpdate::query()->create([
            'ride_id' => $ride->id, 'user_id' => $user->id, 'status' => $status,
            'delay_minutes' => $status === 'late' ? $delay : null, 'ride_stop_id' => $stopId,
        ]);

        $text = $this->describe($update->load('stop.location'), $user, $isDriver);
        User::query()->whereKeyNot($user->id)->where('is_active', true)
            ->whereIn('id', ActivityMember::query()->where('activity_id', $activity->id)->where('status', MemberStatus::Active->value)->select('user_id'))
            ->get()->each(fn (User $u) => $u->notify(ActivityNotification::make('ride_status', $activity, $text)));

        return $update;
    }

    /** @return array{updates: list<array<string, mixed>>, delay_minutes: int, finished: bool, window_open: bool, role: string} */
    public function timeline(User $user, Ride $ride): array
    {
        $activity = Activity::query()->findOrFail($ride->activity_id);
        $isDriver = $this->assertMember($user, $activity);
        $hostId = (int) $activity->host_user_id;

        /** @var Collection<int, RideStatusUpdate> $updates */
        $updates = RideStatusUpdate::query()->where('ride_id', $ride->id)->with(['user', 'stop.location'])
            ->orderByDesc('id')->limit(30)->get()->reverse()->values();
        $driverLatest = $updates->filter(fn (RideStatusUpdate $u) => (int) $u->user_id === $hostId);
        $lastLate = $driverLatest->last(fn (RideStatusUpdate $u) => $u->status === 'late');

        return [
            'updates' => $updates->map(fn (RideStatusUpdate $u): array => [
                'id' => $u->id,
                'status' => $u->status,
                'delay_minutes' => $u->delay_minutes,
                'stop' => $u->stop ? ['id' => $u->stop->id, 'name' => $u->stop->location?->name] : null,
                'by_driver' => (int) $u->user_id === $hostId,
                'user' => ['id' => $u->user_id, 'display_name' => $this->name($u->user)],
                'text' => $this->describe($u, $u->user, (int) $u->user_id === $hostId),
                'created_at' => $u->created_at?->toIso8601ZuluString(),
            ])->all(),
            'delay_minutes' => (int) ($lastLate?->delay_minutes ?? 0),
            'finished' => $driverLatest->contains(fn (RideStatusUpdate $u) => $u->status === 'finished'),
            'window_open' => $activity->status === ActivityStatus::Published && $this->windowOpen($activity),
            'role' => $isDriver ? 'driver' : 'passenger',
        ];
    }

    /** @return bool true when the user is the driver */
    private function assertMember(User $user, Activity $activity): bool
    {
        if ((int) $activity->host_user_id === (int) $user->id) {
            return true;
        }
        $active = ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $user->id)
            ->where('status', MemberStatus::Active->value)->exists();
        if (! $active) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }

        return false;
    }

    private function windowOpen(Activity $activity): bool
    {
        return now()->between($activity->starts_at->copy()->subMinutes(self::WINDOW_BEFORE_MIN), $activity->ends_at->copy()->addMinutes(self::WINDOW_AFTER_MIN));
    }

    private function describe(RideStatusUpdate $u, ?User $user, bool $isDriver): string
    {
        $who = $isDriver ? 'Driver' : $this->name($user);
        $place = $u->stop?->location?->name;

        return match ($u->status) {
            'leaving' => "{$who} is leaving now",
            'late' => "{$who} is running about {$u->delay_minutes} min late",
            'at_stop' => "{$who} has reached ".($place ?? 'a stop'),
            'finished' => "{$who} finished the trip",
            'here' => "{$who} is waiting at ".($place ?? 'the pickup'),
            default => "{$who} sent an update",
        };
    }

    private function name(?User $user): string
    {
        return $user ? trim($user->first_name.' '.mb_substr((string) $user->last_name, 0, 1).'.') : 'Someone';
    }
}
