<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\DTOs\Cms\CmsContentData;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Cms\CmsContent;
use App\Services\Audit\AuditLogger;
use App\Support\Cms\CmsImageStore;
use App\Support\Cms\CmsModule;
use App\Support\Cms\HtmlSanitizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generic admin CRUD for the registry modules (CmsModule).
 *
 * Every write sanitises rich text, normalises dates to UTC, derives a unique
 * slug, re-encodes images, is audited (field names only — never content) and
 * bumps the public CMS cache version after commit.
 */
final class CmsContentService
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly CmsImageStore $images,
        private readonly AuditLogger $audit,
        private readonly CmsCache $cache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  validated: q, sort, direction, module filters
     * @return LengthAwarePaginator<int, CmsContent>
     */
    public function paginate(CmsModule $module, array $filters, int $perPage): LengthAwarePaginator
    {
        $sorts = $module->sorts();
        $sort = in_array($filters['sort'] ?? null, $sorts, true) ? $filters['sort'] : $sorts[0];
        $direction = in_array($filters['direction'] ?? null, ['asc', 'desc'], true) ? $filters['direction'] : $module->defaultDirection();
        $like = filled($filters['q'] ?? null) ? '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%' : null;

        $query = $module->model()::query()->with($module->with());
        foreach (array_keys($module->filters()) as $key) {
            if (($filters[$key] ?? null) !== null && $filters[$key] !== '') {
                $query->where($key, $key === 'is_active' ? filter_var($filters[$key], FILTER_VALIDATE_BOOLEAN) : $filters[$key]);
            }
        }
        if ($like !== null) {
            $query->where(function ($q) use ($module, $like): void {
                foreach ($module->searchColumns() as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        return $query->orderBy($sort, $direction)->orderBy('id', $direction)->paginate($perPage)->withQueryString();
    }

    public function find(CmsModule $module, int $id): CmsContent
    {
        return $module->model()::query()->with($module->with())->find($id) ?? throw $this->notFound();
    }

    public function create(AdminUser $admin, CmsContentData $data): CmsContent
    {
        $class = $data->module->model();

        return $this->save($admin, new $class, $data, 'created');
    }

    public function update(AdminUser $admin, int $id, CmsContentData $data): CmsContent
    {
        return $this->save($admin, $this->find($data->module, $id), $data, 'updated');
    }

    public function delete(AdminUser $admin, CmsModule $module, int $id): void
    {
        $model = $this->find($module, $id);
        DB::transaction(function () use ($admin, $module, $model): void {
            $model->delete();
            $this->audit->record("cms.{$module->singular()}.deleted", $admin, $model);
            $this->cache->bump();
        });
    }

    private function save(AdminUser $admin, CmsContent $model, CmsContentData $data, string $verb): CmsContent
    {
        $module = $data->module;
        $requestedSlug = filled($data->attributes['slug'] ?? null) ? (string) $data->attributes['slug'] : null;
        $attributes = $this->normalise($module, $data->attributes);

        $newImage = $data->image !== null ? $this->images->store($data->image) : null;
        $oldImage = $module->hasImage() ? $model->getAttribute('image_path') : null;

        try {
            $model = DB::transaction(function () use ($admin, $model, $module, $attributes, $newImage, $data, $verb, $requestedSlug): CmsContent {
                $model->forceFill($attributes);
                if ($module->slugSource() !== null) {
                    $model->forceFill(['slug' => $this->uniqueSlug($module, $model, $requestedSlug)]);
                }
                if ($newImage !== null) {
                    $model->forceFill(['image_path' => $newImage['path']]);
                } elseif ($data->removeImage && $module->hasImage()) {
                    $model->forceFill(['image_path' => null]);
                }
                if (! $model->exists) {
                    $model->forceFill(['created_by_admin_user_id' => $admin->id]);
                }
                $changed = array_keys($model->getDirty());
                $model->forceFill(['updated_by_admin_user_id' => $admin->id])->save();

                $this->audit->record("cms.{$module->singular()}.{$verb}", $admin, $model, ['fields' => array_values(array_diff($changed, ['created_by_admin_user_id']))]);
                $this->cache->bump();

                return $model;
            });
        } catch (\Throwable $e) {
            $this->images->delete($newImage['path'] ?? null);
            throw $e;
        }

        if ($oldImage !== null && $oldImage !== $model->getAttribute('image_path')) {
            $this->images->delete($oldImage);
        }

        return $model->load($module->with());
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalise(CmsModule $module, array $attributes): array
    {
        foreach ($module->htmlFields() as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = $this->sanitizer->clean($attributes[$field]);
            }
        }
        foreach ($module->dateFields() as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = filled($attributes[$field]) ? Carbon::parse($attributes[$field])->utc() : null;
            }
        }
        if (array_key_exists('position', $attributes)) {
            $attributes['position'] = (int) ($attributes['position'] ?? 0);
        }
        foreach ($attributes as $key => $value) {
            if (is_string($value) && ! in_array($key, $module->htmlFields(), true)) {
                $value = trim($value);
                $attributes[$key] = $value === '' ? null : $value;
            }
        }
        // Rich-text fields that are required must survive sanitising.
        foreach ($module->htmlFields() as $field) {
            $rule = $module->rules()[$field] ?? [];
            if (in_array('required', $rule, true) && array_key_exists($field, $attributes) && $attributes[$field] === null) {
                throw ApiException::invalid($field, 'The content is empty after removing unsupported formatting.');
            }
        }
        unset($attributes['slug']); // derived in save()

        return $attributes;
    }

    /** Explicit slug wins; an existing record keeps its slug; new records derive one from the title/name. */
    private function uniqueSlug(CmsModule $module, CmsContent $model, ?string $requested): string
    {
        $current = $model->exists ? $model->getOriginal('slug') : null;
        $source = $requested ?? $current ?? $model->getAttribute((string) $module->slugSource());
        $base = Str::slug((string) $source) ?: Str::lower(Str::random(8));
        $base = Str::limit($base, 110, '');
        $scope = $module->slugScope();

        $slug = $base;
        for ($i = 2; ; $i++) {
            $taken = $module->model()::withTrashed()
                ->where('slug', $slug)
                ->when($scope !== null, fn ($q) => $q->where($scope, $this->scalar($model->getAttribute((string) $scope))))
                ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
                ->exists();
            if (! $taken) {
                return $slug;
            }
            $slug = $base.'-'.$i;
        }
    }

    private function scalar(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}
