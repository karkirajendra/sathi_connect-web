<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User\User;
use App\Services\Matching\RecommendationService;
use App\Services\Social\UserEligibility;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Algorithm evaluation helper (blueprint §28). Compares the weighted A5
 * people ranking against the baseline "common-interest count" ranking on the
 * CURRENT database and measures latency/query counts. It reports agreement
 * and runtime only: precision/nDCG need human relevance judgments, which
 * synthetic seed data cannot provide.
 */
final class EvaluateMatching extends Command
{
    protected $signature = 'sathi:matching:evaluate {--k=5 : cutoff for overlap@k}';

    protected $description = 'Compare weighted people ranking with the common-interest baseline and measure latency';

    public function handle(RecommendationService $recommendations): int
    {
        $k = max(1, (int) $this->option('k'));
        $viewers = User::query()->tap(fn ($q) => UserEligibility::scope($q))
            ->whereHas('profile', fn ($p) => $p->where('discovery_enabled', true))->orderBy('id')->get();

        if ($viewers->isEmpty()) {
            $this->warn('No eligible discoverable users. Seed demo data first.');

            return self::FAILURE;
        }

        $overlaps = $top1 = $latencies = $queries = $listSizes = [];

        foreach ($viewers as $viewer) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $ranked = $recommendations->people($viewer->fresh());
            $latencies[] = (hrtime(true) - $start) / 1e6;
            $queries[] = count(DB::getQueryLog());
            DB::disableQueryLog();

            $weighted = array_map(fn ($i) => (int) $i['model']->id, $ranked['items']);
            if ($weighted === []) {
                continue;
            }
            $listSizes[] = count($weighted);

            // Baseline over the SAME eligible pool: shared-interest count desc, then id.
            $mine = $viewer->interests()->pluck('interests.id')->all();
            $baseline = collect($ranked['items'])->map(fn ($i) => [
                'id' => (int) $i['model']->id,
                'common' => count(array_intersect($mine, $i['model']->interests->pluck('id')->all())),
            ])->sort(fn ($a, $b) => [$b['common'], $a['id']] <=> [$a['common'], $b['id']])->pluck('id')->values()->all();

            $cut = min($k, count($weighted));
            $overlaps[] = count(array_intersect(array_slice($weighted, 0, $cut), array_slice($baseline, 0, $cut))) / $cut;
            $top1[] = $weighted[0] === $baseline[0] ? 1 : 0;
        }

        sort($latencies);
        $pct = fn (array $v, float $p) => $v[(int) min(count($v) - 1, ceil($p * count($v)) - 1)];

        $this->table(['Metric', 'Value'], [
            ['Viewers evaluated', count($listSizes)],
            ['Mean eligible candidates per viewer', round(array_sum($listSizes) / max(1, count($listSizes)), 1)],
            ["Mean overlap@{$k} (weighted vs baseline)", round(array_sum($overlaps) / max(1, count($overlaps)), 3)],
            ['Top-1 agreement', round(array_sum($top1) / max(1, count($top1)), 3)],
            ['Latency p50 (ms)', round($pct($latencies, 0.5), 1)],
            ['Latency p95 (ms)', round($pct($latencies, 0.95), 1)],
            ['Queries per request (max)', max($queries)],
        ]);
        $this->line('Agreement/runtime only. No relevance judgments: precision@k / nDCG not computed (blueprint §28).');

        return self::SUCCESS;
    }
}
