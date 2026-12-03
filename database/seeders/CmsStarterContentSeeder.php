<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Cms\Audience;
use App\Enums\Cms\CategoryScope;
use App\Enums\Cms\PostType;
use App\Models\Cms\Category;
use App\Models\Cms\Media;
use App\Models\Cms\Notice;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Cms\Testimonial;
use App\Services\Cms\CmsCache;
use App\Support\Cms\CmsImageStore;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Starter website content so a fresh install shows every public section:
 * home slides, a welcome popup per audience, notices, blog/news posts and a
 * small gallery. Images are generated illustrations (mountain landscapes in
 * the brand colours), not photos of real people or places.
 *
 * Idempotent per module: a module that already has rows (even deleted ones)
 * is left alone, so staff edits are never overwritten. Sample testimonials
 * are added only outside production and are labelled as samples.
 */
final class CmsStarterContentSeeder extends Seeder
{
    /** @var array<string, array{0: array{int,int,int}, 1: array{int,int,int}, 2: array{int,int,int}}> sky top, sky bottom, mountains */
    private const array PALETTES = [
        'dawn' => [[16, 78, 64], [251, 191, 36], [6, 46, 38]],
        'teal' => [[13, 148, 136], [204, 251, 241], [17, 94, 89]],
        'dusk' => [[49, 46, 129], [244, 114, 182], [30, 27, 75]],
        'forest' => [[6, 95, 70], [167, 243, 208], [2, 44, 34]],
        'sunset' => [[154, 52, 18], [253, 186, 116], [67, 20, 7]],
        'sky' => [[3, 105, 161], [186, 230, 253], [12, 74, 110]],
    ];

    public function __construct(private readonly CmsImageStore $images) {}

    public function run(): void
    {
        $this->sliders();
        $this->popups();
        $this->notices();
        $this->posts();
        $this->gallery();
        if (! app()->isProduction()) {
            $this->sampleTestimonials();
        }
        app(CmsCache::class)->bump();
    }

    private function sliders(): void
    {
        if (Slider::query()->withTrashed()->exists()) {
            return;
        }
        $slides = [
            ['Morning walks, never alone', 'Join neighbours for sunrise walks around Ratna Park, Swayambhu and Patan — or host your own.', 'Explore plans', '/app/explore', 'dawn'],
            ['Share the ride, split nothing', 'Free carpools along the same route. No fares, no commissions — just fewer empty seats.', 'Find a ride', '/app/rides', 'sky'],
            ['Trek with people you can trust', 'Every member is identity-verified by staff before hosting or joining a trip.', 'How we keep you safe', '/safety', 'sunset'],
        ];
        foreach ($slides as $i => [$title, $subtitle, $button, $url, $palette]) {
            (new Slider)->forceFill([
                'title' => $title, 'subtitle' => $subtitle, 'button_text' => $button, 'button_url' => $url,
                'image_path' => $this->illustration($palette, 1600, 700, $i), 'new_tab' => false, 'position' => $i, 'is_active' => true,
            ])->save();
        }
    }

    private function popups(): void
    {
        if (Popup::query()->withTrashed()->exists()) {
            return;
        }
        (new Popup)->forceFill([
            'title' => 'Welcome to SathiConnect',
            'body' => '<p>Find companions for walks, hikes, trips and free shared rides in the Kathmandu Valley. Creating an account is free.</p>',
            'button_text' => 'Create your free account', 'button_url' => '/register',
            'image_path' => $this->illustration('forest', 1200, 520, 7),
            'audience' => Audience::Public, 'position' => 0, 'is_active' => true,
        ])->save();
        (new Popup)->forceFill([
            'title' => 'New: search places on the map',
            'body' => '<p>When choosing a meeting point, search a town or landmark and we will list the nearest public meeting points.</p>',
            'button_text' => 'Host an activity', 'button_url' => '/app/activities/create',
            'audience' => Audience::Members, 'position' => 1, 'is_active' => true,
        ])->save();
    }

    private function notices(): void
    {
        $notices = [
            ['Monsoon hiking advisory', 'monsoon-hiking-advisory', '<p>Trails around Shivapuri and Nagarkot can be slippery after rain. Hosts: share a weather check in the group chat the evening before, and members: carry rain gear and leeches socks.</p>', Audience::All, false],
            ['Verify once, join everything', 'verify-once-join-everything', '<p>Identity verification is reviewed by staff, usually within one working day. Until then you can browse plans and people.</p>', Audience::Members, false],
        ];
        foreach ($notices as $i => [$title, $slug, $body, $audience, $pinned]) {
            if (Notice::query()->withTrashed()->where('slug', $slug)->exists()) {
                continue;
            }
            (new Notice)->forceFill([
                'title' => $title, 'slug' => $slug, 'body' => $body, 'audience' => $audience,
                'visible_from' => now()->subDays(2 - $i), 'is_pinned' => $pinned, 'position' => $i + 1, 'is_active' => true,
            ])->save();
        }
    }

    private function posts(): void
    {
        if (Post::query()->withTrashed()->exists()) {
            return;
        }
        $guides = Category::query()->where('scope', CategoryScope::Blog)->where('slug', 'guides')->first();
        if ($guides === null) {
            $guides = new Category;
            $guides->forceFill(['scope' => CategoryScope::Blog, 'name' => 'Guides', 'slug' => 'guides', 'position' => 0, 'is_active' => true])->save();
        }

        $posts = [
            [PostType::Blog, 'Five rules for meeting a new Sathi safely', 'five-rules-for-meeting-safely', 'Public places, a shared plan and a quick check-in: simple habits that make first meetups easy.', '<p>Meeting someone new for a walk or a trek should feel easy. These habits help:</p><ol><li><strong>Meet at a public meeting point.</strong> Every plan on SathiConnect starts at a listed public place.</li><li><strong>Keep plans in the group chat.</strong> Changes are visible to everyone who joined.</li><li><strong>Tell a friend.</strong> Share the plan link with someone who is not coming.</li><li><strong>Trust your instincts.</strong> You can leave a plan at any time.</li><li><strong>Report and block</strong> anyone who makes you uncomfortable — moderators review every report.</li></ol>', 'teal', true, 3],
            [PostType::Blog, 'How matching works (no black box)', 'how-matching-works', 'Shared interests, distance, free time and budget — and why every suggestion tells you its reasons.', '<p>SathiConnect suggests people and plans using four signals: <strong>shared interests</strong> (Jaccard similarity), <strong>distance</strong> between public areas (Haversine), <strong>overlapping free time</strong> and <strong>budget fit</strong>. Each suggestion shows the reasons and any signal that was missing, so you can judge it yourself.</p>', 'dusk', false, 6],
            [PostType::Blog, 'A day-hike checklist for the Kathmandu Valley', 'day-hike-checklist', 'Water, layers, a charged phone and the bus back: what to pack for Champadevi, Nagarkot or Shivapuri.', '<p>Pack two litres of water, a warm layer, rain cover, snacks, a small first-aid kit, sun protection and a charged phone with offline maps. Agree on a turnaround time with your group before you start.</p>', 'forest', false, 9],
            [PostType::News, 'Place search arrives on our maps', 'place-search-on-maps', 'Search a town or landmark and see the nearest public meeting points.', '<p>Maps now include a search box. Type a place like “Boudha” and we will move the map there and list the closest public meeting points. Searches are handled by our server and are never stored with your account.</p>', 'sky', false, 1],
            [PostType::News, 'SathiConnect opens for the Kathmandu Valley', 'sathiconnect-opens', 'Walks, hikes, trips and free carpools — with identity verification for every participant.', '<p>SathiConnect is now open to adults in the Kathmandu Valley. Browse freely, verify your identity once, and start hosting or joining plans.</p>', 'dawn', false, 12],
        ];
        foreach ($posts as $i => [$type, $title, $slug, $excerpt, $body, $palette, $featured, $daysAgo]) {
            (new Post)->forceFill([
                'type' => $type, 'category_id' => $type === PostType::Blog ? $guides->id : null,
                'title' => $title, 'slug' => $slug, 'excerpt' => $excerpt, 'body' => $body,
                'image_path' => $this->illustration($palette, 1200, 675, 20 + $i), 'author_name' => 'SathiConnect team',
                'published_at' => now()->subDays($daysAgo), 'is_featured' => $featured, 'is_active' => true,
            ])->save();
        }
    }

    private function gallery(): void
    {
        if (Media::query()->withTrashed()->exists()) {
            return;
        }
        $items = [
            ['Sunrise over the valley', 'dawn'], ['Ridge trail at noon', 'sky'], ['Evening on the hills', 'dusk'],
            ['Forest path', 'forest'], ['Golden hour trek', 'sunset'], ['Lakeside calm', 'teal'],
        ];
        foreach ($items as $i => [$title, $palette]) {
            $stored = $this->storeIllustration($palette, 1400, 1000, 40 + $i);
            (new Media)->forceFill([
                'title' => $title, 'alt_text' => "Illustration: {$title}", 'path' => $stored['path'], 'mime' => $stored['mime'],
                'size_bytes' => $stored['size'], 'width' => $stored['width'], 'height' => $stored['height'],
                'in_gallery' => true, 'gallery_position' => $i,
            ])->save();
        }
    }

    private function sampleTestimonials(): void
    {
        if (Testimonial::query()->withTrashed()->exists()) {
            return;
        }
        $samples = [
            ['Sample member', 'Morning walker · sample testimonial', 'I found two neighbours for 6 am walks within a week. Meeting at a public place first made it easy.', 5],
            ['Sample member', 'Weekend hiker · sample testimonial', 'The match reasons are honest — it told me when it had no time information instead of guessing.', 5],
            ['Sample member', 'Carpool driver · sample testimonial', 'Sharing my office route costs nothing and the seat requests are clear.', 4],
        ];
        foreach ($samples as $i => [$name, $role, $quote, $rating]) {
            (new Testimonial)->forceFill(['name' => $name, 'role' => $role, 'quote' => $quote, 'rating' => $rating, 'position' => $i, 'is_active' => true])->save();
        }
    }

    private function illustration(string $palette, int $w, int $h, int $seed): string
    {
        return $this->storeIllustration($palette, $w, $h, $seed)['path'];
    }

    /**
     * Draws a layered mountain landscape (gradient sky, sun, three ridges,
     * prayer-flag line) and stores it as WebP through CmsImageStore.
     *
     * @return array{path: string, mime: string, size: int, width: int, height: int}
     */
    private function storeIllustration(string $palette, int $w, int $h, int $seed): array
    {
        mt_srand(20261203 + $seed);
        [$top, $bottom, $land] = self::PALETTES[$palette];
        $img = imagecreatetruecolor($w, $h);

        for ($y = 0; $y < $h; $y++) {
            $t = $y / max(1, $h - 1);
            $c = imagecolorallocate($img, (int) ($top[0] + ($bottom[0] - $top[0]) * $t), (int) ($top[1] + ($bottom[1] - $top[1]) * $t), (int) ($top[2] + ($bottom[2] - $top[2]) * $t));
            imageline($img, 0, $y, $w, $y, $c);
        }

        $sun = imagecolorallocatealpha($img, 255, 244, 214, 30);
        imagefilledellipse($img, (int) ($w * (0.62 + mt_rand(0, 20) / 100)), (int) ($h * 0.36), (int) ($h * 0.22), (int) ($h * 0.22), $sun);

        foreach ([[0.52, 75], [0.64, 40], [0.78, 0]] as $layer => [$base, $alpha]) {
            $mix = static fn (int $a, int $b): int => (int) ($a + ($b - $a) * (0.55 - $layer * 0.25));
            $color = imagecolorallocatealpha($img, $mix($land[0], $bottom[0]), $mix($land[1], $bottom[1]), $mix($land[2], $bottom[2]), $alpha);
            $points = [0, $h];
            $x = 0;
            $y = $h * $base;
            while ($x <= $w) {
                $points[] = $x;
                $points[] = (int) max($h * 0.18, min($h * 0.95, $y));
                $x += mt_rand((int) ($w * 0.05), (int) ($w * 0.12));
                $y = $h * $base + mt_rand((int) (-$h * 0.16), (int) ($h * 0.08));
            }
            array_push($points, $w, (int) ($h * $base), $w, $h);
            imagefilledpolygon($img, $points, $color);
        }

        // Prayer flags on a gentle curve across the foreground.
        $flags = [[37, 99, 235], [255, 255, 255], [220, 38, 38], [22, 163, 74], [234, 179, 8]];
        $line = imagecolorallocatealpha($img, 255, 255, 255, 70);
        $y0 = (int) ($h * 0.22);
        for ($x = (int) ($w * 0.05), $i = 0; $x < $w * 0.45; $x += (int) ($w * 0.022), $i++) {
            $sag = (int) (sin(($x / ($w * 0.45)) * M_PI) * $h * 0.06);
            imageline($img, $x, $y0 + $sag, $x + (int) ($w * 0.022), $y0 + $sag, $line);
            [$r, $g, $b] = $flags[$i % 5];
            $flag = imagecolorallocatealpha($img, $r, $g, $b, 25);
            imagefilledrectangle($img, $x + 2, $y0 + $sag + 2, $x + (int) ($w * 0.016), $y0 + $sag + (int) ($h * 0.035), $flag);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'cms').'.png';
        imagepng($img, $tmp);
        imagedestroy($img);
        try {
            return $this->images->store(new UploadedFile($tmp, 'illustration.png', 'image/png', null, true), 'image', 1920);
        } finally {
            @unlink($tmp);
        }
    }
}
