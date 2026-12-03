<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Cms\Media;
use App\Services\Audit\AuditLogger;
use App\Support\Cms\CmsImageStore;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Media library: re-encoded images that editors can insert into rich text
 * (URLs are same-origin /storage/cms/…, which the sanitiser allows).
 */
final class MediaLibraryService
{
    public const array SORTS = ['created_at', 'title', 'size_bytes'];

    public function __construct(
        private readonly CmsImageStore $images,
        private readonly AuditLogger $audit,
        private readonly CmsCache $cache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Media>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'created_at';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $like = filled($filters['q'] ?? null) ? '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%' : null;

        return Media::query()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('alt_text', 'like', $like)))
            ->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate($perPage)->withQueryString();
    }

    public function upload(AdminUser $admin, UploadedFile $file, ?string $title, ?string $alt): Media
    {
        $stored = $this->images->store($file, 'file', 2400);
        try {
            return DB::transaction(function () use ($admin, $file, $title, $alt, $stored): Media {
                $media = new Media;
                $media->forceFill([
                    'title' => filled($title) ? trim((string) $title) : (mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 160) ?: 'Image'),
                    'alt_text' => filled($alt) ? trim((string) $alt) : null,
                    'path' => $stored['path'],
                    'mime' => $stored['mime'],
                    'size_bytes' => $stored['size'],
                    'width' => $stored['width'],
                    'height' => $stored['height'],
                    'uploaded_by_admin_user_id' => $admin->id,
                ])->save();
                $this->audit->record('cms.media.uploaded', $admin, $media);

                return $media;
            });
        } catch (\Throwable $e) {
            $this->images->delete($stored['path']);
            throw $e;
        }
    }

    public function update(AdminUser $admin, int $id, string $title, ?string $alt, ?bool $inGallery = null, ?int $galleryPosition = null): Media
    {
        $media = Media::query()->find($id) ?? throw $this->notFound();
        $media->forceFill(array_filter([
            'title' => trim($title),
            'alt_text' => filled($alt) ? trim((string) $alt) : null,
            'in_gallery' => $inGallery,
            'gallery_position' => $galleryPosition,
        ], static fn ($v, string $k) => $v !== null || $k === 'alt_text', ARRAY_FILTER_USE_BOTH))->save();
        $this->audit->record('cms.media.updated', $admin, $media);
        $this->cache->bump(); // the public gallery is cached

        return $media;
    }

    /** Removes the record and the file (content that embedded it will show a broken image). */
    public function delete(AdminUser $admin, int $id): void
    {
        $media = Media::query()->find($id) ?? throw $this->notFound();
        DB::transaction(function () use ($admin, $media): void {
            $media->delete();
            $this->audit->record('cms.media.deleted', $admin, $media);
            $this->cache->bump();
        });
        $this->images->delete($media->path);
    }

    /** @return array<string, mixed> */
    public static function present(Media $m): array
    {
        return [
            'id' => $m->id,
            'title' => $m->title,
            'alt_text' => $m->alt_text,
            'url' => CmsImageStore::url($m->path),
            'mime' => $m->mime,
            'size_bytes' => $m->size_bytes,
            'width' => $m->width,
            'height' => $m->height,
            'in_gallery' => (bool) $m->in_gallery,
            'gallery_position' => (int) $m->gallery_position,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}
