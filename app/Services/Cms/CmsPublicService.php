<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\Enums\Cms\CategoryScope;
use App\Enums\Cms\PostType;
use App\Exceptions\ApiException;
use App\Http\Resources\Cms\CmsContentView as View;
use App\Models\Cms\Category;
use App\Models\Cms\Faq;
use App\Models\Cms\Media;
use App\Models\Cms\Notice;
use App\Models\Cms\Page;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Cms\Testimonial;
use App\Support\Cms\CmsImageStore;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public website reads. Only active content is returned; posts must be
 * published, notices/popups must be inside their window and match the
 * visitor's audience (signed in or not). Stable payloads are cached
 * (CmsCache); time-windowed lists are queried live.
 */
final class CmsPublicService
{
    public function __construct(private readonly CmsCache $cache) {}

    /** @return array<string, mixed> */
    public function page(string $slug): array
    {
        return $this->cache->remember('page.'.md5($slug), function () use ($slug): ?array {
            $page = Page::query()->active()->where('slug', $slug)->first();

            return $page ? View::page($page) : null;
        }) ?? throw $this->notFound();
    }

    /** Built-in info pages that have an active CMS replacement (shared with every page). */
    public const array OVERRIDABLE = ['about', 'safety', 'privacy', 'terms'];

    /** @return list<string> */
    public function overriddenPages(): array
    {
        return $this->cache->remember('overrides', fn (): array => Page::query()->active()
            ->whereIn('slug', self::OVERRIDABLE)->pluck('slug')->all());
    }

    /** @return LengthAwarePaginator<int, Post> */
    public function posts(PostType $type, ?string $category, ?string $q, int $perPage): LengthAwarePaginator
    {
        $like = filled($q) ? '%'.addcslashes(trim((string) $q), '%_\\').'%' : null;

        return Post::query()->published()->with('category')
            ->where('type', $type)
            ->when($category, fn ($query) => $query->whereHas('category', fn ($c) => $c->where('slug', $category)->where('is_active', true)))
            ->when($like, fn ($query) => $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)))
            ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /** @return array<string, mixed> */
    public function post(PostType $type, string $slug): array
    {
        $post = Post::query()->published()->with('category')->where('type', $type)->where('slug', $slug)->first() ?? throw $this->notFound();
        Post::query()->whereKey($post->id)->increment('views');

        return View::post($post);
    }

    /** @return list<array{name: string, slug: string}> */
    public function categories(CategoryScope $scope): array
    {
        return $this->cache->remember('categories.'.$scope->value, fn (): array => Category::query()->active()
            ->where('scope', $scope)->orderBy('position')->orderBy('name')
            ->get()->map(fn (Category $c) => ['name' => $c->name, 'slug' => $c->slug])->all());
    }

    /** @return list<array{category: ?string, items: list<array<string, mixed>>}> FAQs grouped by active category */
    public function faqs(): array
    {
        return $this->cache->remember('faqs', function (): array {
            $faqs = Faq::query()->active()
                ->with(['category' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('position')->orderBy('id')->get();
            $groups = [];
            foreach ($faqs as $faq) {
                $key = $faq->category ? $faq->category->position.'|'.$faq->category->name : '~';
                $groups[$key]['category'] = $faq->category?->name;
                $groups[$key]['items'][] = View::faq($faq);
            }
            ksort($groups, SORT_NATURAL);

            return array_values($groups);
        });
    }

    /** @return LengthAwarePaginator<int, Notice> */
    public function notices(bool $member, int $perPage): LengthAwarePaginator
    {
        return Notice::query()->visibleTo($member)
            ->orderByDesc('is_pinned')->orderBy('position')->orderByDesc('visible_from')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /** @return array<string, mixed> */
    public function notice(bool $member, string $slug): array
    {
        return View::notice(Notice::query()->visibleTo($member)->where('slug', $slug)->first() ?? throw $this->notFound());
    }

    /** @return list<array<string, mixed>> */
    public function popups(bool $member): array
    {
        return Popup::query()->visibleTo($member)->orderBy('position')->orderByDesc('id')->limit(3)->get()
            ->map(fn (Popup $p) => View::popup($p))->all();
    }

    /**
     * Latest notices for footers (title + link only), per audience.
     *
     * @return list<array{title: string, slug: string, is_pinned: bool, published_at: string|null}>
     */
    public function latestNotices(bool $member, int $limit = 3): array
    {
        return $this->cache->remember('notices.latest.'.($member ? 'm' : 'p').".{$limit}", fn (): array => Notice::query()->visibleTo($member)
            ->orderByDesc('is_pinned')->orderBy('position')->orderByDesc('visible_from')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (Notice $n): array => [
                'title' => $n->title,
                'slug' => $n->slug,
                'is_pinned' => (bool) $n->is_pinned,
                'published_at' => ($n->visible_from ?? $n->created_at)?->toIso8601String(),
            ])->all());
    }

    /**
     * Public gallery: media library images staff marked "show in gallery".
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function gallery(int $page, int $perPage): array
    {
        return $this->cache->remember("gallery.{$page}.{$perPage}", function () use ($page, $perPage): array {
            $result = Media::query()->where('in_gallery', true)->orderBy('gallery_position')->orderByDesc('id')
                ->paginate($perPage, ['*'], 'page', $page);

            return [
                'data' => $result->getCollection()->map(fn (Media $m): array => [
                    'id' => $m->id,
                    'title' => $m->title,
                    'alt' => $m->alt_text ?: $m->title,
                    'url' => CmsImageStore::url($m->path),
                    'width' => $m->width,
                    'height' => $m->height,
                ])->values()->all(),
                'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'per_page' => $result->perPage(), 'total' => $result->total()],
            ];
        });
    }

    /** @return array<string, mixed> sliders, testimonials, latest posts for the home page */
    public function home(): array
    {
        return $this->cache->remember('home', fn (): array => [
            'sliders' => Slider::query()->active()->orderBy('position')->orderBy('id')->limit(8)->get()->map(fn (Slider $s) => View::slider($s))->all(),
            'testimonials' => Testimonial::query()->active()->orderBy('position')->orderBy('id')->limit(9)->get()->map(fn (Testimonial $t) => View::testimonial($t))->all(),
            'blog' => Post::query()->published()->with('category')->where('type', PostType::Blog)->orderByDesc('is_featured')->orderByDesc('published_at')->limit(3)->get()->map(fn (Post $p) => View::postSummary($p))->all(),
            'news' => Post::query()->published()->with('category')->where('type', PostType::News)->orderByDesc('published_at')->limit(3)->get()->map(fn (Post $p) => View::postSummary($p))->all(),
        ]);
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}
