<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Expense\DebtSettlement;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** A6 greedy settlement: exact integer arithmetic, deterministic ties. */
final class DebtSettlementTest extends TestCase
{
    public function test_blueprint_example_hari_and_gita_each_pay_ram_500(): void
    {
        // Ram 1, Sita 2, Hari 3, Gita 4 paid 2000/1000/500/500 NPR; equal share 1000 each (in paisa ×100).
        $balances = [1 => 100_000, 2 => 0, 3 => -50_000, 4 => -50_000];

        $this->assertSame([
            ['from' => 3, 'to' => 1, 'amount' => 50_000],
            ['from' => 4, 'to' => 1, 'amount' => 50_000],
        ], (new DebtSettlement)->settle($balances));
    }

    public function test_settlement_clears_every_balance_with_at_most_n_minus_one_transfers(): void
    {
        $balances = [10 => 7_000, 11 => -2_500, 12 => -4_000, 13 => 1_000, 14 => -1_500];
        $transfers = (new DebtSettlement)->settle($balances);

        foreach ($transfers as $t) {
            $balances[$t['from']] += $t['amount'];
            $balances[$t['to']] -= $t['amount'];
            $this->assertGreaterThan(0, $t['amount']);
        }
        $this->assertSame([0], array_values(array_unique($balances)));
        $this->assertLessThanOrEqual(4, count($transfers));
    }

    public function test_ties_are_broken_by_ascending_id(): void
    {
        $this->assertSame(
            [['from' => 5, 'to' => 2, 'amount' => 100], ['from' => 6, 'to' => 3, 'amount' => 100]],
            (new DebtSettlement)->settle([3 => 100, 2 => 100, 6 => -100, 5 => -100]),
        );
    }

    public function test_already_settled_group_needs_no_transfers(): void
    {
        $this->assertSame([], (new DebtSettlement)->settle([1 => 0, 2 => 0]));
    }

    public function test_unbalanced_or_fractional_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DebtSettlement)->settle([1 => 100, 2 => -99]);
    }

    public function test_equal_split_distributes_remainder_by_ascending_id(): void
    {
        $shares = (new DebtSettlement)->equalShares(100_001, [9, 3, 5]);

        $this->assertSame([3 => 33_334, 5 => 33_334, 9 => 33_333], $shares);
        $this->assertSame(100_001, array_sum($shares));
    }
}
