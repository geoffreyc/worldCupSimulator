<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes the rating signals (Elo, time-decay attack/defense strengths,
 * recent form, league/distribution stats) AS OF a cutoff date — using only
 * matches dated strictly before it, and the latest FIFA ranking before it.
 *
 * This is the "point-in-time" twin of the nightly cache builders
 * ({@see EloBuilder}, {@see RatingBuilder}, {@see FormBuilder},
 * {@see \App\Console\Commands\CacheRebuild}). It mirrors their maths exactly,
 * with one deliberate difference: the time-decay reference is the cutoff, not
 * the latest match overall — so a fixture is predicted with the world as it was
 * the day before kickoff, never with hindsight.
 *
 * Elo, attack and defense are accumulated for every team in one chronological
 * pass (a team's Elo needs its opponents' running Elo); outputs are read back
 * per team via the returned {@see PointInTimeRatings}.
 */
class PointInTimeRatingBuilder
{
    // Pseudo-matches at league average to shrink low-data teams toward the mean
    // (kept identical to RatingBuilder).
    private const PRIOR = 2.0;

    public function build(string $cutoff): PointInTimeRatings
    {
        $eloStart = (float) config('model.elo.start');
        $homeAdv = (float) config('model.elo.home_advantage');
        $kBase = config('model.elo.k_base');
        $halfLife = (float) config('model.half_life_years');
        $window = (int) config('model.form_window');
        $minMatches = (int) config('model.min_matches_for_stats');
        $useXg = (bool) config('model.use_xg');

        $refTs = Carbon::parse($cutoff)->timestamp;
        $secondsPerYear = 365.25 * 86400;

        $elo = [];
        $matchesUsed = [];

        $for = [];        // weighted goals scored
        $against = [];    // weighted goals conceded
        $weightSum = [];  // weight of matches played

        $leagueGoalsW = 0.0;
        $leagueGamesW = 0.0;
        $homeGoalsW = 0.0;
        $awayGoalsW = 0.0;
        $venueW = 0.0;

        $recent = [];     // teamId => list of recent results (ascending), trimmed to $window

        DB::table('matches')
            ->where('match_date', '<', $cutoff)
            ->select(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'home_xg', 'away_xg', 'tournament', 'neutral', 'match_date'])
            ->orderBy('match_date')
            ->orderBy('id')
            ->cursor()
            ->each(function ($m) use (
                &$elo, &$matchesUsed, &$for, &$against, &$weightSum,
                &$leagueGoalsW, &$leagueGamesW, &$homeGoalsW, &$awayGoalsW, &$venueW, &$recent,
                $eloStart, $homeAdv, $kBase, $halfLife, $refTs, $secondsPerYear, $window, $useXg
            ) {
                if (! TournamentImportance::counts($m->tournament)) {
                    return;
                }
                $h = $m->home_team_id;
                $a = $m->away_team_id;
                $hs = (int) $m->home_score;
                $as = (int) $m->away_score;
                // Prefer xG for the strength signal where available (Elo/form use actual results).
                $hg = $useXg && $m->home_xg !== null ? (float) $m->home_xg : $hs;
                $ag = $useXg && $m->away_xg !== null ? (float) $m->away_xg : $as;

                // --- Elo (chronological, identical to EloBuilder) ---
                $eh = $elo[$h] ??= $eloStart;
                $ea = $elo[$a] ??= $eloStart;

                $adv = $m->neutral ? 0.0 : $homeAdv;
                $expHome = 1.0 / (1.0 + 10 ** (-(($eh + $adv) - $ea) / 400.0));
                $resultHome = $hs > $as ? 1.0 : ($hs === $as ? 0.5 : 0.0);

                $gd = abs($hs - $as);
                $gMult = $gd <= 1 ? 1.0 : ($gd === 2 ? 1.5 : (11 + $gd) / 8.0);
                $k = $kBase[$this->importance($m->tournament)];

                $delta = $k * $gMult * ($resultHome - $expHome);
                $elo[$h] = $eh + $delta;
                $elo[$a] = $ea - $delta;

                $matchesUsed[$h] = ($matchesUsed[$h] ?? 0) + 1;
                $matchesUsed[$a] = ($matchesUsed[$a] ?? 0) + 1;

                // --- Attack/defense (time-decay vs cutoff, identical to RatingBuilder) ---
                // strtotime (not Carbon::parse) in this hot loop — it runs per row
                // over the full history, for every distinct cutoff date.
                $ageYears = ($refTs - strtotime($m->match_date)) / $secondsPerYear;
                $w = 0.5 ** ($ageYears / $halfLife);

                $for[$h] = ($for[$h] ?? 0) + $w * $hg;
                $against[$h] = ($against[$h] ?? 0) + $w * $ag;
                $weightSum[$h] = ($weightSum[$h] ?? 0) + $w;

                $for[$a] = ($for[$a] ?? 0) + $w * $ag;
                $against[$a] = ($against[$a] ?? 0) + $w * $hg;
                $weightSum[$a] = ($weightSum[$a] ?? 0) + $w;

                $leagueGoalsW += $w * ($hg + $ag);
                $leagueGamesW += 2 * $w;

                if (! $m->neutral) {
                    $homeGoalsW += $w * $hs;
                    $awayGoalsW += $w * $as;
                    $venueW += $w;
                }

                // --- Recent form (rolling last-$window per team) ---
                $this->pushRecent($recent, $h, $hs, $as, $m->match_date, $window);
                $this->pushRecent($recent, $a, $as, $hs, $m->match_date, $window);
            });

        $leagueAvg = $leagueGamesW > 0 ? $leagueGoalsW / $leagueGamesW : 1.4;

        $attack = [];
        $defense = [];
        $eloForStats = [];
        foreach ($weightSum as $id => $ws) {
            $avgFor = ($for[$id] + self::PRIOR * $leagueAvg) / ($ws + self::PRIOR);
            $avgAgainst = ($against[$id] + self::PRIOR * $leagueAvg) / ($ws + self::PRIOR);
            $attack[$id] = $avgFor / $leagueAvg;
            $defense[$id] = $avgAgainst / $leagueAvg;
        }
        foreach ($elo as $id => $value) {
            if (($matchesUsed[$id] ?? 0) >= $minMatches) {
                $eloForStats[] = $value;
            }
        }

        $avgHome = $venueW > 0 ? $homeGoalsW / $venueW : $leagueAvg;
        $avgAway = $venueW > 0 ? $awayGoalsW / $venueW : $leagueAvg;
        $homeGoalFactor = $avgAway > 0 ? sqrt($avgHome / $avgAway) : 1.0;

        // Form per team (results stored ascending → reverse to most-recent-first).
        $form = [];
        foreach ($recent as $id => $results) {
            $ordered = array_reverse($results);
            $form[$id] = [
                'form_score' => $this->formScore($ordered),
                'streak_type' => $ordered[0]['result'] ?? null,
                'streak_len' => $this->streakLen($ordered),
                'last_results' => $ordered,
            ];
        }

        // FIFA ranking as of the cutoff (latest row strictly before it).
        $fifa = [];
        $fifaPoints = [];
        DB::table('fifa_rankings')
            ->where('rank_date', '<', $cutoff)
            ->orderBy('rank_date')
            ->get(['team_id', 'rank', 'total_points'])
            ->each(function ($r) use (&$fifa, &$fifaPoints) {
                $fifa[$r->team_id] = ['rank' => (int) $r->rank, 'total_points' => (float) $r->total_points];
                $fifaPoints[$r->team_id] = (float) $r->total_points; // last (latest) wins
            });

        // Squad market value as of the cutoff (latest row strictly before it).
        $marketValue = [];
        DB::table('team_market_values')
            ->where('as_of_date', '<', $cutoff)
            ->orderBy('as_of_date')
            ->get(['team_id', 'squad_value_eur'])
            ->each(function ($r) use (&$marketValue) {
                $marketValue[$r->team_id] = (float) $r->squad_value_eur; // latest-before-cutoff wins
            });
        $mvLog = array_map('log10', array_filter($marketValue, fn ($v) => $v > 0));

        [$eloMean, $eloStd] = $this->meanStd($eloForStats);
        [$fifaMean, $fifaStd] = $this->meanStd(array_values($fifaPoints));
        [$mvMean, $mvStd] = $this->meanStd(array_values($mvLog));

        return new PointInTimeRatings(
            elo: $elo,
            attack: $attack,
            defense: $defense,
            form: $form,
            fifa: $fifa,
            marketValue: $marketValue,
            matchesUsed: $matchesUsed,
            params: [
                'elo_mean' => round($eloMean, 2),
                'elo_std' => round($eloStd, 2),
                'fifa_mean' => round($fifaMean, 2),
                'fifa_std' => round($fifaStd, 2),
                'mv_mean' => round($mvMean, 4),
                'mv_std' => round($mvStd, 4),
                'league_avg_goals' => round($leagueAvg, 4),
                'home_goal_factor' => round($homeGoalFactor, 4),
            ],
            cutoff: $cutoff,
        );
    }

    /** Append a result and keep only the most recent $window for a team. */
    private function pushRecent(array &$recent, int $teamId, int $gf, int $ga, string $date, int $window): void
    {
        $recent[$teamId][] = [
            'date' => $date,
            'gf' => $gf,
            'ga' => $ga,
            'result' => $gf > $ga ? 'W' : ($gf === $ga ? 'D' : 'L'),
        ];
        if (count($recent[$teamId]) > $window) {
            array_shift($recent[$teamId]);
        }
    }

    /** Weighted recent points mapped to [-1, 1]; most recent games weighted most. */
    private function formScore(array $results): float
    {
        $n = count($results);
        $num = 0.0;
        $den = 0.0;
        foreach ($results as $i => $r) {
            $v = $r['result'] === 'W' ? 1.0 : ($r['result'] === 'D' ? 0.0 : -1.0);
            $w = $n - $i; // most recent (i=0) heaviest
            $num += $w * $v;
            $den += $w;
        }

        return $den > 0 ? round($num / $den, 4) : 0.0;
    }

    private function streakLen(array $results): int
    {
        $type = $results[0]['result'] ?? null;
        if ($type === null) {
            return 0;
        }
        $len = 0;
        foreach ($results as $r) {
            if ($r['result'] !== $type) {
                break;
            }
            $len++;
        }

        return $len;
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

    private function importance(string $tournament): string
    {
        $t = strtolower($tournament);

        return match (true) {
            str_contains($t, 'qualifi') => 'qualifier',
            str_contains($t, 'world cup') => 'world_cup',
            str_contains($t, 'friendly') => 'friendly',
            str_contains($t, 'euro') ||
            str_contains($t, 'copa am') ||
            str_contains($t, 'african cup') ||
            str_contains($t, 'africa cup') ||
            str_contains($t, 'asian cup') ||
            str_contains($t, 'gold cup') ||
            str_contains($t, 'nations league') ||
            str_contains($t, 'confederations') => 'continental',
            default => 'minor_tournament',
        };
    }
}
