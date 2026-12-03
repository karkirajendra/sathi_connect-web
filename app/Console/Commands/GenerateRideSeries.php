<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ride\RideSeries;
use App\Services\Ride\RideSeriesService;
use Illuminate\Console\Command;

/** Keeps repeating rides published a fortnight ahead (scheduled hourly; idempotent). */
final class GenerateRideSeries extends Command
{
    protected $signature = 'sathi:rides:generate-series';

    protected $description = 'Publish upcoming dates of repeating rides';

    public function handle(RideSeriesService $series): int
    {
        $created = 0;
        RideSeries::query()->where('status', 'active')->orderBy('id')
            ->each(function (RideSeries $s) use ($series, &$created): void {
                $created += $series->generate($s);
            });
        $this->info("Published {$created} ride(s).");

        return self::SUCCESS;
    }
}
