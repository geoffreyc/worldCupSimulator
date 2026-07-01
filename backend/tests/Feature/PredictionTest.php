<?php

namespace Tests\Feature;

use App\Models\FifaRanking;
use App\Models\ModelMeta;
use App\Models\Team;
use App\Models\TeamForm;
use App\Models\TeamRating;
use App\Services\PredictionService;
use App\Services\RatingInputs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTwoTeams();
    }

    private function seedTwoTeams(): void
    {
        ModelMeta::create([
            'key' => 'params',
            'value' => [
                'elo_mean' => 1500, 'elo_std' => 300,
                'fifa_mean' => 1574, 'fifa_std' => 180,
                'league_avg_goals' => 1.4, 'home_goal_factor' => 1.28,
            ],
            'computed_at' => now(),
        ]);

        $this->makeTeam('STR', 'Strongland', elo: 2100, attack: 1.6, defense: 0.6, fifaRank: 2, fifaPoints: 1860, form: 0.8);
        $this->makeTeam('WEK', 'Weakland', elo: 1300, attack: 0.7, defense: 1.3, fifaRank: 80, fifaPoints: 1200, form: -0.4);
    }

    private function makeTeam(string $code, string $name, float $elo, float $attack, float $defense, int $fifaRank, float $fifaPoints, float $form): Team
    {
        $team = Team::create(['code' => $code, 'name' => $name, 'flag_emoji' => '🏳️']);
        TeamRating::create([
            'team_id' => $team->id, 'elo' => $elo, 'attack_strength' => $attack,
            'defense_strength' => $defense, 'matches_used' => 100, 'computed_at' => now(),
        ]);
        TeamForm::create([
            'team_id' => $team->id, 'last_results' => [['result' => 'W']],
            'streak_type' => 'W', 'streak_len' => 1, 'form_score' => $form, 'computed_at' => now(),
        ]);
        FifaRanking::create([
            'team_id' => $team->id, 'rank' => $fifaRank, 'total_points' => $fifaPoints,
            'rank_date' => '2026-06-11',
        ]);

        return $team;
    }

    public function test_fresher_team_is_favoured_only_when_rest_coeff_active(): void
    {
        $svc = app(PredictionService::class);
        $params = [
            'league_avg_goals' => 1.4, 'home_goal_factor' => 1.0,
            'elo_mean' => 1500, 'elo_std' => 300, 'fifa_mean' => 1500, 'fifa_std' => 150,
        ];
        // Two otherwise-identical sides; only rest differs.
        $side = fn (float $rest) => new RatingInputs(
            code: 'X', name: 'X', flag: null, confederation: null,
            elo: 1600, attack: 1.0, defense: 1.0, formScore: 0.0,
            fifaRank: null, fifaPoints: null, streakType: null, streakLen: 0,
            lastResults: [], restDays: $rest,
        );

        // Off (default): rest is ignored, so the matchup is a wash on a neutral field.
        config(['model.rest_coeff' => 0.0]);
        $off = $svc->compose($side(7.0), $side(2.0), $params, neutral: true);
        $this->assertEqualsWithDelta($off['outcome']['home_win'], $off['outcome']['away_win'], 1e-9);

        // On: the fresher home side (7d rest vs 2d) is favoured.
        config(['model.rest_coeff' => 10.0, 'model.rest_cap_days' => 7.0]);
        $on = $svc->compose($side(7.0), $side(2.0), $params, neutral: true);
        $this->assertGreaterThan($on['outcome']['away_win'], $on['outcome']['home_win']);

        // A rest gap beyond the cap is clamped: 30d vs 7d is treated as no edge.
        $capped = $svc->compose($side(30.0), $side(7.0), $params, neutral: true);
        $this->assertEqualsWithDelta($capped['outcome']['home_win'], $capped['outcome']['away_win'], 1e-9);
    }

    public function test_market_value_raises_blended_power_only_when_weighted(): void
    {
        $svc = app(PredictionService::class);
        $params = [
            'league_avg_goals' => 1.4, 'home_goal_factor' => 1.0,
            'elo_mean' => 1500, 'elo_std' => 300, 'fifa_mean' => 1500, 'fifa_std' => 150,
            'mv_mean' => 7.5, 'mv_std' => 0.6,
        ];
        $side = fn (?float $mv) => new RatingInputs(
            code: 'X', name: 'X', flag: null, confederation: null,
            elo: 1600, attack: 1.0, defense: 1.0, formScore: 0.0,
            fifaRank: 10, fifaPoints: 1600, streakType: null, streakLen: 0,
            lastResults: [], marketValue: $mv,
        );

        // With a market-value weight, the €1bn squad outpowers the €20m one.
        config(['model.weights' => ['elo' => 0.5, 'fifa' => 0.25, 'mv' => 0.25]]);
        $on = $svc->compose($side(1_000_000_000), $side(20_000_000), $params, neutral: true);
        $this->assertGreaterThan($on['away']['power'], $on['home']['power']);
        $this->assertGreaterThan($on['outcome']['away_win'], $on['outcome']['home_win']);

        // With mv weight zero, squad value is ignored (powers equal).
        config(['model.weights' => ['elo' => 0.65, 'fifa' => 0.35, 'mv' => 0.0]]);
        $off = $svc->compose($side(1_000_000_000), $side(20_000_000), $params, neutral: true);
        $this->assertEqualsWithDelta($off['home']['power'], $off['away']['power'], 1e-6);
    }

    public function test_outcome_probabilities_are_normalized(): void
    {
        $p = app(PredictionService::class)->predict('STR', 'WEK', neutral: true);

        $o = $p['outcome'];
        $this->assertEqualsWithDelta(1.0, $o['home_win'] + $o['draw'] + $o['away_win'], 1e-3);
        $this->assertGreaterThan(0, $p['expected_goals']['home']);
        $this->assertGreaterThan(0, $p['expected_goals']['away']);
    }

    public function test_most_likely_score_matches_top_score(): void
    {
        $p = app(PredictionService::class)->predict('STR', 'WEK', neutral: true);
        $this->assertSame($p['top_scores'][0]['home'], $p['most_likely_score']['home']);
        $this->assertSame($p['top_scores'][0]['away'], $p['most_likely_score']['away']);
    }

    public function test_stronger_team_is_favoured(): void
    {
        $p = app(PredictionService::class)->predict('STR', 'WEK', neutral: true);
        $this->assertGreaterThan($p['outcome']['away_win'], $p['outcome']['home_win']);
        $this->assertGreaterThan($p['expected_goals']['away'], $p['expected_goals']['home']);
    }

    public function test_knockout_advance_probabilities_sum_to_one(): void
    {
        $p = app(PredictionService::class)->predict('STR', 'WEK', neutral: true, knockout: true);
        $this->assertArrayHasKey('advance', $p);
        $this->assertEqualsWithDelta(1.0, $p['advance']['home'] + $p['advance']['away'], 1e-3);
    }

    public function test_knockout_resolution_path_sums_to_one(): void
    {
        $p = app(PredictionService::class)->predict('STR', 'WEK', neutral: true, knockout: true);
        $path = $p['knockout_path'];
        $this->assertEqualsWithDelta(
            1.0,
            $path['regulation'] + $path['extra_time'] + $path['penalties'],
            1e-3,
        );
        // The stronger side advances more often than it would on a coin-flip.
        $this->assertGreaterThan(0.5, $p['advance']['home']);
    }

    public function test_predict_endpoint_returns_payload(): void
    {
        $this->getJson('/api/predict?home=STR&away=WEK&neutral=1')
            ->assertOk()
            ->assertJsonStructure([
                'home' => ['code', 'name', 'elo', 'form'],
                'away' => ['code', 'name'],
                'expected_goals' => ['home', 'away'],
                'most_likely_score' => ['home', 'away', 'prob'],
                'top_scores',
                'outcome' => ['home_win', 'draw', 'away_win'],
                'head_to_head' => ['played'],
            ]);
    }

    public function test_unknown_team_returns_404(): void
    {
        $this->getJson('/api/predict?home=STR&away=ZZZ')->assertNotFound();
    }

    public function test_same_team_returns_422(): void
    {
        $this->getJson('/api/predict?home=STR&away=STR')->assertStatus(422);
    }
}
