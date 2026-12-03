<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Enums\Cms\Audience;
use App\Models\Cms\Media;
use App\Models\Cms\Notice;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Rbac\Role;
use App\Support\Cms\CmsImageStore;
use Database\Seeders\CmsSeeder;
use Database\Seeders\CmsStarterContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Public gallery, footer notices and starter content (owner request 2026-12-03). */
final class CmsGalleryAndNoticesTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CmsImageStore::DISK);
    }

    private function media(string $title, bool $inGallery, int $position = 0): Media
    {
        $media = new Media;
        $media->forceFill([
            'title' => $title, 'alt_text' => "Alt {$title}", 'path' => 'cms/2026/12/'.md5($title).'.webp', 'mime' => 'image/webp',
            'size_bytes' => 10, 'width' => 4, 'height' => 3, 'in_gallery' => $inGallery, 'gallery_position' => $position,
        ])->save();

        return $media;
    }

    public function test_gallery_lists_only_chosen_images_in_order_with_site_relative_urls(): void
    {
        $this->media('Hidden', false);
        $this->media('Second', true, 2);
        $this->media('First', true, 1);

        $this->getJson($this->userUrl('api/v1/public/cms/gallery'))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.title', 'First')
            ->assertJsonPath('data.1.title', 'Second')
            ->assertJsonPath('data.0.alt', 'Alt First')
            ->assertJsonMissing(['title' => 'Hidden'])
            ->assertJson(fn ($json) => $json->where('data.0.url', fn (string $url) => str_starts_with($url, '/storage/cms/'))->etc());

        $this->get($this->userUrl('/gallery'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('public/cms/Gallery'));
    }

    public function test_staff_toggle_gallery_visibility_and_the_public_cache_refreshes(): void
    {
        $media = $this->media('Trail', false);
        $this->getJson($this->userUrl('api/v1/public/cms/gallery'))->assertJsonPath('meta.total', 0);

        [$manager, $secret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($manager, $secret);
        $this->putJson($this->adminUrl("api/v1/admin/cms/media/{$media->id}"), ['title' => 'Trail', 'in_gallery' => true, 'gallery_position' => 3])
            ->assertOk()->assertJsonPath('data.in_gallery', true)->assertJsonPath('data.gallery_position', 3);
        // Omitting the flag keeps it (title-only edits do not unpublish).
        $this->putJson($this->adminUrl("api/v1/admin/cms/media/{$media->id}"), ['title' => 'Trail view'])->assertOk()->assertJsonPath('data.in_gallery', true);

        $this->getJson($this->userUrl('api/v1/public/cms/gallery'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Trail view');
    }

    public function test_footer_notices_are_shared_per_audience(): void
    {
        $make = static function (string $title, Audience $audience, bool $active = true): void {
            (new Notice)->forceFill(['title' => $title, 'slug' => str($title)->slug()->toString(), 'body' => '<p>x</p>', 'audience' => $audience, 'is_active' => $active])->save();
        };
        $make('For everyone', Audience::All);
        $make('Members only', Audience::Members);
        $make('Visitors only', Audience::Public);
        $make('Switched off', Audience::All, false);

        $titles = fn (AssertableInertia $p, array $expected) => $p->where('footerNotices', fn ($notices) => collect($notices)->pluck('title')->sort()->values()->all() === $expected);

        $this->get($this->userUrl('/'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $titles($p, ['For everyone', 'Visitors only']));

        $this->signedInUser();
        $this->get($this->userUrl('/faqs'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $titles($p, ['For everyone', 'Members only']));
    }

    public function test_starter_content_fills_every_section_once_and_never_overwrites(): void
    {
        $this->seed([CmsSeeder::class, CmsStarterContentSeeder::class]);

        $this->assertSame(3, Slider::query()->count());
        $this->assertSame(2, Popup::query()->count());
        $this->assertSame(5, Post::query()->count());
        $this->assertSame(6, Media::query()->where('in_gallery', true)->count());
        $this->assertSame(3, Notice::query()->count());
        Storage::disk(CmsImageStore::DISK)->assertExists(Slider::query()->value('image_path'));

        Slider::query()->first()->forceFill(['title' => 'Edited by staff'])->save();
        $this->seed(CmsStarterContentSeeder::class);

        $this->assertSame(3, Slider::query()->count());
        $this->assertSame(1, Slider::query()->where('title', 'Edited by staff')->count());
        $this->assertSame(5, Post::query()->count());

        $this->getJson($this->userUrl('api/v1/public/cms/home'))->assertOk()
            ->assertJsonCount(3, 'data.sliders')->assertJsonCount(3, 'data.blog')->assertJsonCount(2, 'data.news');
        $this->getJson($this->userUrl('api/v1/public/cms/popups'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Welcome to SathiConnect');
    }
}
