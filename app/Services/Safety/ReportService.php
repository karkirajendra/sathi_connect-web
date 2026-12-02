<?php

declare(strict_types=1);

namespace App\Services\Safety;

use App\DTOs\Safety\ReportData;
use App\Enums\Safety\ReportStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;
use App\Models\Chat\Message;
use App\Models\Safety\Report;
use App\Models\User\User;
use App\Services\Activity\ActivityQueryService;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

/**
 * User-side reporting (blueprint §22.1). A report has exactly one target and
 * the reporter must be able to see it at report time: a message can be
 * reported only by a member who received it (never by guessing IDs). Reports
 * are private: the reported user never learns who reported or why.
 */
final class ReportService
{
    public function __construct(
        private readonly ActivityQueryService $activities,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $reporter, ReportData $data): Report
    {
        if ($data->reportedUserId !== null) {
            if ($data->reportedUserId === (int) $reporter->id) {
                throw ApiException::invalid('reported_user_id', 'You cannot report yourself.');
            }
            User::withTrashed()->find($data->reportedUserId) ?? throw $this->notFound();
        }

        if ($data->activityId !== null) {
            $activity = Activity::query()->find($data->activityId);
            if ($activity === null || ! $this->activities->canView($reporter, $activity)) {
                throw $this->notFound();
            }
        }

        if ($data->messageId !== null) {
            $message = Message::withTrashed()->find($data->messageId) ?? throw $this->notFound();
            $member = ConversationMember::query()->where('conversation_id', $message->conversation_id)->where('user_id', $reporter->id)->first();
            $received = $member !== null
                && (int) $message->sender_user_id !== (int) $reporter->id
                && $message->created_at->gte($member->joined_at)
                && ($member->left_at === null || $message->created_at->lte($member->left_at));
            if (! $received || Conversation::query()->whereKey($message->conversation_id)->doesntExist()) {
                throw $this->notFound();
            }
        }

        $report = new Report;
        $report->forceFill([
            'reporter_user_id' => $reporter->id,
            'reported_user_id' => $data->reportedUserId,
            'activity_id' => $data->activityId,
            'message_id' => $data->messageId,
            'reason_code' => $data->reason,
            'details' => $data->details,
            'status' => ReportStatus::Open,
        ])->save();

        $this->audit->record('report.created', $reporter, $report, ['reason' => $data->reason->value]);

        return $report;
    }

    /** @return LengthAwarePaginator<int, Report> */
    public function mine(User $reporter, int $perPage): LengthAwarePaginator
    {
        return Report::query()->where('reporter_user_id', $reporter->id)->orderByDesc('id')->paginate($perPage);
    }

    public function showOwn(User $reporter, int $reportId): Report
    {
        return Report::query()->where('reporter_user_id', $reporter->id)->find($reportId) ?? throw $this->notFound();
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}
