<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Exceptions\ApiException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Identity document images: decode the real image, downscale to at most
 * 2000px, re-encode to WebP (drops EXIF/GPS and any embedded payload), then
 * encrypt the bytes with the application key before writing to the private
 * `identity` disk (never web-served). Reads decrypt in memory only.
 */
final class IdentityDocumentStore
{
    public const string DISK = 'identity';

    private const int MAX_EDGE = 2000;

    public function __construct(private readonly Encrypter $encrypter) {}

    /** @return array{path: string, mime: string, size: int} */
    public function store(UploadedFile $file, string $field): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ApiException::invalid($field, 'The image could not be read. Upload a clear JPEG, PNG or WebP photo.');
        }

        $w = imagesx($source);
        $h = imagesy($source);
        if ($w < 400 || $h < 300) {
            imagedestroy($source);
            throw ApiException::invalid($field, 'The photo is too small to read. Use at least 400×300 pixels.');
        }

        $scale = min(1, self::MAX_EDGE / max($w, $h));
        $tw = (int) round($w * $scale);
        $th = (int) round($h * $scale);
        $target = imagecreatetruecolor($tw, $th);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($source);

        ob_start();
        imagewebp($target, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        $path = now()->format('Y/m').'/'.Str::random(48).'.bin';
        Storage::disk(self::DISK)->put($path, $this->encrypter->encryptString(base64_encode($bytes)));

        return ['path' => $path, 'mime' => 'image/webp', 'size' => strlen($bytes)];
    }

    public function read(string $path): string
    {
        $payload = Storage::disk(self::DISK)->get($path);
        if ($payload === null) {
            throw new ApiException('The document file is missing.', 'FILE_MISSING', 404);
        }

        return (string) base64_decode($this->encrypter->decryptString($payload), true);
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }
}
