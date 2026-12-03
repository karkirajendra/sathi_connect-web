<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1 acceptance: clean MySQL migration, complete rollback and
 * re-migration. Runs outside RefreshDatabase (DDL auto-commits in MySQL) and
 * always leaves the test schema freshly migrated.
 */
final class MigrationCycleTest extends TestCase
{
    /** Domain + framework tables in blueprint batch order 1A–1F. */
    private const array TABLES = [
        'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'admin_users', 'admin_password_reset_tokens', 'admin_permissions', 'admin_roles', 'admin_permission_role', 'admin_role_user', 'audit_logs',
        'locations', 'interests', 'activity_categories', 'profiles', 'user_interests', 'user_category_preferences', 'availabilities', 'matching_settings',
        'activities', 'activity_interests', 'itinerary_stops', 'join_requests', 'activity_members', 'rides', 'ride_stops', 'ride_reservations',
        'connections', 'blocks', 'conversations', 'conversation_members', 'messages', 'notifications',
        'reports', 'reviews', 'moderation_actions',
        'expenses', 'expense_shares', 'settlements',
        'identity_verifications', 'identity_verification_files', 'site_settings',
        'cms_pages', 'cms_categories', 'cms_posts', 'cms_faqs', 'cms_notices', 'cms_sliders', 'cms_testimonials', 'cms_popups',
        'cms_menus', 'cms_menu_items', 'cms_media', 'cms_enquiries', 'push_subscriptions', 'ride_alerts', 'activity_waitlist', 'ride_series', 'ride_status_updates', 'notification_preferences', 'trip_shares', 'activity_polls', 'activity_poll_options', 'activity_poll_votes', 'activity_photos',
    ];

    public function test_fresh_migrate_full_rollback_and_remigrate_on_mysql(): void
    {
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        $this->assertTablesExist();

        $this->assertSame(0, Artisan::call('migrate:reset', ['--force' => true]));
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "Rollback left table {$table}");
        }

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTablesExist();

        // Partial rollback of every owner-requested 2026-12-03 migration (identity, site settings, CMS) must be clean.
        $steps = count(array_filter(array_map('basename', glob(database_path('migrations/*.php'))), static fn (string $f): bool => $f >= '2026_12_03_100000'));
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $steps, '--force' => true]));
        foreach (['cms_pages', 'cms_enquiries', 'site_settings', 'identity_verifications'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "Rollback left table {$table}");
        }
        $this->assertFalse(Schema::hasColumn('users', 'identity_verified_at'));
        $this->assertFalse(Schema::hasTable('push_subscriptions'));
        $this->assertFalse(Schema::hasColumn('rides', 'instant_booking'));
        $this->assertFalse(Schema::hasTable('ride_alerts'));
        $this->assertFalse(Schema::hasColumn('activities', 'reminded_day_at'));
        $this->assertFalse(Schema::hasTable('ride_series'));
        $this->assertFalse(Schema::hasColumn('activities', 'ride_series_id'));
        $this->assertTrue(Schema::hasTable('expenses'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTablesExist();
    }

    public function test_no_plaintext_secret_columns_exist(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        foreach (['users', 'admin_users'] as $table) {
            $columns = Schema::getColumnListing($table);
            $this->assertNotContains('mfa_authentication_image', $columns);
            $this->assertNotContains('plain_password', $columns);
            $this->assertNotContains('user_type', $columns);
            $this->assertNotContains('access_type', $columns);
            $this->assertSame('text', Schema::getColumnType($table, 'mfa_secret_code'), 'MFA secret holds ciphertext (TEXT)');
        }
    }

    private function assertTablesExist(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }
    }
}
