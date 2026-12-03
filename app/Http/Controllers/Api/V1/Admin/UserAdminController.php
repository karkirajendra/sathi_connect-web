<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerationReasonRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\User\User;
use App\Services\Admin\UserModerationService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserAdminController extends Controller
{
    public function __construct(private readonly UserModerationService $moderation) {}

    public const array SORTS = ['id', 'username', 'email', 'created_at', 'last_login_at', 'identity_verified_at'];

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:80'], 'active' => ['nullable', 'boolean'], 'verified' => ['nullable', 'boolean'],
            'location_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ] + Sorting::rules(self::SORTS));
        $like = isset($f['q']) ? addcslashes(mb_strtolower(trim($f['q'])), '%_\\').'%' : null;

        $page = User::withTrashed()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('email', 'like', $like)->orWhere('first_name', 'like', $like)))
            ->when(isset($f['active']), fn ($q) => $q->where('is_active', (bool) $f['active']))
            ->when(isset($f['verified']), fn ($q) => (bool) $f['verified'] ? $q->whereNotNull('email_verified_at') : $q->whereNull('email_verified_at'))
            ->when($f['location_id'] ?? null, fn ($q, $id) => $q->whereHas('profile', fn ($p) => $p->where('location_id', $id)))
            ->tap(fn ($q) => Sorting::apply($q, $f, self::SORTS, 'id'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        return response()->json(V::page($page, fn (User $u) => V::user($u)));
    }

    public function show(int $user): JsonResponse
    {
        return response()->json(['data' => V::user(User::withTrashed()->with('profile.location')->findOrFail($user), detail: true)]);
    }

    public function suspend(ModerationReasonRequest $request, User $user): JsonResponse
    {
        return response()->json(['data' => V::user($this->moderation->suspend($request->user(), $user, $request->reason(), $request->report()))]);
    }

    public function restore(ModerationReasonRequest $request, User $user): JsonResponse
    {
        return response()->json(['data' => V::user($this->moderation->restore($request->user(), $user, $request->reason(), $request->report()))]);
    }
}
