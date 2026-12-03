<?php

declare(strict_types=1);

namespace App\Support\Cms;

use App\Enums\Cms\Audience;
use App\Enums\Cms\CategoryScope;
use App\Enums\Cms\PostType;
use App\Models\Cms\Category;
use App\Models\Cms\CmsContent;
use App\Models\Cms\Faq;
use App\Models\Cms\Notice;
use App\Models\Cms\Page;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Cms\Testimonial;
use Illuminate\Validation\Rule;

/**
 * Registry of the list/form CMS modules served by the generic admin CRUD
 * (route segment `/admin/cms/{module}`). Menus, media and enquiries have
 * their own services because their workflows differ.
 *
 * Each case declares its model, validation rules, sanitised rich-text
 * fields, date fields (normalised to UTC), image support, slug source,
 * search columns, allow-listed sorts and filters.
 */
enum CmsModule: string
{
    case Pages = 'pages';
    case Categories = 'categories';
    case Posts = 'posts';
    case Faqs = 'faqs';
    case Notices = 'notices';
    case Sliders = 'sliders';
    case Testimonials = 'testimonials';
    case Popups = 'popups';

    public const string SLUG_REGEX = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** @return class-string<CmsContent> */
    public function model(): string
    {
        return match ($this) {
            self::Pages => Page::class,
            self::Categories => Category::class,
            self::Posts => Post::class,
            self::Faqs => Faq::class,
            self::Notices => Notice::class,
            self::Sliders => Slider::class,
            self::Testimonials => Testimonial::class,
            self::Popups => Popup::class,
        };
    }

    /** Audit action prefix and singular label. */
    public function singular(): string
    {
        return match ($this) {
            self::Pages => 'page',
            self::Categories => 'category',
            self::Posts => 'post',
            self::Faqs => 'faq',
            self::Notices => 'notice',
            self::Sliders => 'slider',
            self::Testimonials => 'testimonial',
            self::Popups => 'popup',
        };
    }

    /**
     * Full-replacement (PUT) rules; the same set is used for create and update.
     *
     * @return array<string, mixed>
     */
    public function rules(?int $ignoreId = null): array
    {
        $bool = ['required', 'boolean'];
        $position = ['nullable', 'integer', 'min:0', 'max:9999'];
        $seo = [
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:300'],
            'seo_keywords' => ['nullable', 'string', 'max:255'],
        ];
        $slug = ['nullable', 'string', 'max:120', 'regex:'.self::SLUG_REGEX];
        $categoryOf = static fn (CategoryScope $scope) => ['nullable', 'integer', Rule::exists('cms_categories', 'id')->where('scope', $scope->value)->whereNull('deleted_at')];

        return match ($this) {
            self::Pages => [
                'title' => ['required', 'string', 'max:160'],
                'slug' => $slug,
                'excerpt' => ['nullable', 'string', 'max:300'],
                'body' => ['required', 'string', 'max:200000'],
                'position' => $position,
                'is_active' => $bool,
            ] + $seo,
            self::Categories => [
                'scope' => ['required', Rule::enum(CategoryScope::class)],
                'name' => ['required', 'string', 'max:120'],
                'slug' => $slug,
                'description' => ['nullable', 'string', 'max:500'],
                'position' => $position,
                'is_active' => $bool,
            ],
            self::Posts => [
                'type' => ['required', Rule::enum(PostType::class)],
                'category_id' => $categoryOf(CategoryScope::Blog),
                'title' => ['required', 'string', 'max:200'],
                'slug' => $slug,
                'excerpt' => ['nullable', 'string', 'max:400'],
                'body' => ['nullable', 'required_without:external_url', 'string', 'max:200000'],
                'external_url' => ['nullable', 'string', new SafeLink(allowInternal: false)],
                'author_name' => ['nullable', 'string', 'max:120'],
                'published_at' => ['nullable', 'date'],
                'is_featured' => $bool,
                'is_active' => $bool,
            ] + $seo,
            self::Faqs => [
                'category_id' => $categoryOf(CategoryScope::Faq),
                'question' => ['required', 'string', 'max:300'],
                'answer' => ['required', 'string', 'max:20000'],
                'position' => $position,
                'is_active' => $bool,
            ],
            self::Notices => [
                'title' => ['required', 'string', 'max:200'],
                'slug' => $slug,
                'body' => ['required', 'string', 'max:50000'],
                'audience' => ['required', Rule::enum(Audience::class)],
                'visible_from' => ['nullable', 'date'],
                'visible_until' => ['nullable', 'date', 'after:visible_from'],
                'is_pinned' => $bool,
                'position' => $position,
                'is_active' => $bool,
            ],
            self::Sliders => [
                'title' => ['required', 'string', 'max:160'],
                'subtitle' => ['nullable', 'string', 'max:300'],
                'button_text' => ['nullable', 'required_with:button_url', 'string', 'max:60'],
                'button_url' => ['nullable', 'string', new SafeLink],
                'new_tab' => $bool,
                'position' => $position,
                'is_active' => $bool,
            ],
            self::Testimonials => [
                'name' => ['required', 'string', 'max:120'],
                'role' => ['nullable', 'string', 'max:120'],
                'quote' => ['required', 'string', 'max:2000'],
                'rating' => ['nullable', 'integer', 'between:1,5'],
                'position' => $position,
                'is_active' => $bool,
            ],
            self::Popups => [
                'title' => ['required', 'string', 'max:160'],
                'body' => ['nullable', 'string', 'max:20000'],
                'button_text' => ['nullable', 'required_with:button_url', 'string', 'max:60'],
                'button_url' => ['nullable', 'string', new SafeLink],
                'audience' => ['required', Rule::enum(Audience::class)],
                'starts_at' => ['nullable', 'date'],
                'ends_at' => ['nullable', 'date', 'after:starts_at'],
                'position' => $position,
                'is_active' => $bool,
            ],
        };
    }

    /** @return list<string> rich-text columns passed through HtmlSanitizer */
    public function htmlFields(): array
    {
        return match ($this) {
            self::Pages, self::Posts, self::Notices, self::Popups => ['body'],
            self::Faqs => ['answer'],
            default => [],
        };
    }

    /** @return list<string> */
    public function dateFields(): array
    {
        return match ($this) {
            self::Posts => ['published_at'],
            self::Notices => ['visible_from', 'visible_until'],
            self::Popups => ['starts_at', 'ends_at'],
            default => [],
        };
    }

    public function hasImage(): bool
    {
        return in_array($this, [self::Posts, self::Sliders, self::Testimonials, self::Popups], true);
    }

    /** Column the slug is generated from; null when the module has no slug. */
    public function slugSource(): ?string
    {
        return match ($this) {
            self::Pages, self::Posts, self::Notices => 'title',
            self::Categories => 'name',
            default => null,
        };
    }

    /** Column that scopes slug uniqueness (posts per type, categories per scope). */
    public function slugScope(): ?string
    {
        return match ($this) {
            self::Posts => 'type',
            self::Categories => 'scope',
            default => null,
        };
    }

    /** @return list<string> */
    public function searchColumns(): array
    {
        return match ($this) {
            self::Pages, self::Posts, self::Notices, self::Sliders, self::Popups => ['title'],
            self::Categories => ['name'],
            self::Faqs => ['question'],
            self::Testimonials => ['name', 'role'],
        };
    }

    /** @return list<string> allow-listed sort columns; the first is the default */
    public function sorts(): array
    {
        return match ($this) {
            self::Posts => ['published_at', 'title', 'created_at', 'updated_at', 'views'],
            self::Notices => ['position', 'visible_from', 'title', 'created_at', 'updated_at'],
            self::Popups => ['position', 'starts_at', 'title', 'created_at', 'updated_at'],
            self::Pages => ['position', 'title', 'created_at', 'updated_at', 'views'],
            self::Categories => ['position', 'name', 'created_at'],
            self::Faqs => ['position', 'question', 'created_at'],
            self::Sliders => ['position', 'title', 'created_at'],
            self::Testimonials => ['position', 'name', 'rating', 'created_at'],
        };
    }

    public function defaultDirection(): string
    {
        return $this === self::Posts ? 'desc' : 'asc';
    }

    /** @return array<string, mixed> allow-listed exact-match list filters and their rules */
    public function filters(): array
    {
        $common = ['is_active' => ['nullable', 'boolean']];

        return $common + match ($this) {
            self::Posts => ['type' => ['nullable', Rule::enum(PostType::class)], 'category_id' => ['nullable', 'integer']],
            self::Categories => ['scope' => ['nullable', Rule::enum(CategoryScope::class)]],
            self::Faqs => ['category_id' => ['nullable', 'integer']],
            self::Notices, self::Popups => ['audience' => ['nullable', Rule::enum(Audience::class)]],
            default => [],
        };
    }

    /** @return list<string> eager loads for lists and detail */
    public function with(): array
    {
        return in_array($this, [self::Posts, self::Faqs], true) ? ['category'] : [];
    }
}
