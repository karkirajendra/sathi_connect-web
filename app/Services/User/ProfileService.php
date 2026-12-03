<?php

declare(strict_types=1);

namespace App\Services\User;

use App\DTOs\User\UpdateProfileData;
use App\Exceptions\ApiException;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Support\Media\AvatarProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
        // Legal names were checked against identity documents: once verified they change only through staff.
        if ($user->identity_verified_at !== null) {
            foreach (['first_name', 'middle_name', 'last_name'] as $field) {
                if (array_key_exists($field, $data->identity) && $data->identity[$field] !== $user->getAttribute($field)) {
                    throw ApiException::conflict('Your legal name is verified and cannot be changed here. Contact support to correct it.', 'IDENTITY_NAME_LOCKED');
                }
            }
        }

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
        $path = app(AvatarProcessor::class)->store($file, self::AVATAR_DIR);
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

    private function profileOf(User $user): Profile
    {
        return $user->profile()->firstOrCreate([], ['timezone' => 'Asia/Kathmandu']);
    }

    private function fresh(User $user): User
    {
        return $user->refresh()->load(['profile.location', 'interests', 'preferredCategories']);
    }
}
