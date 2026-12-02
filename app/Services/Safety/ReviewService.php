<?php

declare(strict_types=1);

namespace App\Services\Safety;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Safety\ReviewStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Safety\Review;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Services\Social\PeopleDiscoveryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;

/**
 * Participant feedback (blueprint §8): only between people who were BOTH
 * active members when a completed activity ended; one review per
 * (activity, reviewer, reviewee). Reviews are never a safety or trust signal
 * and never affect eligibility or matching.
 */
final class ReviewService
{
    public function __construct(
        private readonly PeopleDiscoveryService $people,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $reviewer, Activity $activity, int $revieweeId, int $rating, ?string $comment): Review
    {
        if ($activity->status !== ActivityStatus::Completed) {
            throw ApiException::conflict('Reviews open after the host marks the activity completed.', 'ACTIVITY_NOT_COMPLETED');
        }
        if ($revieweeId === (int) $reviewer->id) {
            throw ApiException::invalid('reviewee_user_id', 'You cannot review yourself.');
        }

        $participants = ActivityMember::query()->where('activity_id', $activity->id)
            ->where('status', MemberStatus::Active->value)->whereIn('user_id', [$reviewer->id, $revieweeId])->count();
        if ($participants !== 2) {
            throw ApiException::forbidden('Only people who took part together can review each other.', 'NOT_PARTICIPANTS');
        }

        try {
            $review = new Review;
            $review->forceFill([
                'activity_id' => $activity->id, 'reviewer_user_id' => $reviewer->id, 'reviewee_user_id' => $revieweeId,
                'rating' => $rating, 'comment' => $comment !== null ? trim($comment) : null, 'status' => ReviewStatus::Visible,
            ])->save();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                throw ApiException::conflict('You already reviewed this person for this activity.', 'REVIEW_EXISTS');
            }
            throw $e;
        }

        $this->audit->record('review.created', $reviewer, $review);

        return $review;
    }

    /** Visible reviews of a person whose profile the viewer may see (404 otherwise). */
    public function forPerson(User $viewer, int $userId, int $perPage): LengthAwarePaginator
    {
        $this->people->show($viewer, $userId);

        return Review::query()->where('reviewee_user_id', $userId)->where('status', ReviewStatus::Visible->value)
            ->with(['reviewer', 'activity.category'])->orderByDesc('id')->paginate($perPage);
    }
}
