<?php

namespace Tests\Feature;

use App\Models\ModelMeta;
use App\Models\Team;
use App\Providers\AppServiceProvider;
use App\Services\BacktestEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CalibrationTest extends TestCase
{
    use RefreshDatabase;

    private array $teams = [];

    private function team(string $code): Team
    {
        return $this->teams[$code] ??= Team::create(['code' => $code, 'name' => $code, 'flag_emoji' => '🏳️']);
    }

    private function match(string $h, string $a, int $hs, int $as, string $date): void
    {
        DB::table('matches')->insert([
            'match_date' => $date,
            'home_team_id' => $this->team($h)->id,
            'away_team_id' => $this->team($a)->id,
            'home_score' => $hs,
            'away_score' => $as,
            'tournament' => 'Friendly',
            'neutral' => false,
            'source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_evaluate_restores_config_and_returns_rps_in_range(): void
    {
        for ($y = 2010; $y <= 2020; $y++) {
            $this->match('STR', 'WEK', 3, 0, "$y-03-01");
            $this->match('WEK', 'STR', 0, 2, "$y-09-01");
        }

        $original = config('model.weights.elo');

        $m = app(BacktestEngine::class)->evaluate(
            ['weights.elo' => 0.9, 'weights.fifa' => 0.1],
            ['since' => '2015-01-01', 'min_matches' => 4, 'full' => true],
        );

        $this->assertSame($original, config('model.weights.elo'), 'config must be restored after evaluate');
        $this->assertGreaterThan(0, $m['n']);
        $this->assertGreaterThanOrEqual(0.0, $m['rps']);
        $this->assertLessThanOrEqual(1.0, $m['rps']);
    }

    public function test_dominant_team_is_predicted_to_win(): void
    {
        // STR thrashes WEK for years; the leak-free backtest should back STR.
        for ($y = 2008; $y <= 2020; $y++) {
            $this->match('STR', 'WEK', 3, 0, "$y-03-01");
            $this->match('STR', 'WEK', 4, 0, "$y-10-01");
        }

        $m = app(BacktestEngine::class)->evaluate([], ['since' => '2014-01-01', 'min_matches' => 6, 'full' => true]);

        $this->assertGreaterThan(0, $m['n']);
        $this->assertGreaterThanOrEqual(0.9, $m['accuracy']); // STR wins are well predicted
        $this->assertLessThan(0.277, $m['rps']);              // beats a uniform 1/3 forecast
    }

    public function test_goal_scale_scales_predicted_goals(): void
    {
        for ($y = 2010; $y <= 2020; $y++) {
            $this->match('AAA', 'BBB', 2, 1, "$y-03-01");
            $this->match('BBB', 'AAA', 1, 2, "$y-09-01");
        }

        $engine = app(BacktestEngine::class);
        $opts = ['since' => '2014-01-01', 'min_matches' => 4];

        $low = $engine->evaluate(['goal_scale' => 0.5], $opts);
        $high = $engine->evaluate(['goal_scale' => 1.5], $opts);

        $this->assertGreaterThan($low['avg_pred_goals'], $high['avg_pred_goals']);
        // Scaling is roughly linear in goal_scale (×3 from 0.5→1.5).
        $this->assertEqualsWithDelta(3.0, $high['avg_pred_goals'] / $low['avg_pred_goals'], 0.4);
    }

    public function test_confederation_adjustment_shifts_power_and_goals(): void
    {
        config(['model.confederation_adj' => ['CONMEBOL' => 120]]);

        $make = fn (?string $conf) => new \App\Services\RatingInputs(
            code: 'X', name: 'X', flag: null, confederation: $conf,
            elo: 1600, attack: 1.0, defense: 1.0, formScore: 0.0,
            fifaRank: null, fifaPoints: null, streakType: null, streakLen: 0, lastResults: [],
        );

        $rates = app(\App\Services\PredictionService::class)->rates(
            $make('CONMEBOL'), $make('UEFA'), ['league_avg_goals' => 1.4], neutral: true,
        );

        // The boosted confederation gets the higher power and the higher goal rate.
        $this->assertGreaterThan($rates['power_away'], $rates['power_home']);
        $this->assertGreaterThan($rates['away'], $rates['home']);
    }

    public function test_tuned_params_merge_over_config(): void
    {
        ModelMeta::create([
            'key' => 'tuned',
            'value' => ['weights.elo' => 0.91, 'weights.fifa' => 0.09, 'goal_scale' => 1.23],
            'computed_at' => now(),
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame(0.91, config('model.weights.elo'));
        $this->assertSame(0.09, config('model.weights.fifa'));
        $this->assertSame(1.23, config('model.goal_scale'));
    }
}
