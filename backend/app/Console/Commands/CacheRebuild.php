<?php

namespace App\Console\Commands;

use App\Models\FifaRanking;
use App\Models\ModelMeta;
use App\Services\EloBuilder;
use App\Services\FormBuilder;
use App\Services\RatingBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CacheRebuild extends Command
{
    protected $signature = 'cache:rebuild';

    protected $description = 'Recompute team ratings, form and model stats into the cache tables';

    public function handle(EloBuilder $eloBuilder, RatingBuilder $ratingBuilder, FormBuilder $formBuilder): int
    {
        $this->info('Computing Elo ratings …');
        $elo = $eloBuilder->build();

        $this->info('Computing attack/defense strengths …');
        $ratings = $ratingBuilder->build();

        $this->info('Computing recent form …');
        $form = $formBuilder->build();

        $now = now();
        $minMatches = (int) config('model.min_matches_for_stats');

        // Latest FIFA points per team (for the Elo/FIFA blend distribution).
        $fifaPoints = FifaRanking::query()
            ->orderBy('rank_date')
            ->pluck('total_points', 'team_id')
            ->all();

        // Latest squad market value per team (for the market-value blend distribution).
        $latestMv = DB::table('team_market_values')
            ->select('team_id', DB::raw('MAX(as_of_date) as d'))
            ->groupBy('team_id');
        $marketValues = DB::table('team_market_values as t')
            ->joinSub($latestMv, 'l', fn ($j) => $j->on('t.team_id', '=', 'l.team_id')->on('t.as_of_date', '=', 'l.d'))
            ->pluck('t.squad_value_eur', 't.team_id')
            ->all();
        $mvLogForStats = array_map('log10', array_filter($marketValues, fn ($v) => $v > 0));

        // Assemble team_ratings rows.
        $ratingRows = [];
        $eloForStats = [];
        foreach ($elo['elo'] as $teamId => $eloValue) {
            $used = $elo['matches'][$teamId] ?? 0;
            $ratingRows[] = [
                'team_id' => $teamId,
                'elo' => round($eloValue, 2),
                'attack_strength' => round($ratings['attack'][$teamId] ?? 1.0, 4),
                'defense_strength' => round($ratings['defense'][$teamId] ?? 1.0, 4),
                'matches_used' => $used,
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($used >= $minMatches) {
                $eloForStats[] = $eloValue;
            }
        }

        $formRows = [];
        foreach ($form as $teamId => $f) {
            $formRows[] = [
                'team_id' => $teamId,
                'last_results' => json_encode($f['last_results']),
                'streak_type' => $f['streak_type'],
                'streak_len' => $f['streak_len'],
                'form_score' => $f['form_score'],
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        [$eloMean, $eloStd] = $this->meanStd($eloForStats);
        [$fifaMean, $fifaStd] = $this->meanStd(array_values($fifaPoints));
        [$mvMean, $mvStd] = $this->meanStd(array_values($mvLogForStats));

        DB::transaction(function () use ($ratingRows, $formRows, $ratings, $eloMean, $eloStd, $fifaMean, $fifaStd, $mvMean, $mvStd, $now) {
            foreach (array_chunk($ratingRows, 500) as $chunk) {
                DB::table('team_ratings')->upsert(
                    $chunk,
                    ['team_id'],
                    ['elo', 'attack_strength', 'defense_strength', 'matches_used', 'computed_at', 'updated_at'],
                );
            }
            foreach (array_chunk($formRows, 500) as $chunk) {
                DB::table('team_form')->upsert(
                    $chunk,
                    ['team_id'],
                    ['last_results', 'streak_type', 'streak_len', 'form_score', 'computed_at', 'updated_at'],
                );
            }

            ModelMeta::updateOrCreate(['key' => 'params'], [
                'value' => [
                    'elo_mean' => round($eloMean, 2),
                    'elo_std' => round($eloStd, 2),
                    'fifa_mean' => round($fifaMean, 2),
                    'fifa_std' => round($fifaStd, 2),
                    'mv_mean' => round($mvMean, 4),
                    'mv_std' => round($mvStd, 4),
                    'league_avg_goals' => round($ratings['league_avg_goals'], 4),
                    'home_goal_factor' => round($ratings['home_goal_factor'], 4),
                ],
                'computed_at' => $now,
            ]);

            ModelMeta::updateOrCreate(['key' => 'coverage'], [
                'value' => [
                    'matches' => DB::table('matches')->count(),
                    'teams' => DB::table('teams')->count(),
                    'from' => DB::table('matches')->min('match_date'),
                    'to' => DB::table('matches')->max('match_date'),
                ],
                'computed_at' => $now,
            ]);
        });

        $this->info('Cache rebuilt: '.count($ratingRows).' team ratings, '.count($formRows).' form rows.');

        return self::SUCCESS;
    }

    /** @return array{0: float, 1: float} population mean and standard deviation */
    private function meanStd(array $values): array
    {
        $n = count($values);
        if ($n === 0) {
            return [0.0, 1.0];
        }
        $mean = array_sum($values) / $n;
        $var = 0.0;
        foreach ($values as $v) {
            $var += ($v - $mean) ** 2;
        }
        $std = sqrt($var / $n);

        return [$mean, $std > 0 ? $std : 1.0];
    }
}
