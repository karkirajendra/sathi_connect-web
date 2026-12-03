<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Models\AdminUser\AdminUser;
use App\Models\Audit\AuditLog;
use App\Models\Cms\Enquiry;
use App\Models\Cms\Page;
use App\Models\Cms\Slider;
use App\Models\Rbac\Role;
use App\Notifications\Cms\EnquiryReceivedNotification;
use App\Notifications\Cms\EnquiryReplyNotification;
use App\Support\Cms\CmsImageStore;
use Database\Seeders\CmsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Website CMS (owner decision 2026-12-03). */
final class CmsContentTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake(CmsImageStore::DISK);
    }

    private function manager(): AdminUser
    {
        [$manager, $secret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($manager, $secret);

        return $manager;
    }

    public function test_cms_requires_cms_manage_permission(): void
    {
        [$moderator, $secret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($moderator, $secret);

        $this->getJson($this->adminUrl('api/v1/admin/cms/pages'))->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/cms/enquiries'))->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/cms/unknown'))->assertNotFound();
    }

    public function test_pages_are_sanitised_slugged_audited_and_published_when_active(): void
    {
        $manager = $this->manager();
        $payload = [
            'title' => 'Community Guidelines',
            'body' => '<p onclick="steal()">Be kind.<script>alert(1)</script> <a href="javascript:alert(1)">x</a> <img src="https://tracker.test/p.gif"></p>',
            'is_active' => true,
        ];

        $id = $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), $payload)->assertCreated()
            ->assertJsonPath('data.slug', 'community-guidelines')->json('data.id');
        $body = Page::query()->findOrFail($id)->body;
        $this->assertStringNotContainsString('script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringNotContainsString('tracker.test', $body);

        // Same title → unique slug; explicit slug wins.
        $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), $payload)->assertCreated()->assertJsonPath('data.slug', 'community-guidelines-2');
        $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), $payload + ['slug' => 'Bad Slug!'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        // Content that sanitises to nothing is rejected.
        $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), ['body' => '<script>x</script>'] + $payload)->assertUnprocessable();

        $audit = AuditLog::query()->where('action', 'cms.page.created')->where('actor_admin_user_id', $manager->id)->firstOrFail();
        $this->assertStringNotContainsString('Be kind', (string) json_encode($audit->safe_changes), 'audit lists field names, not content');

        $this->getJson($this->userUrl('api/v1/public/cms/pages/community-guidelines'))->assertOk()
            ->assertJsonPath('data.title', 'Community Guidelines')->assertJsonPath('data.seo.title', 'Community Guidelines');

        // Editing keeps the slug; deactivating hides it publicly.
        $this->postJson($this->adminUrl("api/v1/admin/cms/pages/{$id}"), ['title' => 'Guidelines', 'is_active' => false] + $payload)
            ->assertOk()->assertJsonPath('data.slug', 'community-guidelines');
        $this->getJson($this->userUrl('api/v1/public/cms/pages/community-guidelines'))->assertNotFound();

        $this->deleteJson($this->adminUrl("api/v1/admin/cms/pages/{$id}"))->assertNoContent();
        $this->assertSoftDeleted('cms_pages', ['id' => $id]);
    }

    public function test_posts_publish_by_date_and_type_with_safe_links(): void
    {
        $this->manager();
        $base = ['type' => 'blog', 'title' => 'Five easy hikes', 'body' => '<p>Trails.</p>', 'is_featured' => false, 'is_active' => true];

        $this->postJson($this->adminUrl('api/v1/admin/cms/posts'), $base + ['published_at' => now()->subHour()->toIso8601String()])->assertCreated();
        $this->postJson($this->adminUrl('api/v1/admin/cms/posts'), ['title' => 'Scheduled'] + $base + ['published_at' => now()->addDay()->toIso8601String()])->assertCreated();
        $this->postJson($this->adminUrl('api/v1/admin/cms/posts'), ['type' => 'news', 'title' => 'Press', 'body' => null, 'external_url' => 'javascript:alert(1)'] + $base)
            ->assertUnprocessable()->assertJsonValidationErrors('external_url');
        $this->postJson($this->adminUrl('api/v1/admin/cms/posts'), ['type' => 'news', 'title' => 'Press', 'body' => null, 'external_url' => 'https://example.org/story', 'published_at' => now()->toIso8601String()] + $base)
            ->assertCreated();

        $this->getJson($this->adminUrl('api/v1/admin/cms/posts?type=blog&sort=title&direction=asc'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Five easy hikes');
        $this->getJson($this->adminUrl('api/v1/admin/cms/posts?sort=password'))->assertUnprocessable();

        $blog = $this->getJson($this->userUrl('api/v1/public/cms/posts/blog'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->userUrl('api/v1/public/cms/posts/blog/'.$blog->json('data.0.slug')))->assertOk()->assertJsonPath('data.body', '<p>Trails.</p>');
        $this->getJson($this->userUrl('api/v1/public/cms/posts/blog/scheduled'))->assertNotFound();
        $this->getJson($this->userUrl('api/v1/public/cms/posts/news'))->assertOk()->assertJsonPath('data.0.external_url', 'https://example.org/story');
    }

    public function test_slider_images_are_reencoded_and_replaced(): void
    {
        $this->manager();
        $fields = ['title' => 'Find your sathi', 'button_text' => 'Explore', 'button_url' => '/app/explore', 'new_tab' => '0', 'is_active' => '1'];

        $id = $this->post($this->adminUrl('api/v1/admin/cms/sliders'), $fields + ['image' => UploadedFile::fake()->image('hero.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
        $first = Slider::query()->findOrFail($id)->image_path;
        $this->assertStringEndsWith('.webp', $first);
        Storage::disk(CmsImageStore::DISK)->assertExists($first);

        $this->post($this->adminUrl("api/v1/admin/cms/sliders/{$id}"), $fields + ['image' => UploadedFile::fake()->image('hero2.png', 800, 400)], ['Accept' => 'application/json'])->assertOk();
        Storage::disk(CmsImageStore::DISK)->assertMissing($first);

        $this->postJson($this->adminUrl('api/v1/admin/cms/sliders'), ['button_url' => '//evil.test'] + $fields)->assertUnprocessable()->assertJsonValidationErrors('button_url');

        $this->getJson($this->userUrl('api/v1/public/cms/home'))->assertOk()->assertJsonPath('data.sliders.0.title', 'Find your sathi')->assertJsonPath('data.sliders.0.button_url', '/app/explore');
    }

    public function test_notices_and_popups_respect_audience_and_window(): void
    {
        $this->manager();
        $notice = fn (string $title, string $audience, array $extra = []) => $this->postJson($this->adminUrl('api/v1/admin/cms/notices'), $extra + [
            'title' => $title, 'body' => '<p>Text</p>', 'audience' => $audience, 'is_pinned' => false, 'is_active' => true,
        ])->assertCreated();
        $notice('For everyone', 'all');
        $notice('Members only', 'members');
        $notice('Visitors only', 'public');
        $notice('Expired', 'all', ['visible_from' => now()->subDays(3)->toIso8601String(), 'visible_until' => now()->subDay()->toIso8601String()]);
        $this->postJson($this->adminUrl('api/v1/admin/cms/notices'), [
            'title' => 'Bad window', 'body' => '<p>x</p>', 'audience' => 'all', 'is_pinned' => false, 'is_active' => true,
            'visible_from' => now()->toIso8601String(), 'visible_until' => now()->subDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('visible_until');

        $this->postJson($this->adminUrl('api/v1/admin/cms/popups'), [
            'title' => 'Verify to join', 'body' => '<p>Verify once.</p>', 'button_text' => 'Verify', 'button_url' => '/app/verification',
            'audience' => 'members', 'is_active' => true,
        ])->assertCreated();

        $titles = fn () => array_column($this->getJson($this->userUrl('api/v1/public/cms/notices'))->assertOk()->json('data'), 'title');

        // Guest (no user session on the portal).
        $this->assertEqualsCanonicalizing(['For everyone', 'Visitors only'], $titles());
        $this->getJson($this->userUrl('api/v1/public/cms/popups'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->userUrl('api/v1/public/cms/notices/members-only'))->assertNotFound();

        $this->loginAs($this->member('member@example.test'));
        $this->assertEqualsCanonicalizing(['For everyone', 'Members only'], $titles());
        $this->getJson($this->userUrl('api/v1/public/cms/popups'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.button_url', '/app/verification');
        $this->getJson($this->userUrl('api/v1/public/cms/notices/members-only'))->assertOk()->assertJsonPath('data.body', '<p>Text</p>');
    }

    public function test_menus_validate_links_and_are_shared_with_pages(): void
    {
        $this->manager();
        $page = $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), ['title' => 'About us', 'body' => '<p>Hi</p>', 'is_active' => true])->json('data');

        $this->putJson($this->adminUrl('api/v1/admin/cms/menus/header'), ['name' => 'Main', 'is_active' => true, 'items' => [
            ['label' => 'Bad', 'link_type' => 'external', 'url' => 'javascript:alert(1)'],
            ['label' => 'Bad2', 'link_type' => 'internal', 'url' => '//evil.test'],
            ['label' => 'Bad3', 'link_type' => 'page'],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['items.0.url', 'items.1.url', 'items.2.page_id']);

        $this->putJson($this->adminUrl('api/v1/admin/cms/menus/header'), ['name' => 'Main', 'is_active' => true, 'items' => [
            ['label' => 'About', 'link_type' => 'page', 'page_id' => $page['id']],
            ['label' => 'Explore', 'link_type' => 'internal', 'url' => '/app/explore'],
            ['label' => 'Partner', 'link_type' => 'external', 'url' => 'https://example.org', 'new_tab' => true],
        ]])->assertOk()->assertJsonCount(3, 'data.items');

        $this->get($this->userUrl('/'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('menus.header.0.href', '/pages/'.$page['slug'])
            ->where('menus.header.2.new_tab', true)
            ->where('menus.footer', [])
            ->where('cmsPages', []));

        // An active page with a built-in slug replaces that built-in page.
        $this->postJson($this->adminUrl('api/v1/admin/cms/pages'), ['title' => 'About SathiConnect', 'slug' => 'about', 'body' => '<p>Our story</p>', 'is_active' => true])->assertCreated();
        $this->get($this->userUrl('/about'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('public/About')->where('cmsPages', ['about']));
    }

    public function test_enquiries_flow_without_personal_data_in_audit(): void
    {
        [$manager, $secret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $form = ['name' => 'Asha Gurung', 'email' => 'Asha@Example.test', 'phone' => '9841000003', 'subject' => 'Group hikes', 'message' => 'Do you run hikes for schools?'];

        $this->postJson($this->userUrl('api/v1/public/cms/enquiries'), $form + ['website' => 'spam.example'])->assertUnprocessable();
        $this->postJson($this->userUrl('api/v1/public/cms/enquiries'), $form)->assertCreated();
        $enquiry = Enquiry::query()->firstOrFail();
        $this->assertSame('asha@example.test', $enquiry->email);
        $this->assertSame('+9779841000003', $enquiry->phone);
        Notification::assertSentTo($manager, EnquiryReceivedNotification::class);

        $this->loginAdmin($manager, $secret);
        $this->getJson($this->adminUrl('api/v1/admin/cms/enquiries?status=new'))->assertOk()->assertJsonPath('unread', 1)->assertJsonMissingPath('data.0.message');
        $this->getJson($this->adminUrl("api/v1/admin/cms/enquiries/{$enquiry->id}"))->assertOk()->assertJsonPath('data.status', 'read')->assertJsonPath('data.message', 'Do you run hikes for schools?');
        $this->postJson($this->adminUrl("api/v1/admin/cms/enquiries/{$enquiry->id}/reply"), ['message' => 'Yes — send us the dates.'])->assertOk()->assertJsonPath('data.status', 'replied');
        Notification::assertSentTo(new AnonymousNotifiable, EnquiryReplyNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'asha@example.test');

        $logged = (string) json_encode(AuditLog::query()->where('action', 'like', 'cms.enquiry.%')->pluck('safe_changes'));
        foreach (['Asha', 'asha@example.test', 'schools', 'send us'] as $secretValue) {
            $this->assertStringNotContainsString($secretValue, $logged);
        }
    }

    public function test_media_library_upload_and_delete(): void
    {
        $this->manager();
        $media = $this->post($this->adminUrl('api/v1/admin/cms/media'), ['file' => UploadedFile::fake()->image('trail.jpg', 3000, 2000), 'alt_text' => 'Trail'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.width', 2400)->assertJsonPath('data.mime', 'image/webp')->json('data');
        $this->post($this->adminUrl('api/v1/admin/cms/media'), ['file' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->getJson($this->adminUrl('api/v1/admin/cms/media?q=trail'))->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson($this->adminUrl("api/v1/admin/cms/media/{$media['id']}"))->assertNoContent();
        $this->assertCount(0, Storage::disk(CmsImageStore::DISK)->allFiles('cms'));
    }

    public function test_seeded_faqs_and_menus_are_public(): void
    {
        $this->seed(CmsSeeder::class);
        $this->seed(CmsSeeder::class); // idempotent

        $this->getJson($this->userUrl('api/v1/public/cms/faqs'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.category', 'Getting started');
        $this->getJson($this->userUrl('api/v1/public/cms/notices'))->assertOk()->assertJsonCount(1, 'data');
    }
}
