<?php

declare(strict_types=1);

namespace App\Support\Cms;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CMS images (sliders, posts, testimonials, popups, media library): decode
 * the real image, downscale to a maximum edge, re-encode to WebP (drops
 * EXIF/GPS and any embedded payload) and store under a random name on the
 * public disk. SVG is refused (it can carry script).
 */
final class CmsImageStore
{
    public const string DISK = 'public';

    public const string DIR = 'cms';

    /** @return array{path: string, mime: string, size: int, width: int, height: int} */
    public function store(UploadedFile $file, string $field = 'image', int $maxEdge = 1920): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ApiException::invalid($field, 'The image could not be read.');
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxEdge / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($source);

        ob_start();
        imagewebp($target, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        $path = self::DIR.'/'.now()->format('Y/m').'/'.Str::random(40).'.webp';
        Storage::disk(self::DISK)->put($path, $bytes);

        return ['path' => $path, 'mime' => 'image/webp', 'size' => strlen($bytes), 'width' => $tw, 'height' => $th];
    }

    public function delete(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::DIR.'/')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk(self::DISK)->url($path) : null;
    }
}
