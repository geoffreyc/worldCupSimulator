<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Services\WorldCupFixtureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorldCupBracketEndpointTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> team code => id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Full tournament: 48 teams, FIFA ranks, 12 groups, 72 group fixtures.
        $this->seed();
        $this->ids = Team::pluck('id', 'code')->all();
    }

    public function test_bracket_returns_the_complete_knockout_tree(): void
    {
        $res = $this->getJson('/api/wc2026/bracket')->assertOk()->json();

        $this->assertSame('2026 FIFA World Cup', $res['tournament']);
        $this->assertFalse($res['all_groups_complete']); // no real results yet

        $counts = [];
        foreach ($res['rounds'] as $round) {
            $counts[$round['key']] = count($round['matches']);
        }
        $this->assertSame(['R32' => 16, 'R16' => 8, 'QF' => 4, 'SF' => 2, 'final' => 1, 'third' => 1], $counts);

        // Every group has four teams; twelve groups in all.
        $this->assertCount(12, $res['groups']);
        foreach ($res['groups'] as $g) {
            $this->assertCount(4, $g['standings']);
        }

        // Exactly eight of the twelve third-placed teams qualify.
        $this->assertCount(12, $res['third_place_race']);
        $qualified = array_filter($res['third_place_race'], fn ($t) => $t['qualified']);
        $this->assertCount(8, $qualified);

        $this->assertNotNull($res['champion']);
        $this->assertArrayHasKey('code', $res['champion']);
    }

    public function test_every_knockout_match_resolves_two_teams(): void
    {
        $res = $this->getJson('/api/wc2026/bracket')->assertOk()->json();

        foreach ($res['rounds'] as $round) {
            foreach ($round['matches'] as $m) {
                $this->assertNotEmpty($m['home']['code'], "match {$m['match']} home resolved");
                $this->assertNotEmpty($m['away']['code'], "match {$m['match']} away resolved");
                $this->assertContains($m['winner'], ['home', 'away'], "match {$m['match']} has a winner side");
                $this->assertArrayHasKey('advance', $m['predicted']);
            }
        }
    }

    public function test_third_place_slots_obey_the_annex_c_group_pools(): void
    {
        $res = $this->getJson('/api/wc2026/bracket')->assertOk()->json();

        // Which group each qualifying third-placed team comes from.
        $thirdGroupOf = [];
        foreach ($res['groups'] as $g) {
            foreach ($g['standings'] as $row) {
                if ($row['rank'] === 3) {
                    $thirdGroupOf[$row['code']] = $g['letter'];
                }
            }
        }

        $matches = [];
        foreach ($res['rounds'] as $round) {
            foreach ($round['matches'] as $m) {
                $matches[$m['match']] = $m;
            }
        }

        $pools = config('wc2026.third_place.pools');
        foreach ($pools as $slot => $pool) {
            $away = $matches[$slot]['away']['code'];
            $this->assertArrayHasKey($away, $thirdGroupOf, "match $slot away should be a third-placed team");
            $letter = $thirdGroupOf[$away];
            $this->assertStringContainsString(
                $letter,
                $pool,
                "match $slot drew its third-placed team from group $letter, outside pool $pool"
            );
        }
    }

    public function test_group_marked_complete_and_standings_follow_real_results(): void
    {
        // Play all six Group A games for real (MEX win out → tops the group).
        $this->playWorldCup('MEX', 'RSA', 2, 0, '2026-06-11');
        $this->playWorldCup('KOR', 'CZE', 1, 0, '2026-06-11');
        $this->playWorldCup('CZE', 'RSA', 0, 0, '2026-06-18');
        $this->playWorldCup('MEX', 'KOR', 1, 0, '2026-06-18');
        $this->playWorldCup('CZE', 'MEX', 0, 3, '2026-06-24');
        $this->playWorldCup('RSA', 'KOR', 1, 1, '2026-06-24');

        $res = $this->getJson('/api/wc2026/bracket')->assertOk()->json();

        $groupA = collect($res['groups'])->firstWhere('letter', 'A');
        $this->assertTrue($groupA['complete']);

        $top = $groupA['standings'][0];
        $this->assertSame('MEX', $top['code']);
        $this->assertSame('W', $top['status']);
        $this->assertSame(9, $top['pts']);
        $this->assertSame(3, $top['real_played']);

        // Group winner is now confirmed, so match 79 (Winner A) has a decided home side.
        $matches = [];
        foreach ($res['rounds'] as $round) {
            foreach ($round['matches'] as $m) {
                $matches[$m['match']] = $m;
            }
        }
        $this->assertSame('MEX', $matches[79]['home']['code']);
        $this->assertTrue($matches[79]['home']['decided']);
    }

    public function test_knockout_actual_orients_score_and_picks_higher_scorer(): void
    {
        $service = app(WorldCupFixtureService::class);

        // Stored ARG 3–1 FRA, in the knockout window.
        $this->rawMatch('ARG', 'FRA', 3, 1, '2026-07-09');

        // Query oriented the other way round (FRA home) — should re-orient.
        $actual = $service->knockoutActual($this->ids['FRA'], $this->ids['ARG']);
        $this->assertNotNull($actual);
        $this->assertTrue($actual['played']);
        $this->assertSame(1, $actual['home']); // FRA
        $this->assertSame(3, $actual['away']); // ARG
        $this->assertSame($this->ids['ARG'], $actual['winner_id']);
    }

    public function test_knockout_actual_resolves_a_level_tie_via_the_shootout(): void
    {
        $service = app(WorldCupFixtureService::class);

        $this->rawMatch('BRA', 'ESP', 1, 1, '2026-07-10');
        DB::table('shootouts')->insert([
            'match_date' => '2026-07-10',
            'home_team_id' => $this->ids['BRA'],
            'away_team_id' => $this->ids['ESP'],
            'winner_team_id' => $this->ids['ESP'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actual = $service->knockoutActual($this->ids['BRA'], $this->ids['ESP']);
        $this->assertSame(1, $actual['home']);
        $this->assertSame(1, $actual['away']);
        $this->assertSame($this->ids['ESP'], $actual['winner_id']);
    }

    public function test_group_stage_meeting_is_not_mistaken_for_a_knockout_result(): void
    {
        $service = app(WorldCupFixtureService::class);

        // A group-stage date (before the knockout window) must be ignored.
        $this->rawMatch('ARG', 'ALG', 4, 0, '2026-06-16');
        $this->assertNull($service->knockoutActual($this->ids['ARG'], $this->ids['ALG']));
    }

    private function playWorldCup(string $home, string $away, int $hs, int $as, string $date): void
    {
        $this->rawMatch($home, $away, $hs, $as, $date, 'FIFA World Cup');
    }

    private function rawMatch(string $home, string $away, int $hs, int $as, string $date, string $tournament = 'FIFA World Cup'): void
    {
        DB::table('matches')->insert([
            'match_date' => $date,
            'home_team_id' => $this->ids[$home],
            'away_team_id' => $this->ids[$away],
            'home_score' => $hs,
            'away_score' => $as,
            'tournament' => $tournament,
            'neutral' => true,
            'source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
