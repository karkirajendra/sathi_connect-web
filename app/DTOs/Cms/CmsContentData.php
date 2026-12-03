<?php

declare(strict_types=1);

namespace App\DTOs\Cms;

use App\Support\Cms\CmsModule;
use Illuminate\Http\UploadedFile;

/** Validated create/update payload for a generic CMS module. */
final readonly class CmsContentData
{
    /** @param array<string, mixed> $attributes validated module fields (raw rich text; sanitised by the service) */
    public function __construct(
        public CmsModule $module,
        public array $attributes,
        public ?UploadedFile $image = null,
        public bool $removeImage = false,
    ) {}
}
