<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Activity\ActivityStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Ride\RideStop;
use App\Services\Audit\AuditLogger;
use App\Support\Http\Sorting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Catalog management (blueprint §22.2): create, edit, archive, restore —
 * never delete referenced rows. A category's kind is immutable once used;
 * a location used by upcoming activities/rides cannot be silently moved.
 */
final class CatalogAdminService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param class-string<Model> $model */
    public const array SORTS = ['name', 'id', 'is_active', 'created_at', 'updated_at'];

    /** @param array<string, mixed> $sort validated sort/direction */
    public function list(string $model, ?string $search, ?bool $active, int $perPage, array $sort = []): LengthAwarePaginator
    {
        return $model::query()
            ->when($search, fn ($q, string $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->tap(fn ($q) => Sorting::apply($q, $sort, self::SORTS, 'name', 'asc'))
            ->paginate($perPage)->withQueryString();
    }

    /** @param array<string, mixed> $fields */
    public function create(AdminUser $admin, string $model, array $fields): Model
    {
        $fields['slug'] ??= Str::slug((string) $fields['name']);
        if ($model::query()->where('slug', $fields['slug'])->exists()) {
            throw ApiException::invalid('slug', 'This slug is already used.');
        }

        $row = new $model;
        $row->forceFill($fields + ['is_active' => true, 'created_by_admin_user_id' => $admin->id, 'updated_by_admin_user_id' => $admin->id])->save();
        $this->audit->record('catalog.created', $admin, null, ['catalog' => $row->getTable(), 'id' => $row->getKey()]);

        return $row;
    }

    /** @param array<string, mixed> $fields */
    public function update(AdminUser $admin, Model $row, array $fields): Model
    {
        if ($row instanceof ActivityCategory && isset($fields['kind']) && $fields['kind'] !== $row->kind->value
            && Activity::withTrashed()->where('activity_category_id', $row->id)->exists()) {
            throw ApiException::conflict('A category\'s kind cannot change once activities use it.', 'CATEGORY_KIND_LOCKED');
        }

        if ($row instanceof Location && $this->moves($row, $fields) && $this->locationInUpcomingUse($row)) {
            throw ApiException::conflict('This place is used by upcoming activities or rides; create a new place instead of moving it.', 'LOCATION_IN_USE');
        }

        if (isset($fields['slug']) && $row::query()->where('slug', $fields['slug'])->whereKeyNot($row->getKey())->exists()) {
            throw ApiException::invalid('slug', 'This slug is already used.');
        }

        $row->forceFill($fields + ['updated_by_admin_user_id' => $admin->id])->save();
        $this->audit->record('catalog.updated', $admin, null, ['catalog' => $row->getTable(), 'id' => $row->getKey(), 'fields' => array_keys($fields)]);

        return $row->refresh();
    }

    /** Archive/restore: existing references keep working; archived rows cannot be chosen for new use. */
    public function setActive(AdminUser $admin, Model $row, bool $active): Model
    {
        if ((bool) $row->is_active === $active) {
            throw ApiException::conflict($active ? 'Already active.' : 'Already archived.', 'CATALOG_STATE_CONFLICT');
        }

        $row->forceFill(['is_active' => $active, 'updated_by_admin_user_id' => $admin->id])->save();
        $this->audit->record($active ? 'catalog.restored' : 'catalog.archived', $admin, null, ['catalog' => $row->getTable(), 'id' => $row->getKey()]);

        return $row->refresh();
    }

    /** @param array<string, mixed> $fields */
    private function moves(Location $location, array $fields): bool
    {
        foreach (['latitude', 'longitude'] as $axis) {
            if (isset($fields[$axis]) && abs((float) $fields[$axis] - (float) $location->{$axis}) > 1e-6) {
                return true;
            }
        }

        return false;
    }

    private function locationInUpcomingUse(Location $location): bool
    {
        return Activity::query()->where('status', ActivityStatus::Published->value)->where('ends_at', '>', now())
            ->where(fn ($q) => $q->where('meeting_location_id', $location->id)->orWhere('destination_location_id', $location->id))->exists()
            || RideStop::query()->where('location_id', $location->id)->where('estimated_at', '>', now())->exists();
    }

    /** @return array<string, class-string<Model>> */
    public static function catalogs(): array
    {
        return ['categories' => ActivityCategory::class, 'interests' => Interest::class, 'locations' => Location::class];
    }
}
