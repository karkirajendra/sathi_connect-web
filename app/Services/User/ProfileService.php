<?php

declare(strict_types=1);

namespace App\Services\User;

use App\DTOs\User\UpdateProfileData;
use App\Exceptions\ApiException;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Own-profile management (blueprint §15). Only explicit, whitelisted fields
 * are written; auth flags, email and activation are never touched here.
 */
final class ProfileService
{
    public const string AVATAR_DISK = 'public';

    public const string AVATAR_DIR = 'avatars';

    public function __construct(private readonly AuditLogger $audit) {}

    public function update(User $user, UpdateProfileData $data): User
    {
        DB::transaction(function () use ($user, $data): void {
            if ($data->identity !== []) {
                $user->forceFill($data->identity)->save();
            }

            $profile = $this->profileOf($user);
            $profile->forceFill($data->profile);

            if ($data->confirmAdult && $profile->adult_confirmed_at === null) {
                $profile->adult_confirmed_at = now();
            }

            $profile->save();
        });

        return $this->fresh($user);
    }

    /** @param array{discovery_enabled?: bool, show_area?: bool} $settings */
    public function updatePrivacy(User $user, array $settings): User
    {
        $profile = $this->profileOf($user);

        if (($settings['discovery_enabled'] ?? false) && $profile->adult_confirmed_at === null) {
            throw ApiException::forbidden('Confirm that you are 18 or older before joining discovery.', 'ADULT_CONFIRMATION_REQUIRED');
        }

        $profile->forceFill($settings)->save();
        $this->audit->record('user.privacy.updated', $user, $user, $settings);

        return $this->fresh($user);
    }

    /** @param list<int> $interestIds */
    public function syncInterests(User $user, array $interestIds): User
    {
        $user->interests()->sync($interestIds);

        return $this->fresh($user);
    }

    /** @param list<int> $categoryIds */
    public function syncCategories(User $user, array $categoryIds): User
    {
        $user->preferredCategories()->sync($categoryIds);

        return $this->fresh($user);
    }

    /**
     * Re-encodes the upload to WebP (drops EXIF/GPS metadata and any embedded
     * payload) under a random server-generated name. The previous file is
     * deleted only after the database commit.
     */
    public function replaceAvatar(User $user, UploadedFile $file): User
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($image === false) {
            throw ApiException::invalid('avatar', 'The image could not be read.');
        }

        $image = $this->squareThumbnail($image, 512);
        ob_start();
        imagewebp($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $path = self::AVATAR_DIR.'/'.Str::random(40).'.webp';
        Storage::disk(self::AVATAR_DISK)->put($path, $bytes);

        $old = $user->image;

        try {
            DB::transaction(fn () => $user->forceFill(['image' => $path])->save());
        } catch (\Throwable $e) {
            Storage::disk(self::AVATAR_DISK)->delete($path);
            throw $e;
        }

        $this->deleteAvatarFile($old);

        return $this->fresh($user);
    }

    public function removeAvatar(User $user): User
    {
        $old = $user->image;
        $user->forceFill(['image' => null])->save();
        $this->deleteAvatarFile($old);

        return $this->fresh($user);
    }

    public static function avatarUrl(?string $path): ?string
    {
        return $path ? Storage::disk(self::AVATAR_DISK)->url($path) : null;
    }

    private function deleteAvatarFile(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::AVATAR_DIR.'/')) {
            DB::afterCommit(fn () => Storage::disk(self::AVATAR_DISK)->delete($path));
        }
    }

    /** Centre-crops to a square and resizes (bounded output size). */
    private function squareThumbnail(\GdImage $source, int $size): \GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $side = min($w, $h);
        $target = imagecreatetruecolor($size, $size);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);
        imagedestroy($source);

        return $target;
    }

    private function profileOf(User $user): Profile
    {
        return $user->profile()->firstOrCreate([], ['timezone' => 'Asia/Kathmandu']);
    }

    private function fresh(User $user): User
    {
        return $user->refresh()->load(['profile.location', 'interests', 'preferredCategories']);
    }
}
