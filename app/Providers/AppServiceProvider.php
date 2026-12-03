<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Auth\Portal;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\AdminUser\AdminUser;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Cms\Category;
use App\Models\Cms\Enquiry;
use App\Models\Cms\Faq;
use App\Models\Cms\Media;
use App\Models\Cms\Menu;
use App\Models\Cms\Notice;
use App\Models\Cms\Page;
use App\Models\Cms\Popup;
use App\Models\Cms\Post;
use App\Models\Cms\Slider;
use App\Models\Cms\Testimonial;
use App\Models\Identity\IdentityVerification;
use App\Models\Matching\MatchingSetting;
use App\Models\Ride\Ride;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\Social\Connection;
use App\Models\User\User;
use App\Services\Push\PushSender;
use App\Services\Push\WebPushSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Browser push delivery (VAPID keys in config/services.php); tests swap in a fake.
        $this->app->singleton(PushSender::class, WebPushSender::class);
    }

    public function boot(): void
    {
        // Stable morph aliases (blueprint section 7/10). Enforced: an unmapped
        // model can never be stored by class name, and `user` #1 and `admin`
        // #1 are always distinguishable in notifications and audit subjects.
        Relation::enforceMorphMap([
            'user' => User::class,
            'admin' => AdminUser::class,
            'activity' => Activity::class,
            'join_request' => JoinRequest::class,
            'ride' => Ride::class,
            'connection' => Connection::class,
            'conversation' => Conversation::class,
            'message' => Message::class,
            'report' => Report::class,
            'review' => Review::class,
            'matching_setting' => MatchingSetting::class,
            'identity_verification' => IdentityVerification::class,
            'cms_page' => Page::class,
            'cms_category' => Category::class,
            'cms_post' => Post::class,
            'cms_faq' => Faq::class,
            'cms_notice' => Notice::class,
            'cms_slider' => Slider::class,
            'cms_testimonial' => Testimonial::class,
            'cms_popup' => Popup::class,
            'cms_menu' => Menu::class,
            'cms_media' => Media::class,
            'cms_enquiry' => Enquiry::class,
        ]);

        // Outside production: fail loudly on lazy loading (N+1), on writes
        // to non-fillable attributes (instead of silently dropping them) and
        // on reads of attributes that were not selected.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();
    }

    /**
     * Initial, configurable limits (blueprint §12.4). Keys include the portal
     * so user and admin attempts never share a bucket.
     */
    private function configureRateLimiting(): void
    {
        $portal = static fn (Request $r): string => (string) ($r->attributes->get(Portal::REQUEST_ATTRIBUTE)?->value ?? 'none');
        $email = static fn (Request $r): string => mb_strtolower(trim((string) $r->input('email')));
        $limits = config('sathi.rate_limits');

        RateLimiter::for('login', static fn (Request $r) => [
            Limit::perMinute($limits['login_per_minute'])->by('login|'.$portal($r).'|'.$email($r).'|'.$r->ip()),
            Limit::perMinute($limits['login_per_minute'] * 4)->by('login-ip|'.$r->ip()),
        ]);
        RateLimiter::for('mfa', static fn (Request $r) => Limit::perMinute($limits['mfa_per_minute'])
            ->by('mfa|'.$portal($r).'|'.$r->session()->getId().'|'.$r->ip()));
        RateLimiter::for('register', static fn (Request $r) => Limit::perHour($limits['register_per_hour'])->by('register|'.$r->ip()));
        RateLimiter::for('password-reset', static fn (Request $r) => [
            Limit::perMinutes(15, $limits['password_reset_per_15_minutes'])->by('reset|'.$portal($r).'|'.$email($r)),
            Limit::perMinutes(15, $limits['password_reset_per_15_minutes'] * 5)->by('reset-ip|'.$r->ip()),
        ]);
        RateLimiter::for('verification', static fn (Request $r) => Limit::perMinutes(15, $limits['verification_per_15_minutes'])
            ->by('verify|'.$portal($r).'|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('places', static fn (Request $r) => Limit::perMinute(20)->by('places|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('public', static fn (Request $r) => Limit::perMinute(120)->by('public|'.$r->ip()));
        RateLimiter::for('enquiries', static fn (Request $r) => [
            Limit::perHour(5)->by('enquiries|'.$r->ip()),
            Limit::perDay(200)->by('enquiries-global'),
        ]);
        RateLimiter::for('discovery', static fn (Request $r) => Limit::perMinute($limits['discovery_per_minute'])->by('discovery|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('requests', static fn (Request $r) => Limit::perMinute($limits['requests_per_minute'])->by('requests|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('messages', static fn (Request $r) => Limit::perMinute($limits['messages_per_minute'])->by('messages|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('push', static fn (Request $r) => Limit::perMinute(10)->by('push|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('reports', static fn (Request $r) => Limit::perHour(5)->by('reports|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('sensitive', static fn (Request $r) => Limit::perMinute($limits['sensitive_per_minute'])
            ->by('sensitive|'.$portal($r).'|'.$r->session()->getId()));
    }
}
