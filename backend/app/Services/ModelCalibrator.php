<?php

namespace App\Services;

/**
 * Tunes the model's coefficients against the {@see BacktestEngine} via coordinate
 * descent: starting from the current configuration, it sweeps each parameter
 * over a candidate grid, keeps whichever value lowers the Ranked Probability
 * Score (the standard football-forecast metric), and repeats for a few rounds.
 *
 * Coordinate descent (not full grid search) keeps the cost linear in the number
 * of parameters while still escaping the starting point in the directions that
 * matter most.
 *
 * goal_scale is deliberately NOT tuned by RPS — RPS is nearly indifferent to
 * total goals, so it would drift and skew scorelines. Instead, after the outcome
 * params are fixed, goal_scale is solved analytically to make predicted goals
 * match actual goals (zeroing the over/under-estimation bias).
 */
class ModelCalibrator
{
    /**
     * Candidate values per tunable dot-key. weights.fifa is derived (1 - elo).
     *
     * @var array<string,list<float>>
     */
    private array $grid = [
        // weights.elo is capped at 0.75 and home_advantage at 130 so FIFA stays a
        // meaningful cross-confederation prior — important for World Cup matchups
        // between teams that rarely meet, which the global backtest under-weights.
        'weights.elo' => [0.5, 0.55, 0.6, 0.65, 0.7, 0.75],
        // Squad market-value weight; FIFA takes the remainder (1 - elo - mv).
        'weights.mv' => [0.0, 0.1, 0.15, 0.2, 0.25, 0.3],
        'strength_coeff' => [0.0005, 0.0007, 0.0009, 0.0011, 0.0013, 0.0016, 0.002, 0.0025],
        'form_beta' => [0.0, 0.05, 0.1, 0.15, 0.2, 0.25],
        // Elo points of power per day of rest advantage (capped at rest_cap_days).
        // 0 = fatigue ignored; the fresher side is favoured for values > 0.
        'rest_coeff' => [0.0, 2.0, 4.0, 6.0, 8.0, 12.0],
        'half_life_years' => [2.0, 2.5, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0],
        'dixon_coles_rho' => [-0.25, -0.2, -0.15, -0.1, -0.06, -0.03, 0.0],
        'elo.home_advantage' => [50, 70, 90, 110, 130],
        // Per-confederation power offset (Elo points), relative to UEFA (the
        // fixed reference, held at 0). Captures systematic inter-confederation
        // mis-rating — the main structural lever for World Cup matchups.
        'confederation_adj.CONMEBOL' => [-120, -80, -40, 0, 40, 80, 120, 160],
        'confederation_adj.CAF' => [-120, -80, -40, 0, 40, 80, 120],
        'confederation_adj.AFC' => [-160, -120, -80, -40, 0, 40, 80],
        'confederation_adj.CONCACAF' => [-120, -80, -40, 0, 40, 80],
        'confederation_adj.OFC' => [-160, -120, -80, -40, 0, 40, 80],
    ];

    public function __construct(private readonly BacktestEngine $engine)
    {
    }

    /**
     * @param  callable|null  $progress  fn(string $key, float $value, float $rps): void
     * @return array{overrides:array<string,float>,before:array,after:array,evaluations:int}
     */
    public function calibrate(array $opts = [], ?callable $progress = null): array
    {
        $rounds = (int) ($opts['rounds'] ?? 2);

        $current = ['goal_scale' => (float) config('model.goal_scale')];
        foreach (array_keys($this->grid) as $key) {
            $current[$key] = (float) config("model.{$key}");
        }

        $before = $this->engine->evaluate($this->coupled($current), $opts + ['full' => true]);
        $bestRps = $before['rps'];
        $evaluations = 1;

        for ($round = 0; $round < $rounds; $round++) {
            $improved = false;

            foreach ($this->grid as $key => $candidates) {
                $bestValue = $current[$key];

                foreach ($candidates as $value) {
                    if ($value === $current[$key]) {
                        continue;
                    }
                    $trial = $current;
                    $trial[$key] = $value;

                    $metrics = $this->engine->evaluate($this->coupled($trial), $opts);
                    $evaluations++;
                    $progress && $progress($key, $value, $metrics['rps']);

                    if ($metrics['rps'] < $bestRps - 1e-9) {
                        $bestRps = $metrics['rps'];
                        $bestValue = $value;
                    }
                }

                if ($bestValue !== $current[$key]) {
                    $current[$key] = $bestValue;
                    $improved = true;
                }
            }

            if (! $improved) {
                break;
            }
        }

        // Fit goal_scale to neutralise the goal-total bias at the tuned outcome params.
        $fit = $this->engine->evaluate($this->coupled($current), $opts + ['full' => true]);
        if ($fit['avg_pred_goals'] > 1e-6) {
            $current['goal_scale'] = round($current['goal_scale'] * $fit['avg_actual_goals'] / $fit['avg_pred_goals'], 4);
        }

        $after = $this->engine->evaluate($this->coupled($current), $opts + ['full' => true]);

        return [
            'overrides' => $this->coupled($current),
            'before' => $before,
            'after' => $after,
            'evaluations' => $evaluations,
        ];
    }

    /** Couple the dependent FIFA weight so elo + fifa + mv sum to 1 (fifa ≥ 0). */
    private function coupled(array $params): array
    {
        $mv = (float) ($params['weights.mv'] ?? 0.0);
        $params['weights.fifa'] = round(max(0.0, 1.0 - $params['weights.elo'] - $mv), 4);

        return $params;
    }
}
