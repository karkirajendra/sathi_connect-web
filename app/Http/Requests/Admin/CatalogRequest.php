<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Catalog\CategoryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or edit (PATCH) a catalog row; rules depend on the {catalog} segment. */
final class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $rules = [
            'name' => [$req, 'string', 'min:2', 'max:'.($this->route('catalog') === 'locations' ? 120 : 80)],
            'slug' => ['sometimes', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ];

        return $rules + match ($this->route('catalog')) {
            'categories' => ['kind' => [$req, Rule::enum(CategoryKind::class)]],
            'locations' => [
                'district' => [$req, 'string', 'max:100'],
                'latitude' => [$req, 'numeric', 'between:-90,90'],
                'longitude' => [$req, 'numeric', 'between:-180,180'],
            ],
            default => [],
        };
    }
}
