<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\DTOs\Ride\RideData;
use App\DTOs\Ride\RideStopData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\Ride\RideSeries;
use App\Models\User\User;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Activity\ActivityService;
use App\Services\Social\UserEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Repeating rides ("weekdays at 08:30, Koteshwor → Ratna Park").
 *
 * The series stores a template: the route as minute offsets from departure,
 * the local departure time and the weekdays. Dated rides are generated up to
 * HORIZON_DAYS ahead — on creation and then by the scheduler — each through
 * the normal RideService::create + ActivityService::publish path, so every
 * ride rule (free only, ordered stops, active places, verified host) applies
 * to every occurrence. Times are local wall-clock times, so a 08:30 commute
 * stays 08:30.
 */
final class RideSeriesService
{
    public const int HORIZON_DAYS = 14;

    public const int MAX_SPAN_DAYS = 90;

    public const int MAX_ACTIVE_PER_HOST = 5;

    public function __construct(
        private readonly RideService $rides,
        private readonly ActivityService $activities,
        private readonly ActivityLifecycleService $lifecycle,
    ) {}

    /**
     * @param  list<int>  $weekdays  ISO weekdays
     * @return array{series: RideSeries, created: int}
     */
    public function create(User $host, RideData $data, array $weekdays, string $until): array
    {
        $tz = (string) config('app.display_timezone', 'Asia/Kathmandu');
        $stops = (array) $data->stops;
        if (count($stops) < 2) {
            throw ApiException::invalid('stops', 'A ride needs 2 to 10 stops.');
        }
        $first = $stops[0]->estimatedAt->setTimezone($tz);
        $startsOn = $first->startOfDay();
        $endsOn = CarbonImmutable::parse($until, $tz)->startOfDay();
        if ($endsOn->lt($startsOn)) {
            throw ApiException::invalid('repeat.until', 'The last date must be on or after the first ride.');
        }
        if ($endsOn->gt($startsOn->addDays(self::MAX_SPAN_DAYS))) {
            throw ApiException::invalid('repeat.until', 'A repeating ride can run for up to '.self::MAX_SPAN_DAYS.' days. Renew it later.');
        }
        if (RideSeries::query()->where('host_user_id', $host->id)->where('status', 'active')->count() >= self::MAX_ACTIVE_PER_HOST) {
            throw ApiException::conflict('You can have up to '.self::MAX_ACTIVE_PER_HOST.' repeating rides. Stop one first.', 'SERIES_LIMIT');
        }

        $series = RideSeries::query()->create([
            'host_user_id' => $host->id,
            'activity_category_id' => $data->categoryId,
            'title' => (string) $data->title,
            'description' => (string) $data->description,
            'vehicle_type' => (string) $data->vehicleType,
            'passenger_seats' => (int) $data->passengerSeats,
            'notes' => $data->notes,
            'options' => $data->options,
            'stops' => array_map(static fn (RideStopData $s): array => [
                'location_id' => $s->locationId,
                'offset_min' => (int) round(($s->estimatedAt->getTimestamp() - $stops[0]->estimatedAt->getTimestamp()) / 60),
            ], $stops),
            'depart_time' => $first->format('H:i:s'),
            'timezone' => $tz,
            'weekdays' => RideSeries::maskFor($weekdays),
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'status' => 'active',
        ]);

        return ['series' => $series, 'created' => $this->generate($series)];
    }

    /** Publishes the missing occurrences up to the horizon. @return int rides created */
    public function generate(RideSeries $series): int
    {
        if ($series->status !== 'active') {
            return 0;
        }
        $host = User::query()->find($series->host_user_id);
        if ($host === null || ! UserEligibility::canParticipate($host)) {
            return 0; // keep the series; it resumes once the host is eligible again
        }

        // Plain Y-m-d strings in the series' timezone: no UTC/local day shifts.
        $tz = $series->timezone;
        $today = CarbonImmutable::now($tz)->toDateString();
        $from = max(array_filter([$series->starts_on->toDateString(), $series->generated_until?->addDay()->toDateString(), $today]));
        $to = min($series->ends_on->toDateString(), CarbonImmutable::now($tz)->addDays(self::HORIZON_DAYS)->toDateString());
        if ($from > $to) {
            $this->finishIfPast($series, $today);

            return 0;
        }

        $existing = Activity::query()->where('ride_series_id', $series->id)->pluck('starts_at')
            ->map(fn ($at) => CarbonImmutable::parse($at)->setTimezone($tz)->toDateString())->flip();
        $created = 0;

        for ($day = CarbonImmutable::parse($from, $tz); $day->toDateString() <= $to; $day = $day->addDay()) {
            if (($series->weekdays & (1 << ($day->dayOfWeekIso - 1))) === 0 || $existing->has($day->toDateString())) {
                continue;
            }
            $depart = CarbonImmutable::parse($day->toDateString().' '.$series->depart_time, $tz);
            if ($depart->lte(now()->addMinutes(15))) {
                continue; // too close to departure for anyone to book
            }
            try {
                DB::transaction(function () use ($series, $host, $depart): void {
                    $ride = $this->rides->create($host, $this->occurrence($series, $depart));
                    $activity = Activity::query()->findOrFail($ride->activity_id);
                    $activity->forceFill(['ride_series_id' => $series->id])->save();
                    $this->activities->publish($host, $activity);
                });
                $created++;
            } catch (ApiException $e) {
                // e.g. a stop was deactivated: skip this date, keep the series.
                Log::info('ride_series.occurrence_skipped', ['series_id' => $series->id, 'date' => $day->toDateString(), 'code' => $e->errorCode]);
            }
        }

        $series->forceFill(['generated_until' => $to])->save();
        $this->finishIfPast($series, $today);

        return $created;
    }

    /**
     * Stops repeating. Future rides nobody has asked to join are cancelled;
     * rides with passengers or pending requests stay for the driver to handle.
     *
     * @return array{cancelled: int, kept: int}
     */
    public function stop(User $host, RideSeries $series): array
    {
        if ((int) $series->host_user_id !== (int) $host->id) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }
        $series->forceFill(['status' => 'stopped'])->save();

        $cancelled = $kept = 0;
        $future = Activity::query()->where('ride_series_id', $series->id)
            ->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())->get();
        foreach ($future as $activity) {
            $hasPeople = JoinRequest::query()->where('activity_id', $activity->id)
                ->whereIn('status', [JoinRequestStatus::Pending->value, JoinRequestStatus::Accepted->value])->exists();
            if ($hasPeople) {
                $kept++;

                continue;
            }
            $this->lifecycle->cancel($host, $activity, 'The driver stopped this repeating ride.');
            $cancelled++;
        }

        return ['cancelled' => $cancelled, 'kept' => $kept];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function list(User $host): Collection
    {
        $series = RideSeries::query()->where('host_user_id', $host->id)->where('status', 'active')->latest('id')->get();
        $upcoming = Activity::query()->whereIn('ride_series_id', $series->pluck('id'))
            ->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())
            ->orderBy('starts_at')->get(['id', 'ride_series_id', 'starts_at'])->groupBy('ride_series_id');
        $names = DB::table('locations')->whereIn('id', $series->flatMap(fn (RideSeries $s) => array_column($s->stops, 'location_id'))->unique()->all())->pluck('name', 'id');

        return $series->map(fn (RideSeries $s): array => [
            'id' => $s->id,
            'title' => $s->title,
            'route' => array_map(fn (array $stop) => $names[$stop['location_id']] ?? '?', $s->stops),
            'depart_time' => substr((string) $s->depart_time, 0, 5),
            'weekdays' => $s->weekdayList(),
            'starts_on' => $s->starts_on->toDateString(),
            'ends_on' => $s->ends_on->toDateString(),
            'upcoming_count' => count($upcoming->get($s->id) ?? []),
            'next_starts_at' => ($upcoming->get($s->id)?->first()?->starts_at)?->toIso8601ZuluString(),
        ]);
    }

    private function occurrence(RideSeries $series, CarbonImmutable $depart): RideData
    {
        return new RideData(
            title: $series->title,
            description: $series->description,
            vehicleType: $series->vehicle_type,
            passengerSeats: $series->passenger_seats,
            notes: $series->notes,
            notesPresent: true,
            categoryId: $series->activity_category_id,
            stops: array_map(static fn (array $s): RideStopData => new RideStopData((int) $s['location_id'], $depart->addMinutes((int) $s['offset_min'])->utc()), $series->stops),
            options: (array) $series->options,
        );
    }

    private function finishIfPast(RideSeries $series, string $today): void
    {
        if ($series->ends_on->toDateString() < $today) {
            $series->forceFill(['status' => 'ended'])->save();
        }
    }
}
