<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Identity\IdentityStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Http\Resources\Identity\IdentityVerificationView;
use App\Models\Identity\IdentityVerification;
use App\Services\Identity\IdentityVerificationService;
use App\Support\Http\Pagination;
use App\Support\Http\PrivateFileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Staff review queue (`identity.review`). Every detail/document read is audited by the service. */
final class IdentityAdminController extends Controller
{
    public function __construct(private readonly IdentityVerificationService $identity) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(IdentityStatus::class)],
            'q' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', Rule::in(IdentityVerificationService::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ]);

        $page = $this->identity->paginate($filters, Pagination::perPage($request));

        return response()->json(V::page($page, fn (IdentityVerification $v) => IdentityVerificationView::forStaffList($v)));
    }

    public function show(Request $request, int $verification): JsonResponse
    {
        return response()->json(['data' => IdentityVerificationView::forStaff($this->identity->showForStaff($request->user(), $verification))]);
    }

    public function file(Request $request, int $verification, int $file): Response
    {
        $model = $this->identity->staffFile($request->user(), $verification, $file);

        return PrivateFileResponse::image($this->identity->readFile($model), $model->mime);
    }

    public function approve(Request $request, int $verification): JsonResponse
    {
        return response()->json(['data' => IdentityVerificationView::forStaff($this->identity->approve($request->user(), $verification))]);
    }

    public function reject(Request $request, int $verification): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return response()->json(['data' => IdentityVerificationView::forStaff($this->identity->reject($request->user(), $verification, trim($data['reason'])))]);
    }

    public function history(int $user): JsonResponse
    {
        return response()->json(['data' => array_map(
            static fn (IdentityVerification $v) => IdentityVerificationView::forStaffList($v->setRelation('user', null)),
            $this->identity->historyFor($user),
        )]);
    }
}
