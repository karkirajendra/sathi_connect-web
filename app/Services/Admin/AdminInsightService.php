<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Ride\ReservationStatus;
use App\Enums\Safety\ReportStatus;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Audit\AuditLog;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Safety\Report;
use App\Models\User\User;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Support\Facades\DB;

/**
 * Admin dashboard and analytics (blueprint §22.2): real aggregates only,
 * scoped by permission, no personal details or private message content.
 */
final class AdminInsightService
{
    /** @return array<string, mixed> */
    public function dashboard(AdminUser $admin): array
    {
        $data = [];

        if ($admin->hasPermission(AdminPermissions::USERS_VIEW)) {
            // One aggregate pass over members (soft-deleted accounts excluded).
            $now = now();
            $u = User::query()->toBase()->selectRaw(
                'COUNT(*) AS total,
                 COALESCE(SUM(is_active = 1), 0) AS active,
                 COALESCE(SUM(is_active = 0), 0) AS suspended,
                 COALESCE(SUM(email_verified_at IS NULL), 0) AS unverified,
                 COALESCE(SUM(created_at >= ?), 0) AS new_last_7_days,
                 COALESCE(SUM(identity_verified_at IS NOT NULL), 0) AS identity_verified,
                 COALESCE(SUM(last_seen_at >= ?), 0) AS active_last_24h,
                 COALESCE(SUM(password_must_change = 1), 0) AS must_change_password',
                [$now->copy()->subDays(7), $now->copy()->subDay()],
            )->first();
            $data['users'] = array_map('intval', (array) $u) + [
                'identity_pending' => DB::table('identity_verifications')->where('status', 'pending')->distinct()->count('user_id'),
            ];

            // Features members use day to day (counts only, never content), in one round trip.
            $parts = [
                'plans_next_7_days' => DB::table('activities')->whereNull('deleted_at')->where('status', ActivityStatus::Published->value)
                    ->whereBetween('starts_at', [$now, $now->copy()->addDays(7)]),
                'active_ride_series' => DB::table('ride_series')->where('status', 'active'),
                'trip_updates_24h' => DB::table('ride_status_updates')->where('created_at', '>=', $now->copy()->subDay()),
                'live_trip_shares' => DB::table('trip_shares')->whereNull('revoked_at')->where('expires_at', '>', $now),
                'open_polls' => DB::table('activity_polls')->whereNull('closed_at'),
                'photos_30d' => DB::table('activity_photos')->where('created_at', '>=', $now->copy()->subDays(30)),
                'waitlisted' => DB::table('activity_waitlist')->whereNull('notified_at'),
                'saved_ride_alerts' => DB::table('ride_alerts'),
                'push_devices' => DB::table('push_subscriptions'),
                'digest_subscribers' => DB::table('notification_preferences')->where('weekly_digest', true),
                'messages_24h' => DB::table('messages')->where('created_at', '>=', $now->copy()->subDay()),
            ];
            $select = DB::query();
            foreach ($parts as $key => $q) {
                $select->selectSub($q->selectRaw('COUNT(*)'), $key);
            }
            $data['engagement'] = array_map('intval', (array) $select->first());
        }
        if ($admin->hasPermission(AdminPermissions::ACTIVITIES_MODERATE)) {
            $data['activities'] = [
                'published_upcoming' => Activity::query()->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())->count(),
                'drafts' => Activity::query()->where('status', ActivityStatus::Draft->value)->count(),
                'completed' => Activity::query()->where('status', ActivityStatus::Completed->value)->count(),
                'cancelled' => Activity::query()->where('status', ActivityStatus::Cancelled->value)->count(),
            ];
        }
        if ($admin->hasPermission(AdminPermissions::REPORTS_MANAGE)) {
            $data['reports'] = [
                'open' => Report::query()->where('status', ReportStatus::Open->value)->count(),
                'investigating' => Report::query()->where('status', ReportStatus::Investigating->value)->count(),
                'assigned_to_me' => Report::query()->where('assigned_admin_user_id', $admin->id)
                    ->whereIn('status', [ReportStatus::Open->value, ReportStatus::Investigating->value])->count(),
            ];
        }
        if ($admin->hasPermission(AdminPermissions::AUDIT_VIEW)) {
            $data['recent_audit'] = AuditLog::query()->orderByDesc('id')->limit(10)->get()->map(fn (AuditLog $l) => [
                'action' => $l->action,
                'actor_type' => $l->actor_admin_user_id ? 'admin' : ($l->actor_user_id ? 'user' : 'system'),
                'occurred_at' => $l->occurred_at->toIso8601ZuluString(),
            ])->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function analytics(): array
    {
        $byKind = Activity::query()->join('activity_categories as c', 'c.id', '=', 'activities.activity_category_id')
            ->selectRaw('c.kind, activities.status, count(*) as total')->groupBy('c.kind', 'activities.status')->toBase()->get()
            ->groupBy('kind')->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n));

        $publishedRides = Ride::query()->whereHas('activity', fn ($a) => $a->where('status', ActivityStatus::Published->value));
        $seats = (int) (clone $publishedRides)->sum('passenger_seats');
        $confirmed = RideReservation::query()->where('status', ReservationStatus::Confirmed->value)
            ->whereIn('ride_id', (clone $publishedRides)->select('id'))->count();

        $weekly = User::query()->where('created_at', '>=', now()->subWeeks(8)->startOfWeek())
            ->selectRaw("DATE_FORMAT(created_at, '%x-W%v') as week, count(*) as total")->groupBy('week')->orderBy('week')
            ->pluck('total', 'week')->map(fn ($n) => (int) $n);

        return [
            'activities_by_kind_and_status' => $byKind,
            'ride_occupancy' => [
                'published_rides' => (clone $publishedRides)->count(),
                'seats_offered' => $seats,
                'seats_confirmed' => $confirmed,
                'occupancy_rate' => $seats > 0 ? round($confirmed / $seats, 3) : null,
            ],
            'join_requests_by_status' => DB::table('join_requests')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            'reports_by_status' => DB::table('reports')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            'new_users_per_week' => $weekly,
            'generated_at' => now()->toIso8601ZuluString(),
        ];
    }
}
