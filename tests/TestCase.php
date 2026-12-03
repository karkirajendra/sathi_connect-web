<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

/**
 * Safety guard adapted from the consultancy TestCase: the suite refuses to
 * boot unless it targets the dedicated MySQL test database, so a stray .env
 * can never point RefreshDatabase at development or production data.
 * (SathiConnect tests run on MySQL, the blueprint's acceptance engine.)
 */
abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if (! $app->environment('testing') || $connection !== 'mysql' || ! str_ends_with($database, '_testing')) {
            throw new LogicException(sprintf(
                'Unsafe test database configuration: environment=%s, connection=%s, database=%s.',
                $app->environment(),
                $connection,
                $database,
            ));
        }

        return $app;
    }

    /**
     * Built frontend assets (public/build) are not committed, so a fresh
     * checkout such as CI has no Vite manifest. Page tests assert the Inertia
     * component and props, not compiled assets, so render without Vite.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Asserts the database itself rejects the write with an INTEGRITY error:
     * SQLSTATE 23000 (unique / foreign key / not null) or MySQL 3819 (CHECK
     * constraint violated). Any other QueryException (e.g. an unknown column
     * caused by a typo in the test) is rethrown, so a test can never pass for
     * the wrong reason.
     */
    protected function assertDatabaseRejects(callable $write, ?string $message = null): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            if ($e->getCode() !== '23000' && $driverCode !== 3819) {
                throw $e;
            }

            $this->addToAssertionCount(1);

            return;
        }

        $this->fail($message ?? 'Expected the database to reject the write, but it was accepted.');
    }
}
