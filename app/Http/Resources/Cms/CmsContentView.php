<?php

declare(strict_types=1);

namespace App\Http\Resources\Cms;

use App\Models\Cms\Category;
use App\Models\Cms\CmsContent;
use App\Models\Cms\Faq;
use App\Models\Cms\Notice;
use App\Models\Cms\Page;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Cms\Testimonial;
use App\Support\Cms\CmsImageStore;
use App\Support\Cms\CmsModule;
use App\Support\Cms\HtmlSanitizer;
use DateTimeInterface;

/**
 * Admin and public projections of CMS content. Public views never include
 * staff ids, inactive state or SEO internals beyond what the page renders.
 */
final class CmsContentView
{
    /** @return array<string, mixed> every editable field + audit metadata */
    public static function admin(CmsModule $module, CmsContent $model): array
    {
        $data = ['id' => $model->id];
        foreach (array_keys($module->rules()) as $field) {
            $value = $model->getAttribute($field);
            $data[$field] = match (true) {
                $value instanceof \BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
                default => $value,
            };
        }
        if ($module->slugSource() !== null) {
            $data['slug'] = $model->getAttribute('slug');
        }
        if ($module->hasImage()) {
            $data['image_url'] = CmsImageStore::url($model->getAttribute('image_path'));
        }
        if (in_array('category', $module->with(), true)) {
            $category = $model->getRelation('category');
            $data['category'] = $category instanceof Category ? ['id' => $category->id, 'name' => $category->name] : null;
        }
        if (array_key_exists('views', $model->getAttributes())) {
            $data['views'] = (int) $model->getAttribute('views');
        }
        $data['created_at'] = $model->created_at?->toIso8601String();
        $data['updated_at'] = $model->updated_at?->toIso8601String();

        return $data;
    }

    /** @return array<string, mixed> */
    public static function page(Page $page): array
    {
        return [
            'title' => $page->title,
            'slug' => $page->slug,
            'excerpt' => $page->excerpt,
            'body' => $page->body,
            'seo' => self::seo($page->seo_title ?? $page->title, $page->seo_description ?? $page->excerpt ?? HtmlSanitizer::text($page->body, 160), $page->seo_keywords),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function postSummary(Post $post): array
    {
        return [
            'id' => $post->id,
            'type' => $post->type->value,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?? HtmlSanitizer::text($post->body, 200),
            'image_url' => CmsImageStore::url($post->image_path),
            'external_url' => $post->external_url,
            'author_name' => $post->author_name,
            'category' => $post->relationLoaded('category') && $post->category ? ['name' => $post->category->name, 'slug' => $post->category->slug] : null,
            'is_featured' => $post->is_featured,
            'published_at' => $post->published_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function post(Post $post): array
    {
        return self::postSummary($post) + [
            'body' => $post->body,
            'seo' => self::seo($post->seo_title ?? $post->title, $post->seo_description ?? $post->excerpt ?? HtmlSanitizer::text($post->body, 160), $post->seo_keywords),
        ];
    }

    /** @return array<string, mixed> */
    public static function faq(Faq $faq): array
    {
        return ['id' => $faq->id, 'question' => $faq->question, 'answer' => $faq->answer];
    }

    /** @return array<string, mixed> */
    public static function notice(Notice $notice, bool $withBody = true): array
    {
        return [
            'id' => $notice->id,
            'title' => $notice->title,
            'slug' => $notice->slug,
            'summary' => HtmlSanitizer::text($notice->body, 200),
            'is_pinned' => $notice->is_pinned,
            'published_at' => ($notice->visible_from ?? $notice->created_at)?->toIso8601String(),
        ] + ($withBody ? ['body' => $notice->body] : []);
    }

    /** @return array<string, mixed> */
    public static function slider(Slider $slider): array
    {
        return [
            'id' => $slider->id,
            'title' => $slider->title,
            'subtitle' => $slider->subtitle,
            'image_url' => CmsImageStore::url($slider->image_path),
            'button_text' => $slider->button_text,
            'button_url' => $slider->button_url,
            'new_tab' => $slider->new_tab,
        ];
    }

    /** @return array<string, mixed> */
    public static function testimonial(Testimonial $t): array
    {
        return ['id' => $t->id, 'name' => $t->name, 'role' => $t->role, 'quote' => $t->quote, 'rating' => $t->rating, 'image_url' => CmsImageStore::url($t->image_path)];
    }

    /** @return array<string, mixed> */
    public static function popup(Popup $popup): array
    {
        return [
            'id' => $popup->id,
            'title' => $popup->title,
            'body' => $popup->body,
            'image_url' => CmsImageStore::url($popup->image_path),
            'button_text' => $popup->button_text,
            'button_url' => $popup->button_url,
            // Changes whenever the popup is edited, so an edited popup shows again.
            'key' => $popup->id.'-'.$popup->updated_at?->getTimestamp(),
        ];
    }

    /** @return array{title: string, description: ?string, keywords: ?string} */
    private static function seo(string $title, ?string $description, ?string $keywords): array
    {
        return ['title' => $title, 'description' => $description, 'keywords' => $keywords];
    }
}
