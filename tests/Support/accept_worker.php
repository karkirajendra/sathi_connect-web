<?php

declare(strict_types=1);
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use App\Services\Activity\MembershipService;
use Illuminate\Contracts\Console\Kernel;

/*
 * Concurrency worker (test-only). Boots the application in its OWN process
 * with its OWN MySQL connection, waits for a shared start instant, then calls
 * MembershipService::accept(). Prints one JSON line with the outcome and
 * timings. Refuses to run against any database not ending in "_testing".
 *
 * Usage: php accept_worker.php <basePath> <hostId> <activityId> <requestId> <startAtUnixFloat> <delayMs>
 */

[, $base, $hostId, $activityId, $requestId, $startAt, $delayMs] = $argv;

require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.mysql.database'), '_testing') || ! $app->environment('testing')) {
    fwrite(STDERR, "Refusing to run outside the testing database.\n");
    exit(2);
}

config(['sathi.testing.accept_delay_ms' => (int) $delayMs]);

$host = User::query()->findOrFail((int) $hostId);
$activity = Activity::query()->findOrFail((int) $activityId);
$request = JoinRequest::query()->findOrFail((int) $requestId);
$service = $app->make(MembershipService::class);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$began = microtime(true);
try {
    $service->accept($host, $activity, $request);
    $result = ['ok' => true, 'code' => null];
} catch (ApiException $e) {
    $result = ['ok' => false, 'code' => $e->errorCode];
} catch (Throwable $e) {
    $result = ['ok' => false, 'code' => 'ERROR: '.$e->getMessage()];
}

echo json_encode($result + ['started' => $began, 'finished' => microtime(true)]).PHP_EOL;
