<?php

namespace Tests\Feature;

use App\Models\FifaRanking;
use App\Models\Team;
use App\Services\EloBuilder;
use App\Services\PointInTimeRatingBuilder;
use App\Services\RatingBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PointInTimeRatingTest extends TestCase
{
    use RefreshDatabase;

    private function team(string $code): Team
    {
        return Team::create(['code' => $code, 'name' => $code.'land', 'flag_emoji' => '🏳️']);
    }

    private function match(int $home, int $away, int $hs, int $as, string $date, string $tournament = 'Friendly'): void
    {
        DB::table('matches')->insert([
            'match_date' => $date,
            'home_team_id' => $home,
            'away_team_id' => $away,
            'home_score' => $hs,
            'away_score' => $as,
            'tournament' => $tournament,
            'neutral' => false,
            'source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** With use_xg on, xG replaces actual goals for the attack/defense strengths. */
    public function test_xg_replaces_goals_in_strength_when_enabled(): void
    {
        $a = $this->team('AAA');
        $b = $this->team('BBB');
        $x = $this->team('XXX');
        $y = $this->team('YYY');
        // A and B both scored exactly 1 goal, but A generated far more xG.
        $this->xgMatch($a->id, $x->id, 1, 0, 4.0, 0.2);
        $this->xgMatch($b->id, $y->id, 1, 0, 1.0, 0.2);

        $builder = app(RatingBuilder::class);

        config(['model.use_xg' => false]);
        $goals = $builder->build();
        // Same actual goals → identical attack strength.
        $this->assertEqualsWithDelta($goals['attack'][$a->id], $goals['attack'][$b->id], 1e-9);

        config(['model.use_xg' => true]);
        $xg = $builder->build();
        // A's superior xG now lifts its attack strength above B's.
        $this->assertGreaterThan($xg['attack'][$b->id], $xg['attack'][$a->id]);
    }

    /** competition_only mode ignores friendlies across the rating builders. */
    public function test_competition_only_ignores_non_competition_matches(): void
    {
        $a = $this->team('AAA');
        $b = $this->team('BBB');
        $this->match($a->id, $b->id, 3, 0, '2024-01-01', 'Friendly');
        $this->match($a->id, $b->id, 1, 0, '2024-02-01', 'FIFA World Cup');

        $elo = app(EloBuilder::class);

        config(['model.competition_only' => false]);
        $all = $elo->build();
        config(['model.competition_only' => true]);
        $comp = $elo->build();

        // Full model counts both games; competition-only counts just the World Cup one.
        $this->assertSame(2, $all['matches'][$a->id]);
        $this->assertSame(1, $comp['matches'][$a->id]);
        // The World Cup win still moves Elo, so the friendly isn't silently dropping everything.
        $this->assertGreaterThan(1500.0, $comp['elo'][$a->id]);
    }

    private function xgMatch(int $home, int $away, int $hs, int $as, float $hxg, float $axg): void
    {
        DB::table('matches')->insert([
            'match_date' => '2024-01-01',
            'home_team_id' => $home,
            'away_team_id' => $away,
            'home_score' => $hs,
            'away_score' => $as,
            'home_xg' => $hxg,
            'away_xg' => $axg,
            'tournament' => 'FIFA World Cup',
            'neutral' => true,
            'source' => 'test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A match dated on/after the cutoff must never influence the build. */
    public function test_future_matches_do_not_leak_into_a_cutoff_build(): void
    {
        $a = $this->team('AAA');
        $b = $this->team('BBB');

        $this->match($a->id, $b->id, 1, 0, '2026-06-05'); // before cutoff
        $this->match($a->id, $b->id, 4, 0, '2026-06-15'); // AFTER cutoff — must be ignored

        $builder = app(PointInTimeRatingBuilder::class);

        $before = $builder->build('2026-06-12');

        // Physically remove the post-cutoff row; a correct build must be identical.
        DB::table('matches')->where('match_date', '2026-06-15')->delete();
        $after = $builder->build('2026-06-12');

        $this->assertEquals($before->elo, $after->elo);
        $this->assertEquals($before->attack, $after->attack);
        $this->assertEquals($before->defense, $after->defense);
        $this->assertEquals($before->form, $after->form);
        $this->assertEquals($before->matchesUsed[$a->id], $after->matchesUsed[$a->id]);
        $this->assertSame(1, $after->matchesUsed[$a->id]); // only the Jun-05 game counted
    }

    /** Elo reflects results before the cutoff and advances as the cutoff moves past a new game. */
    public function test_elo_progresses_as_the_cutoff_crosses_a_result(): void
    {
        $a = $this->team('AAA');
        $b = $this->team('BBB');

        $this->match($a->id, $b->id, 3, 0, '2026-06-12'); // A wins on Jun 12

        $builder = app(PointInTimeRatingBuilder::class);

        $beforeGame = $builder->build('2026-06-12'); // strict < excludes Jun 12
        $afterGame = $builder->build('2026-06-13');  // now includes Jun 12

        // Before the game neither team has data → Elo defaults to start.
        $this->assertArrayNotHasKey($a->id, $beforeGame->elo);
        // After, the winner's Elo is above the loser's.
        $this->assertGreaterThan($afterGame->elo[$b->id], $afterGame->elo[$a->id]);
    }

    /** FIFA ranking used must be the latest one strictly before the cutoff. */
    public function test_fifa_ranking_respects_the_cutoff(): void
    {
        $a = $this->team('AAA');

        FifaRanking::create(['team_id' => $a->id, 'rank' => 10, 'total_points' => 1500, 'rank_date' => '2026-06-01']);
        FifaRanking::create(['team_id' => $a->id, 'rank' => 5, 'total_points' => 1800, 'rank_date' => '2026-06-14']);

        $ratings = app(PointInTimeRatingBuilder::class)->build('2026-06-12');

        $this->assertSame(10, $ratings->fifa[$a->id]['rank']);
        $this->assertSame(1500.0, $ratings->fifa[$a->id]['total_points']);
    }

    /** Decay is referenced to the cutoff: a result nearer the cutoff weighs more. */
    public function test_decay_reference_is_the_cutoff(): void
    {
        $a = $this->team('AAA');
        $b = $this->team('BBB');

        // A scores heavily long ago, then plays a level game just before the cutoff.
        $this->match($a->id, $b->id, 6, 0, '2018-06-01');
        $this->match($a->id, $b->id, 1, 1, '2026-06-10');

        $near = app(PointInTimeRatingBuilder::class)->build('2026-06-12');

        // With the recent level game weighted most, attack should be well below
        // what the old 6-0 alone would imply (i.e. close-to-or-below average-ish).
        $this->assertLessThan(3.0, $near->attack[$a->id]);
        $this->assertGreaterThan(0.0, $near->attack[$a->id]);
    }
}
