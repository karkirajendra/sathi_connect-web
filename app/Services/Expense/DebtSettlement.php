<?php

declare(strict_types=1);

namespace App\Services\Expense;

use InvalidArgumentException;

/**
 * A6 — greedy debt settlement (blueprint §19). Pure and deterministic.
 *
 * Input: net balance per participant in integer minor units (paisa), positive
 * = is owed money (creditor), negative = owes (debtor); balances must sum to
 * zero. Repeatedly match the largest debtor with the largest creditor and
 * transfer min(|debt|, credit). Ties break by ascending participant id.
 * Max-heaps give O(n log n). Produces a VALID settlement with at most n − 1
 * transfers; it is not claimed to minimise the number of transfers (that
 * problem is NP-hard in general).
 */
final class DebtSettlement
{
    /**
     * @param  array<int, int>  $balances  participantId → net balance (paisa)
     * @return list<array{from: int, to: int, amount: int}>
     */
    public function settle(array $balances): array
    {
        if (array_sum($balances) !== 0) {
            throw new InvalidArgumentException('Balances must sum to zero.');
        }

        $debtors = new \SplPriorityQueue;
        $creditors = new \SplPriorityQueue;
        $debtors->setExtractFlags(\SplPriorityQueue::EXTR_BOTH);
        $creditors->setExtractFlags(\SplPriorityQueue::EXTR_BOTH);

        foreach ($balances as $id => $balance) {
            if (! is_int($balance)) {
                throw new InvalidArgumentException('Balances must be integer minor units.');
            }
            // Priority [amount, -id]: larger amount first, then smaller id (deterministic).
            if ($balance < 0) {
                $debtors->insert($id, [-$balance, -$id]);
            } elseif ($balance > 0) {
                $creditors->insert($id, [$balance, -$id]);
            }
        }

        $transfers = [];
        while (! $debtors->isEmpty() && ! $creditors->isEmpty()) {
            ['data' => $debtor, 'priority' => [$debt]] = $debtors->extract();
            ['data' => $creditor, 'priority' => [$credit]] = $creditors->extract();

            $amount = min($debt, $credit);
            $transfers[] = ['from' => (int) $debtor, 'to' => (int) $creditor, 'amount' => $amount];

            if ($debt > $amount) {
                $debtors->insert($debtor, [$debt - $amount, -$debtor]);
            }
            if ($credit > $amount) {
                $creditors->insert($creditor, [$credit - $amount, -$creditor]);
            }
        }

        return $transfers;
    }

    /**
     * Equal split with deterministic remainder: each share is ⌊amount/n⌋ and
     * the leftover paisa go one at a time to participants in ascending id.
     *
     * @param  list<int>  $participantIds
     * @return array<int, int> participantId → share
     */
    public function equalShares(int $amount, array $participantIds): array
    {
        $ids = array_values(array_unique($participantIds));
        sort($ids);
        if ($amount <= 0 || $ids === []) {
            throw new InvalidArgumentException('Amount must be positive with at least one participant.');
        }

        $base = intdiv($amount, count($ids));
        $remainder = $amount % count($ids);
        $shares = [];
        foreach ($ids as $i => $id) {
            $shares[$id] = $base + ($i < $remainder ? 1 : 0);
        }

        return $shares;
    }
}
