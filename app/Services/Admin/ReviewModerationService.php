<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Safety\ModerationActionType;
use App\Enums\Safety\ReviewStatus;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Support\Database\Tx;

final class ReviewModerationService
{
    public function __construct(private readonly ModerationRecorder $recorder) {}

    public function setVisibility(AdminUser $admin, Review $review, ReviewStatus $to, string $reason, ?Report $report): Review
    {
        return Tx::run(function () use ($admin, $review, $to, $reason, $report): Review {
            $review = Review::query()->lockForUpdate()->findOrFail($review->id);
            if ($review->status === $to) {
                throw ApiException::conflict("This review is already {$to->value}.", 'REVIEW_STATE_CONFLICT');
            }

            $previous = $review->status->value;
            $review->forceFill(['status' => $to, 'moderated_by_admin_user_id' => $admin->id])->save();
            $this->recorder->record($admin, $to === ReviewStatus::Hidden ? ModerationActionType::ReviewHidden : ModerationActionType::ReviewRestored,
                $review, $reason, $previous, $to->value, $report);

            return $review;
        });
    }
}
