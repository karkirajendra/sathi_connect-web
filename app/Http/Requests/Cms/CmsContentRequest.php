<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\DTOs\Cms\CmsContentData;
use App\Support\Cms\CmsModule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create/update (full replacement) for any generic CMS module. Sent as
 * multipart when an image is attached, so booleans arrive as "1"/"0".
 */
final class CmsContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // admin.permission:cms.manage on the route group
    }

    public function module(): CmsModule
    {
        return CmsModule::from((string) $this->route('module'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = $this->module()->rules();
        if ($this->module()->hasImage()) {
            $rules['image'] = ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'];
            $rules['remove_image'] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    public function toData(): CmsContentData
    {
        $fields = array_keys($this->module()->rules());

        return new CmsContentData(
            module: $this->module(),
            attributes: array_intersect_key($this->validated(), array_flip($fields)),
            image: $this->module()->hasImage() ? $this->file('image') : null,
            removeImage: $this->boolean('remove_image'),
        );
    }
}
