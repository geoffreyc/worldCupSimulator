<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Replays the entire match history in one chronological, leak-free forward pass:
 * for every match it predicts the result using ONLY the state built from prior
 * matches, then updates that state with the actual result. This reproduces the
 * point-in-time prediction (ratings as of the match date) but incrementally, so
 * the whole history is scored in O(N) — fast enough to evaluate hundreds of
 * candidate parameter sets during calibration.
 *
 * The rating accumulation is mathematically equivalent to the batch builders:
 *   - Elo: identical sequential update ({@see EloBuilder}).
 *   - Attack/defense: an exponentially time-decayed running sum, which equals
 *     RatingBuilder's batch decay taken with the reference at the match date.
 *   - Form: the same rolling window ({@see FormBuilder}).
 * The goal-rate + Poisson scoring reuses {@see PredictionService::rates()} and
 * {@see PoissonService}, so the backtest scores exactly as production does.
 */
class BacktestEngine
{
    private const PRIOR = 2.0;
    private const SECONDS_PER_YEAR = 31557600; // 365.25 * 86400
    private const STATS_REFRESH = 400;          // recompute Elo/FIFA distributions every N matches

    /** @var array<int,array{h:int,a:int,hs:int,as:int,ts:int,neutral:bool,imp:string}>|null */
    private ?array $matches = null;

    /** @var list<array{ts:int,team:int,points:float,rank:int}>|null */
    private ?array $fifaTimeline = null;

    /** @var list<array{ts:int,team:int,value:float}>|null */
    private ?array $mvTimeline = null;

    /** @var array<int,string>|null  team id => confederation */
    private ?array $teamConf = null;

    public function __construct(
        private readonly PredictionService $predictions,
        private readonly PoissonService $poisson,
    ) {
    }

    /**
     * Evaluate one parameter set against the backtest. Pass dot-keyed overrides
     * (e.g. ['weights.elo' => 0.7]); they're applied over config('model.*') for
     * the duration of the pass and restored afterwards.
     *
     * @return array{rps:float,n:int,avg_pred_goals:float,avg_actual_goals:float,goal_bias:float,accuracy?:float,exact_rate?:float}
     */
    public function evaluate(array $overrides = [], array $opts = []): array
    {
        $since = $opts['since'] ?? '2018-01-01';
        $minMatches = (int) ($opts['min_matches'] ?? 8);
        $full = (bool) ($opts['full'] ?? false);
        $wcOnly = (bool) ($opts['wc_only'] ?? false);
        $sinceTs = strtotime($since);

        $original = config('model');
        foreach ($overrides as $key => $value) {
            config(["model.{$key}" => $value]);
        }

        try {
            return $this->run($sinceTs, $minMatches, $full, $wcOnly);
        } finally {
            config(['model' => $original]);
        }
    }

    private function run(int $sinceTs, int $minMatches, bool $full, bool $wcOnly = false): array
    {
        $halfLifeSeconds = (float) config('model.half_life_years') * self::SECONDS_PER_YEAR;
        $strengthWeight = config('model.strength_weight') ?? [];
        $useXg = (bool) config('model.use_xg');
        $competitionOnly = (bool) config('model.competition_only');
        $compTiers = config('model.competition_importances') ?? ['world_cup', 'continental'];
        $homeAdv = (float) config('model.elo.home_advantage');
        $kBase = config('model.elo.k_base');
        $eloStart = (float) config('model.elo.start');
        $window = (int) config('model.form_window');
        $maxGoals = (int) config('model.max_goals');
        $rho = (float) config('model.dixon_coles_rho');
        $minStats = (int) config('model.min_matches_for_stats');

        $this->teamConf ??= DB::table('teams')
            ->whereNotNull('confederation')
            ->pluck('confederation', 'id')
            ->all();

        $elo = [];
        $count = [];
        $sFor = [];
        $sAgainst = [];
        $sW = [];
        $lastTs = [];
        $form = [];
        $fifaPts = [];
        $fifaRank = [];

        // Global decayed league aggregates.
        $gGoals = 0.0;
        $gGames = 0.0;
        $gHome = 0.0;
        $gAway = 0.0;
        $gVenue = 0.0;
        $gLastTs = null;

        // Distribution stats for the Elo/FIFA blend (refreshed periodically).
        $eloMean = 1500.0;
        $eloStd = 300.0;
        $fifaMean = 1500.0;
        $fifaStd = 150.0;

        $fifa = $this->fifaTimeline();
        $fifaIdx = 0;
        $fifaCount = count($fifa);

        $mvTl = $this->marketValueTimeline();
        $mvIdx = 0;
        $mvCount = count($mvTl);
        $mv = [];              // team id => latest squad value known before the match
        $mvMean = 7.8;
        $mvStd = 0.6;

        $rpsSum = 0.0;
        $predGoals = 0.0;
        $actualGoals = 0.0;
        $n = 0;
        $hits = 0;
        $exact = 0;
        $processed = 0;

        foreach ($this->matchRows() as $m) {
            $t = $m['ts'];

            // Competition-only mode: ignore friendlies/qualifiers entirely — they
            // neither update team state nor get scored.
            if ($competitionOnly && ! in_array($m['imp'], $compTiers, true)) {
                continue;
            }

            // Apply FIFA rankings known strictly before this match.
            while ($fifaIdx < $fifaCount && $fifa[$fifaIdx]['ts'] < $t) {
                $row = $fifa[$fifaIdx];
                $fifaPts[$row['team']] = $row['points'];
                $fifaRank[$row['team']] = $row['rank'];
                $fifaIdx++;
            }

            // Apply squad market-value snapshots known strictly before this match.
            while ($mvIdx < $mvCount && $mvTl[$mvIdx]['ts'] < $t) {
                $mv[$mvTl[$mvIdx]['team']] = $mvTl[$mvIdx]['value'];
                $mvIdx++;
            }

            if ($processed % self::STATS_REFRESH === 0 && $processed > 0) {
                [$eloMean, $eloStd] = $this->distribution($elo, $count, $minStats);
                [$fifaMean, $fifaStd] = $this->meanStd(array_values($fifaPts));
                [$mvMean, $mvStd] = $this->meanStd(array_map('log10', array_filter(array_values($mv), fn ($v) => $v > 0)));
            }

            $h = $m['h'];
            $a = $m['a'];

            $evaluate = $t >= $sinceTs
                && (! $wcOnly || $m['imp'] === 'world_cup')
                && ($count[$h] ?? 0) >= $minMatches
                && ($count[$a] ?? 0) >= $minMatches;

            if ($evaluate) {
                $leagueAvg = $gGames > 0 ? $this->decay($gGoals, $gLastTs, $t, $halfLifeSeconds)
                    / $this->decay($gGames, $gLastTs, $t, $halfLifeSeconds) : 1.4;
                $homeFactor = $this->homeFactor($gHome, $gAway, $gVenue, $gLastTs, $t, $halfLifeSeconds, $leagueAvg);

                $params = [
                    'league_avg_goals' => $leagueAvg,
                    'home_goal_factor' => $homeFactor,
                    'elo_mean' => $eloMean,
                    'elo_std' => $eloStd,
                    'fifa_mean' => $fifaMean,
                    'fifa_std' => $fifaStd,
                    'mv_mean' => $mvMean,
                    'mv_std' => $mvStd,
                ];

                $homeIn = $this->inputs($h, $elo, $eloStart, $sFor, $sAgainst, $sW, $lastTs, $t, $halfLifeSeconds, $leagueAvg, $form, $fifaPts, $fifaRank, $mv);
                $awayIn = $this->inputs($a, $elo, $eloStart, $sFor, $sAgainst, $sW, $lastTs, $t, $halfLifeSeconds, $leagueAvg, $form, $fifaPts, $fifaRank, $mv);

                // Predict with the match's real venue: the neutral flag drives home advantage.
                $rates = $this->predictions->rates($homeIn, $awayIn, $params, $m['neutral']);

                $matrix = $this->poisson->scoreMatrix($rates['home'], $rates['away'], $maxGoals, $rho);
                $oc = $this->poisson->outcomeProbabilities($matrix);

                $ah = $m['hs'] > $m['as'] ? 1 : 0;
                $ad = $m['hs'] === $m['as'] ? 1 : 0;
                $aa = $m['hs'] < $m['as'] ? 1 : 0;

                $c1p = $oc['home_win'];
                $c2p = $oc['home_win'] + $oc['draw'];
                $rpsSum += (($c1p - $ah) ** 2 + ($c2p - ($ah + $ad)) ** 2) / 2;

                $predGoals += $rates['home'] + $rates['away'];
                $actualGoals += $m['hs'] + $m['as'];
                $n++;

                if ($full) {
                    $predOutcome = $oc['home_win'] >= $oc['draw'] && $oc['home_win'] >= $oc['away_win'] ? 'h'
                        : ($oc['away_win'] >= $oc['draw'] ? 'a' : 'd');
                    $actOutcome = $ah ? 'h' : ($ad ? 'd' : 'a');
                    if ($predOutcome === $actOutcome) {
                        $hits++;
                    }
                    $ml = $this->poisson->mostLikelyScore($matrix);
                    if ($ml['home'] === $m['hs'] && $ml['away'] === $m['as']) {
                        $exact++;
                    }
                }
            }

            // --- Update state with the actual result ---
            $eh = $elo[$h] ??= $eloStart;
            $ea = $elo[$a] ??= $eloStart;
            $adv = $m['neutral'] ? 0.0 : $homeAdv;
            $expHome = 1.0 / (1.0 + 10 ** (-(($eh + $adv) - $ea) / 400.0));
            $resultHome = $m['hs'] > $m['as'] ? 1.0 : ($m['hs'] === $m['as'] ? 0.5 : 0.0);
            $gd = abs($m['hs'] - $m['as']);
            $gMult = $gd <= 1 ? 1.0 : ($gd === 2 ? 1.5 : (11 + $gd) / 8.0);
            $k = $kBase[$m['imp']];
            $delta = $k * $gMult * ($resultHome - $expHome);
            $elo[$h] = $eh + $delta;
            $elo[$a] = $ea - $delta;

            // Tournament-importance weight — mirrors RatingBuilder: this match
            // counts $impW times toward the strength/league aggregates.
            $impW = $strengthWeight[$m['imp']] ?? 1.0;

            // Prefer xG for the strength signal where available (Elo + venue factor use actual goals).
            $hgv = $useXg && $m['hxg'] !== null ? $m['hxg'] : $m['hs'];
            $agv = $useXg && $m['axg'] !== null ? $m['axg'] : $m['as'];

            $this->accumulate($sFor, $sAgainst, $sW, $lastTs, $h, $hgv, $agv, $t, $halfLifeSeconds, $impW);
            $this->accumulate($sFor, $sAgainst, $sW, $lastTs, $a, $agv, $hgv, $t, $halfLifeSeconds, $impW);

            $gf = $this->decay($gGoals, $gLastTs, $t, $halfLifeSeconds);
            $gm = $this->decay($gGames, $gLastTs, $t, $halfLifeSeconds);
            $gGoals = $gf + $impW * ($hgv + $agv);
            $gGames = $gm + $impW * 2;
            if (! $m['neutral']) {
                $gHome = $this->decay($gHome, $gLastTs, $t, $halfLifeSeconds) + $impW * $m['hs'];
                $gAway = $this->decay($gAway, $gLastTs, $t, $halfLifeSeconds) + $impW * $m['as'];
                $gVenue = $this->decay($gVenue, $gLastTs, $t, $halfLifeSeconds) + $impW;
            } else {
                $gHome = $this->decay($gHome, $gLastTs, $t, $halfLifeSeconds);
                $gAway = $this->decay($gAway, $gLastTs, $t, $halfLifeSeconds);
                $gVenue = $this->decay($gVenue, $gLastTs, $t, $halfLifeSeconds);
            }
            $gLastTs = $t;

            $this->pushForm($form, $h, $m['hs'], $m['as'], $window);
            $this->pushForm($form, $a, $m['as'], $m['hs'], $window);

            $count[$h] = ($count[$h] ?? 0) + 1;
            $count[$a] = ($count[$a] ?? 0) + 1;
            $processed++;
        }

        $result = [
            'rps' => $n > 0 ? $rpsSum / $n : 0.0,
            'n' => $n,
            'avg_pred_goals' => $n > 0 ? $predGoals / $n : 0.0,
            'avg_actual_goals' => $n > 0 ? $actualGoals / $n : 0.0,
            'goal_bias' => $n > 0 ? ($predGoals - $actualGoals) / $n : 0.0,
        ];

        if ($full) {
            $result['accuracy'] = $n > 0 ? $hits / $n : 0.0;
            $result['exact_rate'] = $n > 0 ? $exact / $n : 0.0;
        }

        return $result;
    }

    /** Build prediction inputs for a team from the incremental state, decayed to $t. */
    private function inputs(int $id, array &$elo, float $eloStart, array &$sFor, array &$sAgainst, array &$sW, array &$lastTs, int $t, float $hl, float $leagueAvg, array &$form, array &$fifaPts, array &$fifaRank, array &$mv): RatingInputs
    {
        $factor = isset($lastTs[$id]) ? 0.5 ** (($t - $lastTs[$id]) / $hl) : 0.0;
        $w = ($sW[$id] ?? 0) * $factor;
        $avgFor = (($sFor[$id] ?? 0) * $factor + self::PRIOR * $leagueAvg) / ($w + self::PRIOR);
        $avgAgainst = (($sAgainst[$id] ?? 0) * $factor + self::PRIOR * $leagueAvg) / ($w + self::PRIOR);

        $results = $form[$id] ?? [];
        $ordered = array_reverse($results); // most-recent first

        // Days since this team's previous match (lastTs is set the first time a
        // team appears, so it's null only before a team's debut).
        $restDays = isset($lastTs[$id]) ? ($t - $lastTs[$id]) / 86400 : null;

        return new RatingInputs(
            code: (string) $id,
            name: (string) $id,
            flag: null,
            confederation: $this->teamConf[$id] ?? null,
            elo: $elo[$id] ?? $eloStart,
            attack: $avgFor / $leagueAvg,
            defense: $avgAgainst / $leagueAvg,
            formScore: $this->formScore($ordered),
            fifaRank: $fifaRank[$id] ?? null,
            fifaPoints: $fifaPts[$id] ?? null,
            streakType: $ordered[0]['result'] ?? null,
            streakLen: 0,
            lastResults: $ordered,
            restDays: $restDays,
            marketValue: $mv[$id] ?? null,
        );
    }

    private function accumulate(array &$sFor, array &$sAgainst, array &$sW, array &$lastTs, int $id, float $gf, float $ga, int $t, float $hl, float $impW = 1.0): void
    {
        $factor = isset($lastTs[$id]) ? 0.5 ** (($t - $lastTs[$id]) / $hl) : 1.0;
        $sFor[$id] = ($sFor[$id] ?? 0) * $factor + $impW * $gf;
        $sAgainst[$id] = ($sAgainst[$id] ?? 0) * $factor + $impW * $ga;
        $sW[$id] = ($sW[$id] ?? 0) * $factor + $impW;
        $lastTs[$id] = $t;
    }

    private function decay(float $value, ?int $lastTs, int $t, float $hl): float
    {
        if ($lastTs === null) {
            return $value;
        }

        return $value * 0.5 ** (($t - $lastTs) / $hl);
    }

    private function homeFactor(float $gHome, float $gAway, float $gVenue, ?int $lastTs, int $t, float $hl, float $leagueAvg): float
    {
        $venue = $this->decay($gVenue, $lastTs, $t, $hl);
        if ($venue <= 0) {
            return 1.0;
        }
        $avgHome = $this->decay($gHome, $lastTs, $t, $hl) / $venue;
        $avgAway = $this->decay($gAway, $lastTs, $t, $hl) / $venue;

        return $avgAway > 0 ? sqrt($avgHome / $avgAway) : 1.0;
    }

    private function pushForm(array &$form, int $id, int $gf, int $ga, int $window): void
    {
        $form[$id][] = ['result' => $gf > $ga ? 'W' : ($gf === $ga ? 'D' : 'L')];
        if (count($form[$id]) > $window) {
            array_shift($form[$id]);
        }
    }

    private function formScore(array $results): float
    {
        $count = count($results);
        $num = 0.0;
        $den = 0.0;
        foreach ($results as $i => $r) {
            $v = $r['result'] === 'W' ? 1.0 : ($r['result'] === 'D' ? 0.0 : -1.0);
            $w = $count - $i;
            $num += $w * $v;
            $den += $w;
        }

        return $den > 0 ? $num / $den : 0.0;
    }

    private function distribution(array $elo, array $count, int $minStats): array
    {
        $vals = [];
        foreach ($elo as $id => $v) {
            if (($count[$id] ?? 0) >= $minStats) {
                $vals[] = $v;
            }
        }

        return $this->meanStd($vals);
    }

    private function meanStd(array $values): array
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null));
        $count = count($values);
        if ($count === 0) {
            return [0.0, 1.0];
        }
        $mean = array_sum($values) / $count;
        $var = 0.0;
        foreach ($values as $v) {
            $var += ($v - $mean) ** 2;
        }
        $std = sqrt($var / $count);

        return [$mean, $std > 0 ? $std : 1.0];
    }

    /** @return list<array{h:int,a:int,hs:int,as:int,ts:int,neutral:bool,imp:string}> */
    private function matchRows(): array
    {
        if ($this->matches !== null) {
            return $this->matches;
        }

        $rows = DB::table('matches')
            ->orderBy('match_date')
            ->orderBy('id')
            ->get(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'home_xg', 'away_xg', 'match_date', 'neutral', 'tournament']);

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'h' => (int) $r->home_team_id,
                'a' => (int) $r->away_team_id,
                'hs' => (int) $r->home_score,
                'as' => (int) $r->away_score,
                'hxg' => $r->home_xg !== null ? (float) $r->home_xg : null,
                'axg' => $r->away_xg !== null ? (float) $r->away_xg : null,
                'ts' => strtotime($r->match_date),
                'neutral' => (bool) $r->neutral,
                'imp' => TournamentImportance::classify($r->tournament),
            ];
        }

        return $this->matches = $out;
    }

    /** @return list<array{ts:int,team:int,points:float,rank:int}> */
    private function fifaTimeline(): array
    {
        if ($this->fifaTimeline !== null) {
            return $this->fifaTimeline;
        }

        $rows = DB::table('fifa_rankings')
            ->orderBy('rank_date')
            ->orderBy('id')
            ->get(['team_id', 'rank', 'total_points', 'rank_date']);

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'ts' => strtotime($r->rank_date),
                'team' => (int) $r->team_id,
                'points' => (float) $r->total_points,
                'rank' => (int) $r->rank,
            ];
        }

        return $this->fifaTimeline = $out;
    }

    /** @return list<array{ts:int,team:int,value:float}> ordered by date */
    private function marketValueTimeline(): array
    {
        if ($this->mvTimeline !== null) {
            return $this->mvTimeline;
        }

        $rows = DB::table('team_market_values')
            ->orderBy('as_of_date')
            ->orderBy('id')
            ->get(['team_id', 'squad_value_eur', 'as_of_date']);

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'ts' => strtotime($r->as_of_date),
                'team' => (int) $r->team_id,
                'value' => (float) $r->squad_value_eur,
            ];
        }

        return $this->mvTimeline = $out;
    }
}
