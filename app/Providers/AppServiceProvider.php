<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Auth\Portal;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\AdminUser\AdminUser;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Matching\MatchingSetting;
use App\Models\Ride\Ride;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\Social\Connection;
use App\Models\User\User;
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
        //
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
        RateLimiter::for('public', static fn (Request $r) => Limit::perMinute(120)->by('public|'.$r->ip()));
        RateLimiter::for('discovery', static fn (Request $r) => Limit::perMinute($limits['discovery_per_minute'])->by('discovery|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('requests', static fn (Request $r) => Limit::perMinute($limits['requests_per_minute'])->by('requests|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('messages', static fn (Request $r) => Limit::perMinute($limits['messages_per_minute'])->by('messages|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('reports', static fn (Request $r) => Limit::perHour(5)->by('reports|'.($r->user()?->getKey() ?? $r->ip())));
        RateLimiter::for('sensitive', static fn (Request $r) => Limit::perMinute($limits['sensitive_per_minute'])
            ->by('sensitive|'.$portal($r).'|'.$r->session()->getId()));
    }
}
