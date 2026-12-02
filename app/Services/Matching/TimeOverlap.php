<?php

declare(strict_types=1);

namespace App\Services\Matching;

use InvalidArgumentException;

/**
 * A3 — interval overlap (blueprint §19). Instants are UTC Unix seconds and
 * intervals are half-open [start, end): touching intervals do not overlap.
 *
 *  - overlap of two intervals: O(1)
 *  - time Jaccard of two availability lists (friends): merge, then a sorted
 *    two-pointer sweep, O(a log a + b log b)
 *  - coverage of a fixed activity by availability: overlap / duration
 *  - ride pickup proximity inside an inclusive tolerance window
 */
final class TimeOverlap
{
    public function overlapSeconds(int $aStart, int $aEnd, int $bStart, int $bEnd): int
    {
        $this->assertInterval($aStart, $aEnd);
        $this->assertInterval($bStart, $bEnd);

        return max(0, min($aEnd, $bEnd) - max($aStart, $bStart));
    }

    /**
     * Sorts and merges overlapping or touching intervals.
     *
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return list<array{0: int, 1: int}>
     */
    public function merge(array $intervals): array
    {
        foreach ($intervals as [$s, $e]) {
            $this->assertInterval($s, $e);
        }
        usort($intervals, static fn (array $x, array $y): int => [$x[0], $x[1]] <=> [$y[0], $y[1]]);

        $merged = [];
        foreach ($intervals as [$s, $e]) {
            $last = array_key_last($merged);
            if ($last !== null && $s <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $e);
            } else {
                $merged[] = [$s, $e];
            }
        }

        return $merged;
    }

    /** @param list<array{0: int, 1: int}> $intervals */
    public function totalSeconds(array $intervals): int
    {
        return array_sum(array_map(static fn (array $i): int => $i[1] - $i[0], $this->merge($intervals)));
    }

    /** Intersection duration between two interval lists (merged), two-pointer sweep. */
    public function intersectionSeconds(array $a, array $b): int
    {
        $a = $this->merge($a);
        $b = $this->merge($b);
        $i = $j = 0;
        $total = 0;

        while ($i < count($a) && $j < count($b)) {
            $total += max(0, min($a[$i][1], $b[$j][1]) - max($a[$i][0], $b[$j][0]));
            $a[$i][1] < $b[$j][1] ? $i++ : $j++;
        }

        return $total;
    }

    /**
     * Time Jaccard |A ∩ B| / |A ∪ B| for friend discovery. Null when either
     * side has no availability (unknown, never a fabricated match).
     */
    public function jaccard(array $a, array $b): ?float
    {
        if ($a === [] || $b === []) {
            return null;
        }

        $intersection = $this->intersectionSeconds($a, $b);
        $union = $this->totalSeconds($a) + $this->totalSeconds($b) - $intersection;

        return $union > 0 ? $intersection / $union : null;
    }

    /**
     * Share of a fixed activity [start, end) covered by availability. A
     * 30-minute overlap covers 0.25 of a two-hour activity. Null when no
     * availability is known.
     */
    public function coverage(int $start, int $end, array $availability): ?float
    {
        $this->assertInterval($start, $end);
        if ($availability === []) {
            return null;
        }

        return $this->intersectionSeconds([[$start, $end]], $availability) / ($end - $start);
    }

    /**
     * Ride pickup proximity: 1 − |t − midpoint| / half_width, clamped to
     * [0, 1], for an INCLUSIVE window. A zero-width window requires an exact
     * match. Outside the window → 0.
     */
    public function proximity(int $at, int $from, int $to): float
    {
        if ($to < $from) {
            throw new InvalidArgumentException('Window end must not precede its start.');
        }
        if ($at < $from || $at > $to) {
            return 0.0;
        }
        if ($to === $from) {
            return 1.0;
        }

        $half = ($to - $from) / 2;

        return max(0.0, min(1.0, 1 - abs($at - ($from + $half)) / $half));
    }

    private function assertInterval(int $start, int $end): void
    {
        if ($end <= $start) {
            throw new InvalidArgumentException('Interval end must be after its start.');
        }
    }
}
