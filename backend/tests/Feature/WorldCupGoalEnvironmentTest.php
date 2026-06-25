<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Services\PointInTimeRatingBuilder;
use App\Services\WorldCupFixtureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The World Cup goal-environment correction: WC forecasts should re-centre on the
 * (recency-weighted) World Cup scoring rate instead of the suppressed global one.
 */
class WorldCupGoalEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    private array $teams = [];

    private const CUTOFF = '2026-06-20';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['AAA', 'BBB', 'CCC', 'DDD'] as $code) {
            $this->teams[$code] = Team::create(['code' => $code, 'name' => $code, 'flag_emoji' => '🏳️']);
        }
    }

    public function test_world_cup_goal_environment_is_tracked_and_lifts_predicted_goals(): void
    {
        // Low-scoring friendlies set a modest global baseline …
        foreach (['2025-03-01', '2025-06-01', '2025-09-01'] as $d) {
            $this->match('AAA', 'BBB', 1, 0, $d, 'Friendly');
            $this->match('CCC', 'DDD', 0, 0, $d, 'Friendly');
        }
        // … while recent World Cup matches are high-scoring.
        foreach (['2026-06-12', '2026-06-13', '2026-06-14'] as $d) {
            $this->match('AAA', 'CCC', 4, 3, $d, 'FIFA World Cup');
            $this->match('BBB', 'DDD', 3, 2, $d, 'FIFA World Cup');
        }

        $params = app(PointInTimeRatingBuilder::class)->build(self::CUTOFF)->params;
        $this->assertArrayHasKey('wc_avg_goals', $params);
        $this->assertGreaterThan(0, $params['wc_weight']);
        // The WC environment is clearly higher-scoring than the global average.
        $this->assertGreaterThan($params['league_avg_goals'], $params['wc_avg_goals']);

        $service = app(WorldCupFixtureService::class);

        // Trust the global mean (huge prior) → suppressed baseline.
        config()->set('model.wc_goal_env_prior', 1_000_000_000);
        $low = $this->totalGoals($service->predictMatch($this->teams['AAA'], $this->teams['BBB'], self::CUTOFF));

        // Trust the (high-scoring) WC environment → goals re-centred upward.
        config()->set('model.wc_goal_env_prior', 0.0);
        $high = $this->totalGoals($service->predictMatch($this->teams['AAA'], $this->teams['BBB'], self::CUTOFF));

        $this->assertGreaterThan($low + 0.2, $high, 'WC goal-environment correction should lift predicted goals');
    }

    public function test_no_correction_without_world_cup_history(): void
    {
        // Only friendlies — wc_weight is 0, so the prior must not move anything.
        foreach (['2025-03-01', '2025-06-01', '2025-09-01', '2026-01-01'] as $d) {
            $this->match('AAA', 'BBB', 2, 1, $d, 'Friendly');
            $this->match('CCC', 'DDD', 1, 1, $d, 'Friendly');
        }

        $params = app(PointInTimeRatingBuilder::class)->build(self::CUTOFF)->params;
        $this->assertSame(0.0, (float) $params['wc_weight']);

        $service = app(WorldCupFixtureService::class);
        config()->set('model.wc_goal_env_prior', 1_000_000_000);
        $a = $this->totalGoals($service->predictMatch($this->teams['AAA'], $this->teams['BBB'], self::CUTOFF));
        config()->set('model.wc_goal_env_prior', 0.0);
        $b = $this->totalGoals($service->predictMatch($this->teams['AAA'], $this->teams['BBB'], self::CUTOFF));

        $this->assertEqualsWithDelta($a, $b, 1e-9, 'No World Cup history ⇒ prior has no effect');
    }

    private function totalGoals(array $prediction): float
    {
        return $prediction['expected_goals']['home'] + $prediction['expected_goals']['away'];
    }

    private function match(string $home, string $away, int $hs, int $as, string $date, string $tournament): void
    {
        DB::table('matches')->insert([
            'match_date' => $date,
            'home_team_id' => $this->teams[$home]->id,
            'away_team_id' => $this->teams[$away]->id,
            'home_score' => $hs,
            'away_score' => $as,
            'tournament' => $tournament,
            'neutral' => $tournament === 'FIFA World Cup',
            'source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
