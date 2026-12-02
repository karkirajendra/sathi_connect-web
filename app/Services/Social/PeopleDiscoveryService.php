<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\DTOs\User\PeopleFilterData;
use App\Enums\Social\ConnectionStatus;
use App\Exceptions\ApiException;
use App\Models\Social\Connection;
use App\Models\User\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preliminary people discovery (blueprint §15; ranked matching is Phase 5).
 * Strict eligibility BEFORE anything else: opt-in, active, verified, adult,
 * not self, no block in either direction. Only public projections leave here.
 */
final class PeopleDiscoveryService
{
    public function __construct(private readonly BlockGuard $blocks) {}

    /** @return LengthAwarePaginator<int, User> */
    public function search(User $viewer, PeopleFilterData $filter): LengthAwarePaginator
    {
        $query = User::query()->whereKeyNot($viewer->id);
        UserEligibility::scope($query);
        $query->whereHas('profile', fn (Builder $p) => $p->where('discovery_enabled', true));
        $this->blocks->excludeBlocked($query, (int) $viewer->id);

        return $query
            ->when($filter->locationId, fn ($q, int $id) => $q->whereHas('profile', fn ($p) => $p->where('location_id', $id)->where('show_area', true)))
            ->when($filter->categoryId, fn ($q, int $id) => $q->whereHas('preferredCategories', fn ($c) => $c->whereKey($id)))
            ->when($filter->interestId, fn ($q, int $id) => $q->whereHas('interests', fn ($i) => $i->whereKey($id)))
            ->when($filter->search, function ($q, string $s): void {
                $like = addcslashes(mb_strtolower($s), '%_\\').'%';
                $q->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('first_name', 'like', $like));
            })
            ->with(['profile.location', 'interests', 'preferredCategories'])
            ->orderBy('users.id')
            ->paginate($filter->perPage)->withQueryString();
    }

    /**
     * A profile is visible if the person is eligible, not blocked either way,
     * and has opted into discovery OR is an accepted connection of the viewer.
     */
    public function show(User $viewer, int $userId): User
    {
        $target = User::query()->with(['profile.location', 'interests', 'preferredCategories'])->find($userId);

        $visible = $target !== null
            && ($target->is($viewer) || (
                UserEligibility::canParticipate($target)
                && ! $this->blocks->blockedEitherWay((int) $viewer->id, $userId)
                && ($target->profile?->discovery_enabled || $this->connected($viewer, $target))
            ));

        if (! $visible) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }

        return $target;
    }

    /**
     * Viewer-relative connection state for a page of people (one query).
     *
     * @param  iterable<User>  $people
     * @return array<int, array{id: int, status: string, direction: string}>
     */
    public function connectionStates(User $viewer, iterable $people): array
    {
        $ids = collect($people)->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        return Connection::query()->involving((int) $viewer->id)
            ->where(fn ($q) => $q->whereIn('user_low_id', $ids)->orWhereIn('user_high_id', $ids))
            ->get()
            ->mapWithKeys(fn (Connection $c) => [$c->otherUserId((int) $viewer->id) => [
                'id' => (int) $c->id,
                'status' => $c->status->value,
                'direction' => (int) $c->requested_by_user_id === (int) $viewer->id ? 'outgoing' : 'incoming',
            ]])->all();
    }

    private function connected(User $a, User $b): bool
    {
        return Connection::query()->between((int) $a->id, (int) $b->id)->where('status', ConnectionStatus::Accepted->value)->exists();
    }
}
