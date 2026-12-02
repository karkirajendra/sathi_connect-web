<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Safety;

use App\Http\Controllers\Controller;
use App\Http\Requests\Safety\ReportRequest;
use App\Http\Requests\Safety\ReviewRequest;
use App\Http\Resources\Safety\OwnReportResource;
use App\Http\Resources\Safety\ReviewResource;
use App\Models\Activity\Activity;
use App\Services\Safety\ReportService;
use App\Services\Safety\ReviewService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SafetyController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReviewService $reviews,
    ) {}

    public function report(ReportRequest $request): JsonResponse
    {
        return (new OwnReportResource($this->reports->create($request->user(), $request->toDto())))->response()->setStatusCode(201);
    }

    public function myReports(Request $request): AnonymousResourceCollection
    {
        return OwnReportResource::collection($this->reports->mine($request->user(), Pagination::perPage($request)));
    }

    public function showReport(Request $request, int $report): OwnReportResource
    {
        return new OwnReportResource($this->reports->showOwn($request->user(), $report));
    }

    public function review(ReviewRequest $request, Activity $activity): JsonResponse
    {
        $review = $this->reviews->create($request->user(), $activity, (int) $request->validated('reviewee_user_id'),
            (int) $request->validated('rating'), $request->validated('comment'));

        return (new ReviewResource($review->load(['reviewer', 'activity.category'])))->response()->setStatusCode(201);
    }

    public function personReviews(Request $request, int $user): AnonymousResourceCollection
    {
        return ReviewResource::collection($this->reviews->forPerson($request->user(), $user, Pagination::perPage($request)));
    }
}
