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
            $data['users'] = [
                'total' => User::query()->count(),
                'active' => User::query()->where('is_active', true)->count(),
                'suspended' => User::query()->where('is_active', false)->count(),
                'unverified' => User::query()->whereNull('email_verified_at')->count(),
                'new_last_7_days' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            ];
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
