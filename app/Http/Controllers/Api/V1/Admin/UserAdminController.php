<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerationReasonRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\User\User;
use App\Services\Admin\MemberProfileView;
use App\Services\Admin\UserModerationService;
use App\Services\User\ProfileService;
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
            'status' => ['nullable', 'in:active,suspended,closed'],
            'identity' => ['nullable', 'in:verified,pending,unverified'],
            'location_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ] + Sorting::rules(self::SORTS));
        // Closing an account also sets is_active=false, so "suspended" must
        // exclude closed (soft-deleted) accounts. `active` (boolean) is the
        // older form of the same filter.
        $status = $f['status'] ?? (isset($f['active']) ? ((bool) $f['active'] ? 'active' : 'suspended') : null);
        $like = isset($f['q']) ? addcslashes(mb_strtolower(trim($f['q'])), '%_\\').'%' : null;

        $page = User::withTrashed()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('email', 'like', $like)->orWhere('first_name', 'like', $like)))
            ->when($status, fn ($q, string $state) => match ($state) {
                'active' => $q->whereNull('deleted_at')->where('is_active', true),
                'suspended' => $q->whereNull('deleted_at')->where('is_active', false),
                default => $q->whereNotNull('deleted_at'),
            })
            ->when(isset($f['verified']), fn ($q) => (bool) $f['verified'] ? $q->whereNotNull('email_verified_at') : $q->whereNull('email_verified_at'))
            ->when($f['location_id'] ?? null, fn ($q, $id) => $q->whereHas('profile', fn ($p) => $p->where('location_id', $id)))
            ->when($f['identity'] ?? null, fn ($q, string $state) => match ($state) {
                'verified' => $q->whereNotNull('identity_verified_at'),
                'pending' => $q->whereNull('identity_verified_at')->whereHas('identityVerifications', fn ($v) => $v->where('status', 'pending')),
                default => $q->whereNull('identity_verified_at')->whereDoesntHave('identityVerifications', fn ($v) => $v->where('status', 'pending')),
            })
            ->with(['profile.location'])
            ->withExists(['identityVerifications as identity_pending' => fn ($v) => $v->where('status', 'pending')])
            ->tap(fn ($q) => Sorting::apply($q, $f, self::SORTS, 'id'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        $summary = [
            'total' => User::withTrashed()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'suspended' => User::query()->where('is_active', false)->count(),
            'closed' => User::onlyTrashed()->count(),
            'identity_verified' => User::query()->whereNotNull('identity_verified_at')->count(),
            'identity_pending' => User::query()->whereNull('identity_verified_at')->whereHas('identityVerifications', fn ($v) => $v->where('status', 'pending'))->count(),
            'new_this_week' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
        ];

        return response()->json(array_replace_recursive(V::page($page, fn (User $u) => V::user($u) + [
            'avatar_url' => ProfileService::avatarUrl($u->image),
            'area' => $u->profile?->location?->name,
            'identity_pending' => (bool) $u->identity_pending,
        ]), ['meta' => ['summary' => $summary]]));
    }

    public function show(int $user, MemberProfileView $view): JsonResponse
    {
        $member = User::withTrashed()->with('profile.location')->findOrFail($user);

        return response()->json(['data' => V::user($member, detail: true) + $view->build($member)]);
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
