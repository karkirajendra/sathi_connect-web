<?php

declare(strict_types=1);

namespace App\Services\Matching;

/**
 * A1 — Jaccard similarity (blueprint §19): |A ∩ B| / |A ∪ B| over
 * de-duplicated IDs. Both empty → null (unknown, NOT a perfect match);
 * one empty → 0. Hash-set implementation, O(a + b).
 */
final class InterestSimilarity
{
    /**
     * @param  iterable<int|string>  $a
     * @param  iterable<int|string>  $b
     */
    public function jaccard(iterable $a, iterable $b): ?float
    {
        $setA = $this->set($a);
        $setB = $this->set($b);

        if ($setA === [] && $setB === []) {
            return null;
        }

        $intersection = count(array_intersect_key($setA, $setB));
        $union = count($setA + $setB);

        return $intersection / $union;
    }

    /**
     * @param  iterable<int|string>  $a
     * @param  iterable<int|string>  $b
     * @return list<int|string> shared items in ascending order (for explanations)
     */
    public function shared(iterable $a, iterable $b): array
    {
        $shared = array_keys(array_intersect_key($this->set($a), $this->set($b)));
        sort($shared);

        return $shared;
    }

    /** @return array<int|string, true> */
    private function set(iterable $items): array
    {
        $set = [];
        foreach ($items as $item) {
            $set[$item] = true;
        }

        return $set;
    }
}
