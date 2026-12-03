<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\Audit\AuditLog;
use App\Services\Admin\AdminInsightService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InsightController extends Controller
{
    public function __construct(private readonly AdminInsightService $insights) {}

    public function dashboard(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->insights->dashboard($request->user())]);
    }

    public function analytics(): JsonResponse
    {
        return response()->json(['data' => $this->insights->analytics()]);
    }

    /** Redacted audit trail with typed actors (audit.view). */
    public function audit(Request $request): JsonResponse
    {
        $f = $request->validate([
            'action' => ['nullable', 'string', 'max:100'], 'actor_type' => ['nullable', 'in:user,admin,system'],
            'actor_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ] + Sorting::rules(['id', 'occurred_at', 'action']));

        // A bare date filter means the whole day in Nepal time.
        $tz = 'Asia/Kathmandu';
        $from = isset($f['from']) ? (strlen($f['from']) === 10 ? CarbonImmutable::parse($f['from'], $tz)->startOfDay() : CarbonImmutable::parse($f['from']))->utc() : null;
        $to = isset($f['to']) ? (strlen($f['to']) === 10 ? CarbonImmutable::parse($f['to'], $tz)->endOfDay() : CarbonImmutable::parse($f['to']))->utc() : null;

        $page = AuditLog::query()
            ->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_\\').'%'))
            ->when(($f['actor_type'] ?? null) === 'admin', fn ($q) => $q->whereNotNull('actor_admin_user_id')
                ->when($f['actor_id'] ?? null, fn ($w, $id) => $w->where('actor_admin_user_id', $id)))
            ->when(($f['actor_type'] ?? null) === 'user', fn ($q) => $q->whereNotNull('actor_user_id')
                ->when($f['actor_id'] ?? null, fn ($w, $id) => $w->where('actor_user_id', $id)))
            ->when(($f['actor_type'] ?? null) === 'system', fn ($q) => $q->whereNull('actor_user_id')->whereNull('actor_admin_user_id'))
            ->when($from, fn ($q, $d) => $q->where('occurred_at', '>=', $d))
            ->when($to, fn ($q, $d) => $q->where('occurred_at', '<=', $d))
            ->tap(fn ($q) => Sorting::apply($q, $f, ['id', 'occurred_at', 'action'], 'id'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        return response()->json(V::page($page, fn (AuditLog $l) => V::audit($l)));
    }
}
