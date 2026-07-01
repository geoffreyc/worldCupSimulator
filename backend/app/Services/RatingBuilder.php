<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Computes time-decay-weighted attacking and defensive strengths for every team,
 * expressed as a ratio to the league-average goals per team-game. Recent matches
 * are weighted exponentially more (configurable half-life), so older results fade.
 *
 * Also derives the league baseline goal rate and the home-advantage goal factor,
 * which the prediction service needs.
 */
class RatingBuilder
{
    // Pseudo-matches at league average to shrink low-data teams toward the mean.
    private const PRIOR = 2.0;

    /**
     * @return array{
     *   attack: array<int,float>, defense: array<int,float>,
     *   league_avg_goals: float, home_goal_factor: float
     * }
     */
    public function build(): array
    {
        $halfLife = (float) config('model.half_life_years');
        $strengthWeight = config('model.strength_weight') ?? [];
        $useXg = (bool) config('model.use_xg');
        $refTs = Carbon::parse(DB::table('matches')->max('match_date'))->timestamp;
        $secondsPerYear = 365.25 * 86400;

        $for = [];        // weighted goals scored
        $against = [];    // weighted goals conceded
        $weightSum = [];  // weight of matches played

        $leagueGoalsW = 0.0;   // weighted total goals
        $leagueGamesW = 0.0;   // weighted team-games (2 per match)
        $homeGoalsW = 0.0;     // weighted home goals (non-neutral)
        $awayGoalsW = 0.0;     // weighted away goals (non-neutral)
        $venueW = 0.0;

        DB::table('matches')
            ->select(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'home_xg', 'away_xg', 'neutral', 'match_date', 'tournament'])
            ->cursor()
            ->each(function ($m) use (
                &$for, &$against, &$weightSum, &$leagueGoalsW, &$leagueGamesW,
                &$homeGoalsW, &$awayGoalsW, &$venueW, $refTs, $secondsPerYear, $halfLife, $strengthWeight, $useXg
            ) {
                if (! TournamentImportance::counts($m->tournament)) {
                    return;
                }
                $ageYears = (($refTs - Carbon::parse($m->match_date)->timestamp) / $secondsPerYear);
                // Time decay × tournament-importance weight: a World Cup match
                // counts for several friendlies toward the strength estimate.
                $impW = $strengthWeight[TournamentImportance::classify($m->tournament)] ?? 1.0;
                $w = 0.5 ** ($ageYears / $halfLife) * $impW;

                $h = $m->home_team_id;
                $a = $m->away_team_id;

                // Prefer xG for the strength signal where available (falls back to goals).
                $hg = $useXg && $m->home_xg !== null ? (float) $m->home_xg : $m->home_score;
                $ag = $useXg && $m->away_xg !== null ? (float) $m->away_xg : $m->away_score;

                $for[$h] = ($for[$h] ?? 0) + $w * $hg;
                $against[$h] = ($against[$h] ?? 0) + $w * $ag;
                $weightSum[$h] = ($weightSum[$h] ?? 0) + $w;

                $for[$a] = ($for[$a] ?? 0) + $w * $ag;
                $against[$a] = ($against[$a] ?? 0) + $w * $hg;
                $weightSum[$a] = ($weightSum[$a] ?? 0) + $w;

                $leagueGoalsW += $w * ($hg + $ag);
                $leagueGamesW += 2 * $w;

                if (! $m->neutral) {
                    $homeGoalsW += $w * $m->home_score;
                    $awayGoalsW += $w * $m->away_score;
                    $venueW += $w;
                }
            });

        $leagueAvg = $leagueGamesW > 0 ? $leagueGoalsW / $leagueGamesW : 1.4;

        $attack = [];
        $defense = [];
        foreach ($weightSum as $id => $ws) {
            // Shrinkage toward league average for teams with little (recent) data.
            $avgFor = ($for[$id] + self::PRIOR * $leagueAvg) / ($ws + self::PRIOR);
            $avgAgainst = ($against[$id] + self::PRIOR * $leagueAvg) / ($ws + self::PRIOR);
            $attack[$id] = $avgFor / $leagueAvg;
            $defense[$id] = $avgAgainst / $leagueAvg;
        }

        $avgHome = $venueW > 0 ? $homeGoalsW / $venueW : $leagueAvg;
        $avgAway = $venueW > 0 ? $awayGoalsW / $venueW : $leagueAvg;
        $homeGoalFactor = $avgAway > 0 ? sqrt($avgHome / $avgAway) : 1.0;

        return [
            'attack' => $attack,
            'defense' => $defense,
            'league_avg_goals' => $leagueAvg,
            'home_goal_factor' => $homeGoalFactor,
        ];
    }
}
