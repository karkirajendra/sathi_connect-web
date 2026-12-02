<?php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\ActivityCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ActivityCategory */
final class CategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'slug' => $this->slug, 'kind' => $this->kind->value];
    }
}
