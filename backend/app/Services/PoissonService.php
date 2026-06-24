<?php

namespace App\Services;

/**
 * Builds a scoreline probability matrix from two Poisson goal rates, with the
 * Dixon-Coles low-score dependency correction, and derives the headline
 * outputs (most likely score, top scorelines, match-outcome probabilities).
 */
class PoissonService
{
    /** Poisson PMF for k goals given rate lambda. */
    public function pmf(int $k, float $lambda): float
    {
        return exp(-$lambda) * $lambda ** $k / $this->factorial($k);
    }

    private function factorial(int $k): float
    {
        $f = 1.0;
        for ($i = 2; $i <= $k; $i++) {
            $f *= $i;
        }

        return $f;
    }

    /** Dixon-Coles dependency factor for low scorelines. */
    private function tau(int $x, int $y, float $lambda, float $mu, float $rho): float
    {
        return match (true) {
            $x === 0 && $y === 0 => 1 - $lambda * $mu * $rho,
            $x === 0 && $y === 1 => 1 + $lambda * $rho,
            $x === 1 && $y === 0 => 1 + $mu * $rho,
            $x === 1 && $y === 1 => 1 - $rho,
            default => 1.0,
        };
    }

    /**
     * @return array<int,array<int,float>> normalized P[home][away]
     */
    public function scoreMatrix(float $lambdaHome, float $lambdaAway, int $maxGoals, float $rho = 0.0): array
    {
        $homePmf = [];
        $awayPmf = [];
        for ($k = 0; $k <= $maxGoals; $k++) {
            $homePmf[$k] = $this->pmf($k, $lambdaHome);
            $awayPmf[$k] = $this->pmf($k, $lambdaAway);
        }

        $matrix = [];
        $total = 0.0;
        for ($i = 0; $i <= $maxGoals; $i++) {
            for ($j = 0; $j <= $maxGoals; $j++) {
                $p = $homePmf[$i] * $awayPmf[$j] * $this->tau($i, $j, $lambdaHome, $lambdaAway, $rho);
                $p = max($p, 0.0);
                $matrix[$i][$j] = $p;
                $total += $p;
            }
        }

        // Renormalize (truncation + tau correction shift the mass slightly).
        if ($total > 0) {
            for ($i = 0; $i <= $maxGoals; $i++) {
                for ($j = 0; $j <= $maxGoals; $j++) {
                    $matrix[$i][$j] /= $total;
                }
            }
        }

        return $matrix;
    }

    /** @return array{home:int, away:int, prob:float} */
    public function mostLikelyScore(array $matrix): array
    {
        $best = ['home' => 0, 'away' => 0, 'prob' => -1.0];
        foreach ($matrix as $i => $row) {
            foreach ($row as $j => $p) {
                if ($p > $best['prob']) {
                    $best = ['home' => $i, 'away' => $j, 'prob' => $p];
                }
            }
        }

        return $best;
    }

    /** @return list<array{home:int, away:int, prob:float}> */
    public function topScores(array $matrix, int $limit = 5): array
    {
        $flat = [];
        foreach ($matrix as $i => $row) {
            foreach ($row as $j => $p) {
                $flat[] = ['home' => $i, 'away' => $j, 'prob' => $p];
            }
        }
        usort($flat, fn ($a, $b) => $b['prob'] <=> $a['prob']);

        return array_slice($flat, 0, $limit);
    }

    /** @return array{home_win:float, draw:float, away_win:float} */
    public function outcomeProbabilities(array $matrix): array
    {
        $home = $draw = $away = 0.0;
        foreach ($matrix as $i => $row) {
            foreach ($row as $j => $p) {
                if ($i > $j) {
                    $home += $p;
                } elseif ($i === $j) {
                    $draw += $p;
                } else {
                    $away += $p;
                }
            }
        }

        return ['home_win' => $home, 'draw' => $draw, 'away_win' => $away];
    }
}
