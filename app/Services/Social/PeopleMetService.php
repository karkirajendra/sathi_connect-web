<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Social\ConnectionStatus;
use App\Models\User\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "People you've met": members who were on the same completed plans or rides
 * as the viewer and aren't connected yet. Ranked by plans shared, then by how
 * recent the last one was. Same privacy rules as other people suggestions:
 * eligible accounts with discovery on, no blocks either way, no pending or
 * accepted connection.
 */
final class PeopleMetService
{
    public function __construct(private readonly BlockGuard $blocks) {}

    /** @return Collection<int, array{user: User, shared: int, last_title: string, last_at: string}> */
    public function forUser(User $viewer, int $limit = 6): Collection
    {
        // One aggregate over memberships: viewer's completed plans × other active members.
        $met = DB::table('activity_members as mine')
            ->join('activities as a', 'a.id', '=', 'mine.activity_id')
            ->join('activity_members as them', fn ($j) => $j->on('them.activity_id', '=', 'mine.activity_id')->whereColumn('them.user_id', '<>', 'mine.user_id'))
            ->where('mine.user_id', $viewer->id)
            ->where('mine.status', MemberStatus::Active->value)
            ->where('them.status', MemberStatus::Active->value)
            ->where('a.status', ActivityStatus::Completed->value)
            ->groupBy('them.user_id')
            ->selectRaw('them.user_id as user_id, COUNT(*) as shared, MAX(a.completed_at) as last_at, MAX(a.id) as last_activity_id')
            ->orderByDesc('shared')->orderByDesc('last_at')
            ->limit(50)->get()->keyBy('user_id');
        if ($met->isEmpty()) {
            return collect();
        }

        $query = User::query()->whereIn('users.id', $met->keys()->all());
        UserEligibility::scope($query);
        $query->whereHas('profile', fn ($p) => $p->where('discovery_enabled', true));
        $this->blocks->excludeBlocked($query, (int) $viewer->id);
        $query->whereNotExists(fn ($q) => $q->from('connections')
            ->whereIn('connections.status', [ConnectionStatus::Pending->value, ConnectionStatus::Accepted->value])
            ->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('connections.user_low_id', $viewer->id)->whereColumn('connections.user_high_id', 'users.id'))
                ->orWhere(fn ($x) => $x->where('connections.user_high_id', $viewer->id)->whereColumn('connections.user_low_id', 'users.id'))));
        $users = $query->with('profile')->get()->keyBy('id');

        $titles = DB::table('activities')->whereIn('id', $met->pluck('last_activity_id')->all())->pluck('title', 'id');

        return $met->filter(fn ($row) => $users->has($row->user_id))
            ->take($limit)
            ->map(fn ($row): array => [
                'user' => $users[$row->user_id],
                'shared' => (int) $row->shared,
                'last_title' => (string) ($titles[$row->last_activity_id] ?? ''),
                'last_at' => (string) $row->last_at,
            ])->values();
    }
}
