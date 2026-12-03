<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Enums\Cms\MenuLinkType;
use App\Support\Cms\SafeLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['required', 'boolean'],
            'items' => ['present', 'array', 'max:20'],
            'items.*.label' => ['required', 'string', 'max:80'],
            'items.*.link_type' => ['required', Rule::enum(MenuLinkType::class)],
            'items.*.page_id' => ['nullable', 'integer', Rule::exists('cms_pages', 'id')->whereNull('deleted_at')],
            'items.*.url' => ['nullable', 'string', 'max:500'],
            'items.*.new_tab' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            foreach ((array) $this->input('items', []) as $i => $item) {
                $type = MenuLinkType::tryFrom((string) ($item['link_type'] ?? ''));
                $url = (string) ($item['url'] ?? '');
                match ($type) {
                    MenuLinkType::Page => empty($item['page_id']) ? $v->errors()->add("items.{$i}.page_id", 'Choose a page.') : null,
                    MenuLinkType::Internal => SafeLink::isInternal($url) ? null : $v->errors()->add("items.{$i}.url", 'Use a site path starting with "/".'),
                    MenuLinkType::External => SafeLink::isExternal($url) ? null : $v->errors()->add("items.{$i}.url", 'Use an https:// link.'),
                    null => null,
                };
            }
        }];
    }
}
