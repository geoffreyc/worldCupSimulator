<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\Wc2026Fixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorldCupFixturesEndpointTest extends TestCase
{
    use RefreshDatabase;

    private array $teams = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['T1', 'T2', 'T3', 'T4'] as $code) {
            $this->teams[$code] = Team::create(['code' => $code, 'name' => $code.'land', 'flag_emoji' => '🏳️']);
        }

        // A little pre-tournament history so ratings/params are well-defined.
        $this->match('T1', 'T2', 2, 0, '2025-09-01');
        $this->match('T3', 'T4', 1, 1, '2025-09-01');

        // Three group fixtures across the three matchdays, plus an unscheduled one.
        $this->fixture('A', 'T1', 'T2', '2026-06-11 18:00:00'); // MD1 — played below
        $this->fixture('A', 'T1', 'T3', '2026-06-18 18:00:00'); // MD2
        $this->fixture('A', 'T1', 'T4', '2026-06-24 18:00:00'); // MD3 — never played
        $this->fixture('A', 'T2', 'T3', null);                  // unscheduled (kickoff NULL)

        // The actual MD1 result (stored T2 home to test re-orientation).
        $this->match('T2', 'T1', 1, 3, '2026-06-11', 'FIFA World Cup');
    }

    private function match(string $home, string $away, int $hs, int $as, string $date, string $tournament = 'Friendly'): void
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

    private function fixture(string $group, string $home, string $away, ?string $kickoff): void
    {
        Wc2026Fixture::create([
            'stage' => 'group',
            'group_letter' => $group,
            'home_team_id' => $this->teams[$home]->id,
            'away_team_id' => $this->teams[$away]->id,
            'kickoff' => $kickoff,
        ]);
    }

    public function test_endpoint_returns_fixtures_grouped_and_sorted_by_date(): void
    {
        $res = $this->getJson('/api/wc2026/fixtures')->assertOk()->json();

        $this->assertSame('2026 FIFA World Cup', $res['tournament']);

        $dates = array_column($res['fixtures_by_date'], 'date');
        // Scheduled dates ascending, then the unscheduled (null) bucket last.
        $this->assertSame(['2026-06-11', '2026-06-18', '2026-06-24', null], $dates);

        $this->assertSame(1, $res['fixtures_by_date'][0]['matchday']);
        $this->assertSame(2, $res['fixtures_by_date'][1]['matchday']);
        $this->assertSame(3, $res['fixtures_by_date'][2]['matchday']);
    }

    public function test_played_fixture_shows_actual_reoriented_to_fixture_home_away(): void
    {
        $res = $this->getJson('/api/wc2026/fixtures')->assertOk()->json();

        $md1 = $res['fixtures_by_date'][0]['fixtures'][0];
        $this->assertSame('T1', $md1['home']['code']);
        $this->assertSame('T2', $md1['away']['code']);

        // Stored as T2 1–3 T1; re-oriented to the fixture (T1 home) → 3–1.
        $this->assertTrue($md1['actual']['played']);
        $this->assertSame(3, $md1['actual']['home']);
        $this->assertSame(1, $md1['actual']['away']);

        // Prediction exists and is cut off at the fixture date.
        $this->assertSame('2026-06-11', $md1['predicted']['cutoff']);
        $this->assertArrayHasKey('most_likely_score', $md1['predicted']);
    }

    public function test_unplayed_fixture_has_no_actual_result(): void
    {
        $res = $this->getJson('/api/wc2026/fixtures')->assertOk()->json();

        $md3 = $res['fixtures_by_date'][2]['fixtures'][0];
        $this->assertSame('2026-06-24', $md3['predicted']['cutoff']);
        $this->assertFalse($md3['actual']['played']);
    }

    public function test_unscheduled_fixture_is_tolerated(): void
    {
        $res = $this->getJson('/api/wc2026/fixtures')->assertOk()->json();

        $bucket = $res['fixtures_by_date'][3];
        $this->assertNull($bucket['date']);
        $this->assertNull($bucket['matchday']);
        $this->assertNull($bucket['fixtures'][0]['predicted']);
        $this->assertFalse($bucket['fixtures'][0]['actual']['played']);
    }

    public function test_own_match_result_does_not_leak_into_its_prediction(): void
    {
        // The MD1 fixture's prediction (cutoff 2026-06-11) must be identical whether
        // or not its own 2026-06-11 result exists in the dataset.
        $withResult = $this->getJson('/api/wc2026/fixtures')->json('fixtures_by_date.0.fixtures.0.predicted');

        DB::table('matches')->where('match_date', '2026-06-11')->delete();
        $withoutResult = $this->getJson('/api/wc2026/fixtures')->json('fixtures_by_date.0.fixtures.0.predicted');

        $this->assertEquals($withoutResult['most_likely_score'], $withResult['most_likely_score']);
        $this->assertEquals($withoutResult['expected_goals'], $withResult['expected_goals']);
    }
}
