<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data is safe for every environment and idempotent. Demo fixtures
 * and the development super-admin (AdminUserSeeder) run only in
 * local/testing; in production the first super-admin is provisioned through
 * `php artisan sathi:admin:bootstrap`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            CatalogSeeder::class,
            MatchingSettingSeeder::class,
            CmsSeeder::class,
            CmsStarterContentSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call([AdminUserSeeder::class, DemoSeeder::class]);
        }
    }
}
