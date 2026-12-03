<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityPhoto;
use App\Models\User\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos from a plan, shared by its members once the plan has ended.
 *
 * Every upload is decoded and re-encoded to WebP (a 1600 px copy and a 480 px
 * thumbnail): EXIF — including GPS — and anything embedded in the file is
 * dropped. Files sit on the private disk under random names and are only
 * streamed to active members of that plan.
 */
final class PhotoService
{
    public const string DISK = 'local';

    public const int PER_MEMBER = 10;

    public const int PER_PLAN = 60;

    private const int FULL_EDGE = 1600;

    private const int THUMB_EDGE = 480;

    public function __construct(private readonly ActiveMembers $members) {}

    public function upload(User $user, Activity $activity, UploadedFile $file, ?string $caption): ActivityPhoto
    {
        $this->members->assert($user, $activity);
        if ($activity->status === ActivityStatus::Cancelled || $activity->ends_at->gt(now())) {
            throw ApiException::conflict('Photos can be added once the plan has ended.', 'PLAN_NOT_ENDED');
        }
        if (ActivityPhoto::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->count() >= self::PER_MEMBER) {
            throw ApiException::conflict('You can share up to '.self::PER_MEMBER.' photos per plan.', 'PHOTO_LIMIT');
        }
        if (ActivityPhoto::query()->where('activity_id', $activity->id)->count() >= self::PER_PLAN) {
            throw ApiException::conflict('This plan already has the maximum number of photos.', 'PHOTO_LIMIT');
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ApiException::invalid('photo', 'The image could not be read. Use a JPEG, PNG or WebP photo.');
        }
        $source = $this->orient($source, $file);
        [$full, $w, $h] = $this->encode($source, self::FULL_EDGE);
        [$thumb] = $this->encode($source, self::THUMB_EDGE);
        imagedestroy($source);

        $dir = 'activity-photos/'.$activity->id.'/';
        $name = Str::random(40);
        Storage::disk(self::DISK)->put($dir.$name.'.webp', $full);
        Storage::disk(self::DISK)->put($dir.$name.'-t.webp', $thumb);

        $photo = ActivityPhoto::query()->create([
            'activity_id' => $activity->id, 'user_id' => $user->id,
            'path' => $dir.$name.'.webp', 'thumb_path' => $dir.$name.'-t.webp',
            'width' => $w, 'height' => $h, 'caption' => $caption,
        ]);
        if (ActivityPhoto::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->count() === 1) {
            $this->members->notifyOthers($user, $activity, 'photos_added'); // once per member, not per photo
        }

        return $photo;
    }

    public function delete(User $user, ActivityPhoto $photo): void
    {
        $activity = Activity::query()->findOrFail($photo->activity_id);
        $this->members->assert($user, $activity);
        if ((int) $photo->user_id !== (int) $user->id && ! $activity->isHostedBy($user)) {
            throw ApiException::forbidden('Only the person who shared it or the host can remove a photo.', 'NOT_PHOTO_OWNER');
        }
        Storage::disk(self::DISK)->delete([$photo->path, $photo->thumb_path]);
        $photo->delete();
    }

    /** @return Collection<int, ActivityPhoto> */
    public function list(User $user, Activity $activity): Collection
    {
        $this->members->assert($user, $activity);

        return ActivityPhoto::query()->where('activity_id', $activity->id)->with('user')->orderByDesc('id')->get();
    }

    public function stream(User $user, ActivityPhoto $photo, bool $thumb): StreamedResponse
    {
        $this->members->assert($user, Activity::query()->findOrFail($photo->activity_id));

        return Storage::disk(self::DISK)->response($thumb ? $photo->thumb_path : $photo->path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Phones store rotation in EXIF; apply it before EXIF is discarded. */
    private function orient(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180, 6 => -90, 8 => 90, default => 0
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /** @return array{0: string, 1: int, 2: int} webp bytes, width, height */
    private function encode(\GdImage $source, int $maxEdge): array
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxEdge / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $target = imagecreatetruecolor($tw, $th);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagewebp($target, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        return [$bytes, $tw, $th];
    }
}
