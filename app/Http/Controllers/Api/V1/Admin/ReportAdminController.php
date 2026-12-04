<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Safety\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerationReasonRequest;
use App\Http\Requests\Admin\ResolveReportRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\Safety\ModerationAction;
use App\Models\Safety\Review;
use App\Services\Admin\ReportCaseService;
use App\Services\Admin\ReviewModerationService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportAdminController extends Controller
{
    public function __construct(
        private readonly ReportCaseService $cases,
        private readonly ReviewModerationService $reviews,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', 'in:open,investigating,resolved,dismissed'], 'mine' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]] + Sorting::rules(ReportCaseService::SORTS));

        return response()->json(V::page($this->cases->list($request->user(), $f['status'] ?? null, isset($f['mine']) ? (bool) $f['mine'] : null, Pagination::perPage($request), $f),
            fn ($r) => V::report($r)));
    }

    public function show(Request $request, int $report): JsonResponse
    {
        return response()->json(['data' => V::report($this->cases->find($request->user(), $report), detail: true)]);
    }

    public function assign(Request $request, int $report): JsonResponse
    {
        $assignee = (int) $request->validate(['admin_user_id' => ['required', 'integer']])['admin_user_id'];

        return response()->json(['data' => V::report($this->cases->assign($request->user(), $this->cases->find($request->user(), $report), $assignee))]);
    }

    public function startReview(Request $request, int $report): JsonResponse
    {
        return response()->json(['data' => V::report($this->cases->startReview($request->user(), $this->cases->find($request->user(), $report)))]);
    }

    public function evidence(Request $request, int $report): JsonResponse
    {
        return response()->json(['data' => $this->cases->evidence($request->user(), $this->cases->find($request->user(), $report))]);
    }

    public function resolve(ResolveReportRequest $request, int $report): JsonResponse
    {
        return response()->json(['data' => V::report($this->cases->resolve($request->user(), $this->cases->find($request->user(), $report),
            $request->validated('reason'), $request->validated('outcome')))]);
    }

    public function dismiss(ResolveReportRequest $request, int $report): JsonResponse
    {
        return response()->json(['data' => V::report($this->cases->dismiss($request->user(), $this->cases->find($request->user(), $report),
            $request->validated('reason'), $request->validated('outcome')))]);
    }

    public function reviewIndex(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', 'in:visible,hidden'], 'reviewee_user_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]] + Sorting::rules(['id', 'created_at', 'rating', 'status']));
        $people = fn ($q) => $q->withTrashed()->select(['id', 'username', 'first_name', 'last_name', 'image']);
        $page = Review::query()->with(['reviewer' => $people, 'reviewee' => $people, 'activity' => fn ($q) => $q->withTrashed()->select(['id', 'title'])])
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['reviewee_user_id'] ?? null, fn ($q, $id) => $q->where('reviewee_user_id', $id))
            ->tap(fn ($q) => Sorting::apply($q, $f, ['id', 'created_at', 'rating', 'status'], 'id'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        return response()->json(V::page($page, fn (Review $r) => V::review($r)));
    }

    public function hideReview(ModerationReasonRequest $request, Review $review): JsonResponse
    {
        return response()->json(['data' => V::review($this->reviews->setVisibility($request->user(), $review, ReviewStatus::Hidden, $request->reason(), $request->report()))]);
    }

    public function restoreReview(ModerationReasonRequest $request, Review $review): JsonResponse
    {
        return response()->json(['data' => V::review($this->reviews->setVisibility($request->user(), $review, ReviewStatus::Visible, $request->reason(), $request->report()))]);
    }

    public function moderationActions(Request $request): JsonResponse
    {
        $f = $request->validate(['action' => ['nullable', 'string', 'max:40'], 'admin_user_id' => ['nullable', 'integer'],
            'target_user_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]] + Sorting::rules(['id', 'occurred_at', 'action']));
        $page = ModerationAction::query()->with('admin')
            ->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($f['admin_user_id'] ?? null, fn ($q, $id) => $q->where('admin_user_id', $id))
            ->when($f['target_user_id'] ?? null, fn ($q, $id) => $q->where('target_user_id', $id))
            ->tap(fn ($q) => Sorting::apply($q, $f, ['id', 'occurred_at', 'action'], 'id'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        return response()->json(V::page($page, fn (ModerationAction $m) => V::moderationAction($m)));
    }
}
