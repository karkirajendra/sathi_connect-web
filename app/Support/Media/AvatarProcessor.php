<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shared avatar pipeline for users and staff: decode the real image, centre-
 * crop, resize to 512², re-encode to WebP (drops EXIF/GPS and any embedded
 * payload), store under a random server-generated name.
 */
final class AvatarProcessor
{
    public const string DISK = 'public';

    public function store(UploadedFile $file, string $dir): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ApiException::invalid('avatar', 'The image could not be read.');
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $side = min($w, $h);
        $target = imagecreatetruecolor(512, 512);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 512, 512, $side, $side);
        imagedestroy($source);

        ob_start();
        imagewebp($target, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        $path = trim($dir, '/').'/'.Str::random(40).'.webp';
        Storage::disk(self::DISK)->put($path, $bytes);

        return $path;
    }

    public function delete(?string $path, string $dir): void
    {
        if ($path !== null && str_starts_with($path, trim($dir, '/').'/')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk(self::DISK)->url($path) : null;
    }
}
