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
use App\Models\Ride\TripShare;
use App\Models\User\User;
use Illuminate\Support\Str;

/**
 * "Share my trip": a driver or confirmed passenger sends a trusted contact a
 * private link showing the ride, the driver's first name and car (with the
 * plate ending), the route with times, the sharer's own stops and the latest
 * trip updates. No login, no user ids, no contact details, no location.
 */
final class TripShareService
{
    private const int GRACE_HOURS = 6;

    /** @return array{url: string, expires_at: string} */
    public function create(User $user, Ride $ride): array
    {
        $activity = $this->activityFor($user, $ride);
        if ($activity->status !== ActivityStatus::Published || $activity->ends_at->copy()->addHours(self::GRACE_HOURS)->lte(now())) {
            throw ApiException::conflict('You can share upcoming or ongoing rides only.', 'RIDE_NOT_ACTIVE');
        }

        $token = Str::random(40);
        $expires = $activity->ends_at->copy()->addHours(self::GRACE_HOURS);
        TripShare::query()->updateOrCreate(
            ['ride_id' => $ride->id, 'user_id' => $user->id],
            ['token_hash' => TripShare::hashToken($token), 'expires_at' => $expires, 'revoked_at' => null],
        );

        return ['url' => url('/trip/'.$token), 'expires_at' => $expires->toIso8601ZuluString()];
    }

    public function revoke(User $user, Ride $ride): void
    {
        TripShare::query()->where('ride_id', $ride->id)->where('user_id', $user->id)->update(['revoked_at' => now()]);
    }

    /** @return array<string, mixed>|null null when the link is unknown, revoked or expired */
    public function view(string $token): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }
        $share = TripShare::query()->where('token_hash', TripShare::hashToken($token))->whereNull('revoked_at')
            ->where('expires_at', '>', now())->first();
        if ($share === null) {
            return null;
        }
        $ride = Ride::query()->find($share->ride_id);
        $activity = $ride ? Activity::query()->with('host')->find($ride->activity_id) : null;
        $sharer = User::query()->find($share->user_id);
        if ($ride === null || $activity === null || $sharer === null) {
            return null;
        }

        $stops = RideStop::query()->where('ride_id', $ride->id)->with('location')->orderBy('position')->get();
        $isDriver = (int) $activity->host_user_id === (int) $sharer->id;
        $booking = $isDriver ? null : RideReservation::query()->where('ride_id', $ride->id)->where('passenger_user_id', $sharer->id)
            ->where('status', ReservationStatus::Confirmed->value)->first();
        $updates = RideStatusUpdate::query()->where('ride_id', $ride->id)->with(['user', 'stop.location'])->orderByDesc('id')->limit(10)->get();
        $driverUpdates = $updates->where('user_id', $activity->host_user_id);
        $lastLate = $driverUpdates->firstWhere('status', 'late');

        return [
            'title' => $activity->title,
            'status' => $activity->status->value,
            'sharer' => ['name' => $this->name($sharer), 'role' => $isDriver ? 'driver' : 'passenger'],
            'driver' => ['name' => $this->name($activity->host)],
            'car' => array_filter([
                'type' => $ride->vehicle_type->value,
                'model' => $ride->vehicle_model,
                'colour' => $ride->vehicle_colour,
                'plate_suffix' => $ride->plate_suffix,
            ], static fn ($v) => $v !== null),
            'stops' => $stops->map(fn (RideStop $s): array => [
                'name' => $s->location?->name,
                'district' => $s->location?->district,
                'estimated_at' => $s->estimated_at->toIso8601ZuluString(),
                'is_pickup' => $booking && (int) $booking->pickup_ride_stop_id === (int) $s->id,
                'is_dropoff' => $booking && (int) $booking->dropoff_ride_stop_id === (int) $s->id,
            ])->all(),
            'delay_minutes' => $driverUpdates->contains('status', 'finished') ? 0 : (int) ($lastLate?->delay_minutes ?? 0),
            'finished' => $driverUpdates->contains('status', 'finished'),
            'updates' => $updates->map(fn (RideStatusUpdate $u): array => [
                'text' => $this->describe($u, (int) $u->user_id === (int) $activity->host_user_id),
                'created_at' => $u->created_at?->toIso8601ZuluString(),
            ])->all(),
            'expires_at' => $share->expires_at->toIso8601ZuluString(),
        ];
    }

    private function activityFor(User $user, Ride $ride): Activity
    {
        $activity = Activity::query()->findOrFail($ride->activity_id);
        $member = (int) $activity->host_user_id === (int) $user->id || ActivityMember::query()->where('activity_id', $activity->id)
            ->where('user_id', $user->id)->where('status', MemberStatus::Active->value)->exists();
        if (! $member) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }

        return $activity;
    }

    private function describe(RideStatusUpdate $u, bool $byDriver): string
    {
        $who = $byDriver ? 'Driver' : $this->name($u->user);
        $place = $u->stop?->location?->name;

        return match ($u->status) {
            'leaving' => "{$who} left",
            'late' => "{$who} running about {$u->delay_minutes} min late",
            'at_stop' => "{$who} reached ".($place ?? 'a stop'),
            'finished' => 'Trip finished',
            'here' => "{$who} waiting at ".($place ?? 'the pickup'),
            default => "{$who} sent an update",
        };
    }

    private function name(?User $user): string
    {
        return $user ? trim($user->first_name.' '.mb_substr((string) $user->last_name, 0, 1).'.') : 'Someone';
    }
}
