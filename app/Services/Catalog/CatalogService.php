<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\DTOs\Catalog\LocationFilterData;
use App\Enums\Activity\ActivityStatus;
use App\Models\Activity\Activity;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\User\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Read side of the public catalogs (active rows only). */
final class CatalogService
{
    /** @return Collection<int, ActivityCategory> */
    public function activeCategories(): Collection
    {
        return ActivityCategory::query()->active()->orderBy('name')->get();
    }

    /** @return Collection<int, Interest> */
    public function activeInterests(): Collection
    {
        return Interest::query()->active()->orderBy('name')->get();
    }

    /** @return LengthAwarePaginator<int, Location> */
    public function searchLocations(LocationFilterData $filter): LengthAwarePaginator
    {
        return Location::query()
            ->active()
            ->when($filter->search, fn ($q, string $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($filter->district, fn ($q, string $d) => $q->where('district', $d))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($filter->perPage)
            ->withQueryString();
    }

    /**
     * Coarse public aggregates only: no names, schedules or places of
     * individual activities (blueprint §13).
     *
     * @return array<string, mixed>
     */
    public function platformSummary(): array
    {
        return [
            'name' => config('app.name'),
            'region' => 'Kathmandu Valley',
            'counts' => [
                'members' => User::query()->where('is_active', true)->whereNotNull('email_verified_at')->count(),
                'upcoming_activities' => Activity::query()->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())->count(),
                'categories' => ActivityCategory::query()->active()->count(),
                'meeting_points' => Location::query()->active()->count(),
            ],
            'notice' => 'Compatibility scores and email verification are not safety or identity guarantees. Meet at public places.',
        ];
    }
}
