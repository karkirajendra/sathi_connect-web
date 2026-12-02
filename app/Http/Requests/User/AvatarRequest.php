<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/** Avatar: real JPEG/PNG/WebP content (no SVG), ≤ 2 MB, sane dimensions. */
final class AvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'avatar' => ['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(2 * 1024)
                ->dimensions(Rule::dimensions()->minWidth(64)->minHeight(64)->maxWidth(6000)->maxHeight(6000))],
        ];
    }

    public function avatar(): UploadedFile
    {
        return $this->file('avatar');
    }
}
