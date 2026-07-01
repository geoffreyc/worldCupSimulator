<?php

namespace App\Console\Commands;

use App\Models\ModelMeta;
use App\Services\ModelCalibrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ModelTune extends Command
{
    protected $signature = 'model:tune
        {--since=2018-01-01 : Only score matches on/after this date}
        {--rounds=2 : Coordinate-descent passes over the parameters}
        {--min-matches=8 : Warm-up: skip teams with fewer prior matches}
        {--wc-only : Score only World Cup matches (validates World-Cup-specific accuracy; state is still built from the full history)}
        {--dry-run : Compute and report, but do not persist}
        {--reset : Clear tuned params and revert to config defaults}
        {--no-rebuild : Skip the cache:rebuild after applying}';

    protected $description = 'Backtest predictions vs actual results and tune model coefficients to minimise Ranked Probability Score';

    public function handle(ModelCalibrator $calibrator): int
    {
        if ($this->option('reset')) {
            ModelMeta::where('key', 'tuned')->delete();
            ModelMeta::where('key', 'tuning_report')->delete();
            Cache::flush();
            $this->info('Tuned parameters cleared — reverted to config defaults.');
            $this->call('cache:rebuild');

            return self::SUCCESS;
        }

        $opts = [
            'since' => $this->option('since'),
            'rounds' => (int) $this->option('rounds'),
            'min_matches' => (int) $this->option('min-matches'),
            'wc_only' => (bool) $this->option('wc-only'),
        ];

        $scope = $opts['wc_only'] ? ' — World Cup matches only' : '';
        $this->info("Backtesting since {$opts['since']} (warm-up ≥ {$opts['min_matches']} matches){$scope} …");
        $this->line('Searching — each trial replays the full history once:');

        $result = $calibrator->calibrate($opts, function (string $key, float $value, float $rps) {
            $this->line(sprintf('  <fg=gray>%-22s %-8s → RPS %.5f</>', $key, rtrim(rtrim(sprintf('%.4f', $value), '0'), '.'), $rps));
        });

        $before = $result['before'];
        $after = $result['after'];

        $this->newLine();
        $this->info("Evaluated {$result['evaluations']} parameter sets over {$before['n']} matches.");
        $this->table(
            ['Metric', 'Before', 'After', 'Δ'],
            [
                ['RPS (lower better)', $this->f($before['rps'], 5), $this->f($after['rps'], 5), $this->delta($before['rps'], $after['rps'], 5, lowerBetter: true)],
                ['Outcome accuracy', $this->pct($before['accuracy']), $this->pct($after['accuracy']), $this->deltaPct($before['accuracy'], $after['accuracy'])],
                ['Exact-score rate', $this->pct($before['exact_rate']), $this->pct($after['exact_rate']), $this->deltaPct($before['exact_rate'], $after['exact_rate'])],
                ['Goals/game bias', $this->f($before['goal_bias'], 3), $this->f($after['goal_bias'], 3), '—'],
            ],
        );

        $this->newLine();
        $this->line('<options=bold>Tuned parameters:</>');
        foreach ($result['overrides'] as $key => $value) {
            $this->line(sprintf('  %-22s %s', $key, rtrim(rtrim(sprintf('%.4f', $value), '0'), '.')));
        }

        if ($after['rps'] >= $before['rps']) {
            $this->warn('No improvement over the current configuration — nothing persisted.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->warn('Dry run — parameters NOT persisted.');

            return self::SUCCESS;
        }

        ModelMeta::updateOrCreate(['key' => 'tuned'], [
            'value' => $result['overrides'],
            'computed_at' => now(),
        ]);
        ModelMeta::updateOrCreate(['key' => 'tuning_report'], [
            'value' => [
                'tuned_at' => now()->toDateString(),
                'since' => $opts['since'],
                'matches' => $before['n'],
                'evaluations' => $result['evaluations'],
                'rps_before' => round($before['rps'], 5),
                'rps_after' => round($after['rps'], 5),
                'accuracy_before' => round($before['accuracy'], 4),
                'accuracy_after' => round($after['accuracy'], 4),
                'exact_before' => round($before['exact_rate'], 4),
                'exact_after' => round($after['exact_rate'], 4),
                'goal_bias_before' => round($before['goal_bias'], 4),
                'goal_bias_after' => round($after['goal_bias'], 4),
            ],
            'computed_at' => now(),
        ]);

        $this->newLine();
        $this->info('Tuned parameters persisted.');

        Cache::flush();
        if (! $this->option('no-rebuild')) {
            $this->call('cache:rebuild');
        } else {
            $this->warn('Skipped cache:rebuild — run it so Elo-dependent cache tables reflect the new params.');
        }

        return self::SUCCESS;
    }

    private function f(float $v, int $dp): string
    {
        return number_format($v, $dp);
    }

    private function pct(float $v): string
    {
        return number_format($v * 100, 1).'%';
    }

    private function delta(float $a, float $b, int $dp, bool $lowerBetter = false): string
    {
        $d = $b - $a;
        $sign = $d > 0 ? '+' : '';
        $good = $lowerBetter ? $d < 0 : $d > 0;

        return sprintf('<fg=%s>%s%s</>', $good ? 'green' : 'red', $sign, number_format($d, $dp));
    }

    private function deltaPct(float $a, float $b): string
    {
        $d = ($b - $a) * 100;
        $sign = $d > 0 ? '+' : '';

        return sprintf('<fg=%s>%s%.1f pts</>', $d >= 0 ? 'green' : 'red', $sign, $d);
    }
}
