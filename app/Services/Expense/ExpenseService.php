<?php

declare(strict_types=1);

namespace App\Services\Expense;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Expense\ExpenseStatus;
use App\Enums\Expense\SettlementStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Expense\Expense;
use App\Models\Expense\ExpenseShare;
use App\Models\Expense\Settlement;
use App\Models\User\User;
use App\Services\Activity\ActivityLocks;
use App\Services\Audit\AuditLogger;
use App\Services\Social\BlockGuard;
use App\Support\Database\Tx;
use Illuminate\Support\Collection;

/**
 * OPTIONAL Phase 7B — shared trip expenses (blueprint §9, §23). Records and
 * suggestions only: no payments. Integer paisa, single currency (NPR).
 *
 *  - Who: retained (active) members of a published or completed TRIP group.
 *  - Shares sum exactly to the expense; equal split uses deterministic remainder.
 *  - The ledger freezes once any settlement is proposed or confirmed.
 *  - balance = paid − owed + confirmed outgoing − confirmed incoming (Σ = 0).
 *  - Proposals cannot exceed outstanding debt/credit incl. pending proposals;
 *    only the receiver confirms, re-validated under the activity lock.
 */
final class ExpenseService
{
    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly DebtSettlement $settlement,
        private readonly BlockGuard $blocks,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{expenses: Collection, balances: array<int, int>, frozen: bool} */
    public function ledger(User $viewer, Activity $activity): array
    {
        $this->assertMember($viewer, $activity);

        return [
            'expenses' => Expense::query()->where('activity_id', $activity->id)->with(['shares', 'paidBy', 'createdBy'])->orderBy('id')->get(),
            'balances' => $this->balances($activity),
            'frozen' => $this->frozen($activity),
        ];
    }

    /**
     * @param  array<int, int>|null  $shares  userId → paisa (custom) or null for equal split among $participantIds
     * @param  list<int>  $participantIds
     */
    public function record(User $creator, Activity $activity, string $title, int $amount, int $paidBy, ?array $shares, array $participantIds): Expense
    {
        return Tx::run(function () use ($creator, $activity, $title, $amount, $paidBy, $shares, $participantIds): Expense {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->assertEligibleGroup($activity);
            $members = $this->memberIds($activity);
            if (! in_array((int) $creator->id, $members, true)) {
                throw $this->hidden();
            }
            if ($this->frozen($activity)) {
                throw ApiException::conflict('The ledger is frozen once a settlement is proposed.', 'LEDGER_FROZEN');
            }

            $shares ??= $this->settlement->equalShares($amount, $participantIds);
            if (array_sum($shares) !== $amount) {
                throw ApiException::invalid('shares', 'Shares must add up exactly to the amount.', 'SHARES_MISMATCH');
            }
            foreach (array_merge([$paidBy], array_keys($shares)) as $userId) {
                if (! in_array((int) $userId, $members, true)) {
                    throw ApiException::invalid('shares', 'Everyone involved must be a current member of this trip.', 'NOT_A_MEMBER');
                }
                if ((int) $userId !== (int) $creator->id && $this->blocks->blockedEitherWay((int) $creator->id, (int) $userId)) {
                    throw ApiException::forbidden('You cannot record expenses involving someone you have blocked.', 'BLOCKED_PAIR');
                }
            }

            $expense = Expense::query()->forceCreate([
                'activity_id' => $activity->id, 'paid_by_user_id' => $paidBy, 'created_by_user_id' => $creator->id,
                'title' => $title, 'amount_minor' => $amount, 'currency' => 'NPR', 'incurred_at' => now(), 'status' => ExpenseStatus::Active,
            ]);
            foreach ($shares as $userId => $share) {
                if ($share > 0) {
                    ExpenseShare::query()->forceCreate(['expense_id' => $expense->id, 'user_id' => $userId, 'amount_minor' => $share]);
                }
            }
            $this->audit->record('expense.recorded', $creator, $activity, ['expense_id' => $expense->id, 'amount_minor' => $amount]);

            return $expense->load('shares');
        });
    }

    public function void(User $user, Activity $activity, Expense $expense): Expense
    {
        return Tx::run(function () use ($user, $activity, $expense): Expense {
            [$activity] = $this->locks->lock((int) $activity->id);
            $expense = Expense::query()->where('activity_id', $activity->id)->lockForUpdate()->find($expense->id) ?? throw $this->hidden();
            if ((int) $expense->created_by_user_id !== (int) $user->id) {
                throw ApiException::forbidden('Only the person who recorded this expense can void it.');
            }
            if ($this->frozen($activity)) {
                throw ApiException::conflict('The ledger is frozen once a settlement is proposed.', 'LEDGER_FROZEN');
            }
            if ($expense->status === ExpenseStatus::Voided) {
                throw ApiException::conflict('Already voided.', 'EXPENSE_VOIDED');
            }
            $expense->forceFill(['status' => ExpenseStatus::Voided, 'voided_at' => now()])->save();

            return $expense;
        });
    }

    /** @return list<array{from: int, to: int, amount: int}> greedy A6 suggestions, net of confirmed settlements */
    public function suggestions(User $viewer, Activity $activity): array
    {
        $this->assertMember($viewer, $activity);

        return $this->settlement->settle($this->balances($activity));
    }

    public function propose(User $payer, Activity $activity, int $toUserId, int $amount): Settlement
    {
        return Tx::run(function () use ($payer, $activity, $toUserId, $amount): Settlement {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->assertEligibleGroup($activity);
            $members = $this->memberIds($activity);
            if (! in_array((int) $payer->id, $members, true)) {
                throw $this->hidden();
            }
            if ($toUserId === (int) $payer->id || ! in_array($toUserId, $members, true)) {
                throw ApiException::invalid('to_user_id', 'Choose another current member.');
            }

            [$debt, $credit] = $this->outstanding($activity, (int) $payer->id, $toUserId);
            if ($amount <= 0 || $amount > $debt || $amount > $credit) {
                throw ApiException::conflict('This amount exceeds what is outstanding between you.', 'OVER_SETTLEMENT');
            }

            $settlement = Settlement::query()->forceCreate([
                'activity_id' => $activity->id, 'from_user_id' => $payer->id, 'to_user_id' => $toUserId,
                'amount_minor' => $amount, 'status' => SettlementStatus::Proposed,
            ]);
            $this->audit->record('settlement.proposed', $payer, $activity, ['settlement_id' => $settlement->id, 'amount_minor' => $amount]);

            return $settlement;
        });
    }

    /** Receiver only; idempotent replays are a 409, and amounts are re-validated. */
    public function confirm(User $receiver, Activity $activity, Settlement $settlement): Settlement
    {
        return Tx::run(function () use ($receiver, $activity, $settlement): Settlement {
            [$activity] = $this->locks->lock((int) $activity->id);
            $s = Settlement::query()->where('activity_id', $activity->id)->lockForUpdate()->find($settlement->id) ?? throw $this->hidden();
            if ((int) $s->to_user_id !== (int) $receiver->id) {
                throw ApiException::forbidden('Only the receiver can confirm a settlement.');
            }
            if ($s->status !== SettlementStatus::Proposed) {
                throw ApiException::conflict("This settlement is {$s->status->value}.", 'SETTLEMENT_STATE_CONFLICT');
            }

            // Re-validate excluding THIS proposal from the pending totals.
            [$debt, $credit] = $this->outstanding($activity, (int) $s->from_user_id, (int) $s->to_user_id, exceptId: (int) $s->id);
            if ((int) $s->amount_minor > $debt || (int) $s->amount_minor > $credit) {
                throw ApiException::conflict('Balances changed; this amount is no longer outstanding.', 'OVER_SETTLEMENT');
            }

            $s->forceFill(['status' => SettlementStatus::Confirmed, 'confirmed_at' => now()])->save();
            $this->audit->record('settlement.confirmed', $receiver, $activity, ['settlement_id' => $s->id]);

            return $s;
        });
    }

    public function cancel(User $user, Activity $activity, Settlement $settlement): Settlement
    {
        return Tx::run(function () use ($user, $activity, $settlement): Settlement {
            [$activity] = $this->locks->lock((int) $activity->id);
            $s = Settlement::query()->where('activity_id', $activity->id)->lockForUpdate()->find($settlement->id) ?? throw $this->hidden();
            if (! in_array((int) $user->id, [(int) $s->from_user_id, (int) $s->to_user_id], true)) {
                throw $this->hidden();
            }
            if ($s->status !== SettlementStatus::Proposed) {
                throw ApiException::conflict('Only pending proposals can be cancelled; confirmed records are never reversed.', 'SETTLEMENT_STATE_CONFLICT');
            }
            $s->forceFill(['status' => SettlementStatus::Cancelled, 'cancelled_at' => now()])->save();

            return $s;
        });
    }

    /** @return Collection<int, Settlement> */
    public function settlements(User $viewer, Activity $activity): Collection
    {
        $this->assertMember($viewer, $activity);

        return Settlement::query()->where('activity_id', $activity->id)->orderBy('id')->get();
    }

    /** @return array<int, int> userId → balance (paisa), includes every member (Σ = 0) */
    public function balances(Activity $activity): array
    {
        $balances = array_fill_keys($this->memberIds($activity, includeFormer: true), 0);

        foreach (Expense::query()->where('activity_id', $activity->id)->where('status', ExpenseStatus::Active->value)->with('shares')->get() as $e) {
            $balances[$e->paid_by_user_id] = ($balances[$e->paid_by_user_id] ?? 0) + (int) $e->amount_minor;
            foreach ($e->shares as $share) {
                $balances[$share->user_id] = ($balances[$share->user_id] ?? 0) - (int) $share->amount_minor;
            }
        }
        foreach (Settlement::query()->where('activity_id', $activity->id)->where('status', SettlementStatus::Confirmed->value)->get() as $s) {
            $balances[$s->from_user_id] = ($balances[$s->from_user_id] ?? 0) + (int) $s->amount_minor;
            $balances[$s->to_user_id] = ($balances[$s->to_user_id] ?? 0) - (int) $s->amount_minor;
        }
        ksort($balances);

        return $balances;
    }

    /** @return array{0: int, 1: int} payer's remaining debt and receiver's remaining credit after pending proposals */
    private function outstanding(Activity $activity, int $from, int $to, ?int $exceptId = null): array
    {
        $balances = $this->balances($activity);
        $pending = Settlement::query()->where('activity_id', $activity->id)->where('status', SettlementStatus::Proposed->value)
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id));

        $debt = -($balances[$from] ?? 0) - (int) (clone $pending)->where('from_user_id', $from)->sum('amount_minor');
        $credit = ($balances[$to] ?? 0) - (int) (clone $pending)->where('to_user_id', $to)->sum('amount_minor');

        return [$debt, $credit];
    }

    private function frozen(Activity $activity): bool
    {
        return Settlement::query()->where('activity_id', $activity->id)
            ->whereIn('status', [SettlementStatus::Proposed->value, SettlementStatus::Confirmed->value])->exists();
    }

    /** @return list<int> */
    private function memberIds(Activity $activity, bool $includeFormer = false): array
    {
        return ActivityMember::query()->where('activity_id', $activity->id)
            ->when(! $includeFormer, fn ($q) => $q->where('status', MemberStatus::Active->value))
            ->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertEligibleGroup(Activity $activity): void
    {
        $activity->loadMissing('category');
        if ($activity->category->kind !== CategoryKind::Trip
            || ! in_array($activity->status, [ActivityStatus::Published, ActivityStatus::Completed], true)) {
            throw ApiException::conflict('Shared expenses are available for active or completed trips.', 'EXPENSES_NOT_AVAILABLE');
        }
    }

    private function assertMember(User $viewer, Activity $activity): void
    {
        if (! in_array((int) $viewer->id, $this->memberIds($activity), true)) {
            throw $this->hidden();
        }
    }

    private function hidden(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', 404);
    }
}
