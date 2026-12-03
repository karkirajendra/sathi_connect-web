<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Safety\ReportStatus;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Chat\Message;
use App\Models\Rbac\Role;
use App\Models\Safety\Report;
use App\Notifications\Safety\ReportStatusNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Tx;
use App\Support\Http\Sorting;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report case workflow (blueprint §22): open → investigating → resolved, or
 * open/investigating → dismissed. Super-admins and admin managers see every
 * case; other report handlers see unassigned cases and their own. Evidence
 * is minimal, contextual and every read is audited. There is no general chat
 * browsing anywhere in the admin API.
 */
final class ReportCaseService
{
    private const int MESSAGE_CONTEXT = 5;

    public function __construct(private readonly AuditLogger $audit) {}

    public const array SORTS = ['created_at', 'status', 'reason', 'id'];

    /** @param array<string, mixed> $sort validated sort/direction; default: open first, oldest first */
    public function list(AdminUser $admin, ?string $status, ?bool $mine, int $perPage, array $sort = []): LengthAwarePaginator
    {
        return $this->scoped($admin)
            ->when($status, fn ($q, string $s) => $q->where('status', $s))
            ->when($mine, fn ($q) => $q->where('assigned_admin_user_id', $admin->id))
            ->with(['assignedAdmin', 'reporter', 'reportedUser'])
            ->when(isset($sort['sort']),
                fn ($q) => Sorting::apply($q, $sort, self::SORTS, 'created_at', 'asc'),
                fn ($q) => $q->orderByRaw("status = 'open' desc")->orderBy('created_at')->orderBy('id'))
            ->paginate($perPage)->withQueryString();
    }

    public function find(AdminUser $admin, int $id): Report
    {
        return $this->scoped($admin)->with(['assignedAdmin', 'reporter', 'reportedUser', 'activity', 'moderationActions.admin'])->find($id)
            ?? throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
    }

    public function assign(AdminUser $admin, Report $report, int $assigneeId): Report
    {
        return Tx::run(function () use ($admin, $report, $assigneeId): Report {
            $report = Report::query()->lockForUpdate()->findOrFail($report->id);
            $this->assertOpenCase($report);

            $assignee = AdminUser::query()->where('is_active', true)->find($assigneeId);
            if ($assignee === null || ! $assignee->hasPermission(AdminPermissions::REPORTS_MANAGE)) {
                throw ApiException::invalid('admin_user_id', 'Choose an active staff member who handles reports.');
            }
            if (! $this->seesAll($admin) && $assignee->id !== $admin->id) {
                throw ApiException::forbidden('You can only assign cases to yourself.');
            }

            $report->forceFill(['assigned_admin_user_id' => $assignee->id])->save();
            $this->audit->record('report.assigned', $admin, $report, ['assignee_id' => $assignee->id]);

            return $report;
        });
    }

    public function startReview(AdminUser $admin, Report $report): Report
    {
        return $this->transition($admin, $report, [ReportStatus::Open], ReportStatus::Investigating, null, null);
    }

    public function resolve(AdminUser $admin, Report $report, string $reason, string $outcome): Report
    {
        return $this->transition($admin, $report, [ReportStatus::Investigating], ReportStatus::Resolved, $reason, $outcome);
    }

    public function dismiss(AdminUser $admin, Report $report, string $reason, string $outcome): Report
    {
        return $this->transition($admin, $report, [ReportStatus::Open, ReportStatus::Investigating], ReportStatus::Dismissed, $reason, $outcome);
    }

    /**
     * Minimal contextual evidence for an authorised case reviewer; each read
     * is audited with the admin identity.
     *
     * @return array<string, mixed>
     */
    public function evidence(AdminUser $admin, Report $report): array
    {
        $this->audit->record('report.evidence.viewed', $admin, $report);

        if ($report->message_id !== null) {
            $message = Message::withTrashed()->with('sender')->findOrFail($report->message_id);
            $around = fn (string $op, string $dir) => Message::withTrashed()->with('sender')
                ->where('conversation_id', $message->conversation_id)->where('id', $op, $message->id)
                ->orderBy('id', $dir)->limit(self::MESSAGE_CONTEXT)->get();
            $context = $around('<', 'desc')->reverse()->concat([$message])->concat($around('>', 'asc'));

            return [
                'type' => 'message',
                'conversation_kind' => $message->conversation()->value('kind')?->value ?? null,
                'reported_message_id' => $message->id,
                'messages' => $context->values()->map(fn (Message $m) => [
                    'id' => $m->id,
                    'sender' => ['id' => $m->sender_user_id, 'username' => $m->sender?->username],
                    'body' => $m->getAttribute('body'),
                    'deleted_by_sender' => $m->deleted_at !== null,
                    'created_at' => $m->created_at->toIso8601ZuluString(),
                ])->all(),
            ];
        }

        if ($report->activity_id !== null) {
            $activity = $report->activity()->with(['host', 'category', 'meetingLocation'])->withCount('activeMembers')->firstOrFail();

            return ['type' => 'activity', 'activity' => [
                'id' => $activity->id, 'title' => $activity->title, 'description' => $activity->description,
                'category' => $activity->category->slug, 'status' => $activity->status->value,
                'host' => ['id' => $activity->host->id, 'username' => $activity->host->username],
                'meeting_location' => $activity->meetingLocation->name, 'starts_at' => $activity->starts_at->toIso8601ZuluString(),
                'active_members' => $activity->active_members_count,
            ]];
        }

        $user = $report->reportedUser()->withTrashed()->withCount(['hostedActivities', 'reviewsReceived'])->firstOrFail();

        return ['type' => 'user', 'user' => [
            'id' => $user->id, 'username' => $user->username, 'display_name' => $user->full_name,
            'is_active' => $user->is_active, 'closed' => $user->trashed(), 'member_since' => $user->created_at->toIso8601ZuluString(),
            'hosted_activities' => $user->hosted_activities_count, 'reviews_received' => $user->reviews_received_count,
            'prior_reports' => Report::query()->where('reported_user_id', $user->id)->where('id', '<>', $report->id)->count(),
        ]];
    }

    public function seesAll(AdminUser $admin): bool
    {
        return $admin->isSuperAdmin() || $admin->hasRole(Role::ADMIN_MANAGER);
    }

    /** @param list<ReportStatus> $from */
    private function transition(AdminUser $admin, Report $report, array $from, ReportStatus $to, ?string $reason, ?string $outcome): Report
    {
        $updated = Tx::run(function () use ($admin, $report, $from, $to, $reason, $outcome): Report {
            $report = Report::query()->lockForUpdate()->findOrFail($report->id);
            if (! in_array($report->status, $from, true)) {
                throw ApiException::conflict("This case is {$report->status->value}.", 'REPORT_STATE_CONFLICT');
            }
            if (! $this->seesAll($admin) && (int) $report->assigned_admin_user_id !== (int) $admin->id) {
                throw ApiException::forbidden('Assign this case to yourself first.');
            }

            $report->forceFill(array_filter([
                'status' => $to,
                'assigned_admin_user_id' => $report->assigned_admin_user_id ?? $admin->id,
                'resolution_outcome' => $outcome,
                'resolved_at' => in_array($to, [ReportStatus::Resolved, ReportStatus::Dismissed], true) ? now() : null,
            ], static fn ($v) => $v !== null))->save();
            $this->audit->record('report.'.$to->value, $admin, $report, array_filter(['reason' => $reason]));

            return $report;
        });

        $updated->reporter()->first()?->notify(new ReportStatusNotification((int) $updated->id, $to->value));

        return $updated;
    }

    private function assertOpenCase(Report $report): void
    {
        if (! in_array($report->status, [ReportStatus::Open, ReportStatus::Investigating], true)) {
            throw ApiException::conflict("This case is {$report->status->value}.", 'REPORT_STATE_CONFLICT');
        }
    }

    private function scoped(AdminUser $admin): Builder
    {
        return Report::query()->when(! $this->seesAll($admin), fn ($q) => $q->where(fn ($w) => $w
            ->whereNull('assigned_admin_user_id')->orWhere('assigned_admin_user_id', $admin->id)));
    }
}
