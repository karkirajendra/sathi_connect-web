<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Enums\Activity\ActivityStatus;
use Illuminate\Support\Facades\DB;

/**
 * Trust signals shown next to a host or driver: plans/rides they completed,
 * their average rating (visible reviews only) and how long they've been a
 * member. Real counts only — nothing is shown when there is no history.
 * One grouped query per signal for a whole page of hosts.
 */
final class HostStats
{
    /**
     * @param  list<int>  $hostIds
     * @return array<int, array{completed: int, rating: float|null, reviews: int, member_since: string|null}>
     */
    public function for(array $hostIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $hostIds)));
        if ($ids === []) {
            return [];
        }

        $completed = DB::table('activities')->whereIn('host_user_id', $ids)->where('status', ActivityStatus::Completed->value)
            ->groupBy('host_user_id')->selectRaw('host_user_id, COUNT(*) as n')->pluck('n', 'host_user_id');
        $ratings = DB::table('reviews')->whereIn('reviewee_user_id', $ids)->where('status', 'visible')
            ->groupBy('reviewee_user_id')->selectRaw('reviewee_user_id, AVG(rating) as avg_rating, COUNT(*) as n')->get()->keyBy('reviewee_user_id');
        $since = DB::table('users')->whereIn('id', $ids)->pluck('created_at', 'id');

        $out = [];
        foreach ($ids as $id) {
            $r = $ratings->get($id);
            $out[$id] = [
                'completed' => (int) ($completed[$id] ?? 0),
                'rating' => $r ? round((float) $r->avg_rating, 1) : null,
                'reviews' => (int) ($r->n ?? 0),
                'member_since' => isset($since[$id]) ? substr((string) $since[$id], 0, 10) : null,
            ];
        }

        return $out;
    }
}
