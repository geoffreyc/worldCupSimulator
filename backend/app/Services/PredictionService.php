<?php

namespace App\Services;

use App\Models\ModelMeta;
use App\Models\Team;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * The match-prediction algorithm. Combines three signals — recency-weighted
 * strength (Elo), current FIFA ranking, and recent form — into Poisson goal
 * rates and a scoreline distribution.
 *
 * The pure formula lives in {@see compose()}, which takes already-resolved
 * {@see RatingInputs}. The live entrypoint {@see predict()} resolves those from
 * the precomputed cache tables; the point-in-time path resolves them from
 * ratings recomputed as of a fixture date — both share compose().
 */
class PredictionService
{
    public function __construct(private readonly PoissonService $poisson)
    {
    }

    /** Live prediction: read the current cache tables, then compose. */
    public function predict(string $homeCode, string $awayCode, bool $neutral = true, bool $knockout = false): array
    {
        $home = $this->loadTeam($homeCode);
        $away = $this->loadTeam($awayCode);
        $params = ModelMeta::get('params', []);

        $result = $this->compose(
            RatingInputs::fromModel($home),
            RatingInputs::fromModel($away),
            $params,
            $neutral,
            $knockout,
        );

        $result['head_to_head'] = $this->headToHead($home->id, $away->id);

        return $result;
    }

    /**
     * Pure prediction formula: power-blend → Poisson goal rates → scoreline
     * matrix → outputs. No DB access, no Eloquent — same maths for the live and
     * point-in-time paths. Head-to-head is left to the caller (it needs ids).
     */
    public function compose(RatingInputs $home, RatingInputs $away, array $params, bool $neutral = true, bool $knockout = false): array
    {
        $rates = $this->rates($home, $away, $params, $neutral);
        $lambdaHome = $rates['home'];
        $lambdaAway = $rates['away'];
        $powerHome = $rates['power_home'];
        $powerAway = $rates['power_away'];

        $maxGoals = (int) config('model.max_goals');
        $rho = (float) config('model.dixon_coles_rho');
        $matrix = $this->poisson->scoreMatrix($lambdaHome, $lambdaAway, $maxGoals, $rho);

        $outcome = $this->poisson->outcomeProbabilities($matrix);

        $result = [
            'home' => $this->teamPayload($home, $powerHome),
            'away' => $this->teamPayload($away, $powerAway),
            'neutral' => $neutral,
            'knockout' => $knockout,
            'expected_goals' => [
                'home' => round($lambdaHome, 2),
                'away' => round($lambdaAway, 2),
            ],
            'most_likely_score' => $this->roundProb($this->poisson->mostLikelyScore($matrix)),
            'top_scores' => array_map([$this, 'roundProb'], $this->poisson->topScores($matrix, 5)),
            'outcome' => [
                'home_win' => round($outcome['home_win'], 4),
                'draw' => round($outcome['draw'], 4),
                'away_win' => round($outcome['away_win'], 4),
            ],
        ];

        if ($knockout) {
            // A level game after 90' goes to ~30' extra time (≈ a third of a
            // match's goal expectation), then penalties if still level.
            $etMatrix = $this->poisson->scoreMatrix($lambdaHome / 3, $lambdaAway / 3, $maxGoals, $rho);
            $et = $this->poisson->outcomeProbabilities($etMatrix);

            // Penalties favour the stronger side only slightly (near coin-flip).
            $pPenHome = 1.0 / (1.0 + 10 ** (-($powerHome - $powerAway) / 400.0));

            $drawP = $outcome['draw'];
            $result['advance'] = [
                'home' => round($outcome['home_win'] + $drawP * ($et['home_win'] + $et['draw'] * $pPenHome), 4),
                'away' => round($outcome['away_win'] + $drawP * ($et['away_win'] + $et['draw'] * (1 - $pPenHome)), 4),
            ];
            // How the tie is most likely resolved (sums to 1 with advance).
            $result['knockout_path'] = [
                'regulation' => round($outcome['home_win'] + $outcome['away_win'], 4),
                'extra_time' => round($drawP * ($et['home_win'] + $et['away_win']), 4),
                'penalties' => round($drawP * $et['draw'], 4),
            ];
        }

        return $result;
    }

    /**
     * The Poisson goal-rate formula — the single source of truth for both the
     * live/point-in-time predictions and the calibration backtest. Blends Elo +
     * FIFA into a power gap, scales league-average goals by each side's
     * attack/defense and form, and applies the tunable global goal_scale.
     *
     * @return array{home:float, away:float, power_home:float, power_away:float}
     */
    public function rates(RatingInputs $home, RatingInputs $away, array $params, bool $neutral = true): array
    {
        $league = (float) ($params['league_avg_goals'] ?? 1.4);
        $homeFactor = $neutral ? 1.0 : (float) ($params['home_goal_factor'] ?? 1.0);

        $powerHome = $this->power($home, $params);
        $powerAway = $this->power($away, $params);

        $coeff = (float) config('model.strength_coeff');
        $beta = (float) config('model.form_beta');
        $scale = (float) config('model.goal_scale', 1.0);

        $g = $coeff * ($powerHome - $powerAway) + $coeff * $this->restEdge($home, $away);

        $lambdaHome = $league * $home->attack * $away->defense * $homeFactor
            * exp($g) * exp($beta * $home->formScore) * $scale;
        $lambdaAway = $league * $away->attack * $home->defense / $homeFactor
            * exp(-$g) * exp($beta * $away->formScore) * $scale;

        return [
            'home' => min(max($lambdaHome, 0.1), 6.0),
            'away' => min(max($lambdaAway, 0.1), 6.0),
            'power_home' => $powerHome,
            'power_away' => $powerAway,
        ];
    }

    /**
     * Freshness edge in Elo points favouring the better-rested side: the
     * difference in days of rest (each capped at rest_cap_days, beyond which a
     * team is fully recovered) times rest_coeff. Zero unless both sides carry a
     * rest figure (scheduled matches only) and rest_coeff is tuned above 0.
     */
    private function restEdge(RatingInputs $home, RatingInputs $away): float
    {
        $restCoeff = (float) config('model.rest_coeff', 0.0);
        if ($restCoeff === 0.0 || $home->restDays === null || $away->restDays === null) {
            return 0.0;
        }

        $cap = (float) config('model.rest_cap_days', 7.0);

        return $restCoeff * (min($home->restDays, $cap) - min($away->restDays, $cap));
    }

    private function loadTeam(string $code): Team
    {
        $team = Team::with(['rating', 'form', 'latestFifaRanking', 'latestMarketValue'])
            ->where('code', $code)
            ->orWhere('name', $code)
            ->first();

        if (! $team) {
            throw new ModelNotFoundException("Unknown team: {$code}");
        }

        return $team;
    }

    /** Blend Elo and FIFA ranking into a single power value on the Elo scale. */
    private function power(RatingInputs $team, array $params): float
    {
        $base = $this->basePower($team, $params);

        // Per-confederation correction (Elo points), learned by the calibrator.
        $adj = config('model.confederation_adj') ?? [];

        return $base + (float) ($adj[$team->confederation] ?? 0);
    }

    /**
     * Blend Elo, FIFA ranking and squad market value into one Elo-scale power.
     * FIFA points and (log) market value are each mapped onto the Elo
     * distribution, then weight-averaged. Missing signals (no FIFA rank, no
     * market value) drop out and the remaining weights renormalise, so Elo
     * alone still yields a sensible power. Weights sum to 1 when all present.
     */
    private function basePower(RatingInputs $team, array $params): float
    {
        $eloMean = (float) ($params['elo_mean'] ?? 1500);
        $eloStd = (float) ($params['elo_std'] ?? 300);
        $weights = config('model.weights');

        // Elo always present — it anchors the scale.
        $sum = $weights['elo'] * $team->elo;
        $wSum = $weights['elo'];

        if ($team->fifaPoints !== null) {
            $fifaMean = (float) ($params['fifa_mean'] ?? 1500);
            $fifaStd = (float) ($params['fifa_std'] ?? 150);
            $fifaAsElo = $eloMean + (($team->fifaPoints - $fifaMean) / $fifaStd) * $eloStd;
            $sum += $weights['fifa'] * $fifaAsElo;
            $wSum += $weights['fifa'];
        }

        $wMv = (float) ($weights['mv'] ?? 0.0);
        if ($wMv > 0 && $team->marketValue !== null && $team->marketValue > 0) {
            $mvMean = (float) ($params['mv_mean'] ?? 7.8);
            $mvStd = (float) ($params['mv_std'] ?? 0.6);
            // Market value is ~log-normal, so blend on the log10 scale.
            $mvAsElo = $eloMean + ((log10($team->marketValue) - $mvMean) / $mvStd) * $eloStd;
            $sum += $wMv * $mvAsElo;
            $wSum += $wMv;
        }

        return $wSum > 0 ? $sum / $wSum : $team->elo;
    }

    private function teamPayload(RatingInputs $team, float $power): array
    {
        return [
            'code' => $team->code,
            'name' => $team->name,
            'flag' => $team->flag,
            'confederation' => $team->confederation,
            'elo' => round($team->elo, 0),
            'power' => round($power, 0),
            'fifa_rank' => $team->fifaRank,
            'market_value' => $team->marketValue !== null ? (int) round($team->marketValue) : null,
            'rest_days' => $team->restDays !== null ? (int) round($team->restDays) : null,
            'form' => [
                'streak_type' => $team->streakType,
                'streak_len' => $team->streakLen,
                'form_score' => $team->formScore,
                'recent' => collect($team->lastResults)
                    ->take(5)
                    ->map(fn ($r) => $r['result'])
                    ->values(),
            ],
        ];
    }

    private function roundProb(array $score): array
    {
        $score['prob'] = round($score['prob'], 4);

        return $score;
    }

    private function headToHead(int $homeId, int $awayId): array
    {
        $rows = DB::table('matches')
            ->where(function ($q) use ($homeId, $awayId) {
                $q->where(fn ($w) => $w->where('home_team_id', $homeId)->where('away_team_id', $awayId))
                    ->orWhere(fn ($w) => $w->where('home_team_id', $awayId)->where('away_team_id', $homeId));
            })
            ->get(['home_team_id', 'home_score', 'away_score']);

        $homeWins = $draws = $awayWins = 0;
        foreach ($rows as $r) {
            $homePerspective = $r->home_team_id === $homeId
                ? $r->home_score <=> $r->away_score
                : $r->away_score <=> $r->home_score;
            match ($homePerspective) {
                1 => $homeWins++,
                0 => $draws++,
                -1 => $awayWins++,
            };
        }

        return [
            'played' => $rows->count(),
            'home_wins' => $homeWins,
            'draws' => $draws,
            'away_wins' => $awayWins,
        ];
    }
}
