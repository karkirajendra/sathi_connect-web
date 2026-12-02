<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Expense;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\RecordExpenseRequest;
use App\Models\Activity\Activity;
use App\Models\Expense\Expense;
use App\Models\Expense\Settlement;
use App\Services\Expense\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Optional Phase 7B. Amounts are integer paisa (NPR); nothing here moves money. */
final class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request, Activity $activity): JsonResponse
    {
        $ledger = $this->expenses->ledger($request->user(), $activity);

        return response()->json(['data' => [
            'currency' => 'NPR',
            'frozen' => $ledger['frozen'],
            'balances' => collect($ledger['balances'])->map(fn ($b, $id) => ['user_id' => $id, 'balance_minor' => $b])->values(),
            'expenses' => $ledger['expenses']->map(fn (Expense $e) => $this->expense($e))->values(),
        ]]);
    }

    public function store(RecordExpenseRequest $request, Activity $activity): JsonResponse
    {
        $expense = $this->expenses->record($request->user(), $activity, $request->validated('title'), (int) $request->validated('amount_minor'),
            (int) $request->validated('paid_by_user_id'), $request->shares(), array_map('intval', $request->validated('participant_ids') ?? []));

        return response()->json(['data' => $this->expense($expense)], 201);
    }

    public function void(Request $request, Activity $activity, Expense $expense): JsonResponse
    {
        return response()->json(['data' => $this->expense($this->expenses->void($request->user(), $activity, $expense)->load('shares'))]);
    }

    public function suggestions(Request $request, Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->expenses->suggestions($request->user(), $activity),
            'meta' => ['algorithm' => 'greedy largest-debtor/largest-creditor (A6)', 'note' => 'Suggestions only; no money is moved.']]);
    }

    public function settlements(Request $request, Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->expenses->settlements($request->user(), $activity)->map(fn (Settlement $s) => $this->settlement($s))->values()]);
    }

    public function propose(Request $request, Activity $activity): JsonResponse
    {
        $d = $request->validate(['to_user_id' => ['required', 'integer'], 'amount_minor' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $this->settlement($this->expenses->propose($request->user(), $activity, (int) $d['to_user_id'], (int) $d['amount_minor']))], 201);
    }

    public function confirm(Request $request, Activity $activity, Settlement $settlement): JsonResponse
    {
        return response()->json(['data' => $this->settlement($this->expenses->confirm($request->user(), $activity, $settlement))]);
    }

    public function cancel(Request $request, Activity $activity, Settlement $settlement): JsonResponse
    {
        return response()->json(['data' => $this->settlement($this->expenses->cancel($request->user(), $activity, $settlement))]);
    }

    /** @return array<string, mixed> */
    private function expense(Expense $e): array
    {
        return [
            'id' => $e->id, 'title' => $e->title, 'amount_minor' => (int) $e->amount_minor, 'currency' => $e->currency,
            'paid_by_user_id' => $e->paid_by_user_id, 'created_by_user_id' => $e->created_by_user_id, 'status' => $e->status->value,
            'shares' => $e->shares->map(fn ($s) => ['user_id' => $s->user_id, 'amount_minor' => (int) $s->amount_minor])->values(),
            'incurred_at' => $e->incurred_at->toIso8601ZuluString(), 'voided_at' => $e->voided_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function settlement(Settlement $s): array
    {
        return [
            'id' => $s->id, 'from_user_id' => $s->from_user_id, 'to_user_id' => $s->to_user_id, 'amount_minor' => (int) $s->amount_minor,
            'status' => $s->status->value, 'confirmed_at' => $s->confirmed_at?->toIso8601ZuluString(), 'cancelled_at' => $s->cancelled_at?->toIso8601ZuluString(),
        ];
    }
}
