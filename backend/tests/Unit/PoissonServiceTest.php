<?php

namespace Tests\Unit;

use App\Services\PoissonService;
use PHPUnit\Framework\TestCase;

class PoissonServiceTest extends TestCase
{
    private PoissonService $poisson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->poisson = new PoissonService();
    }

    public function test_pmf_sums_to_one_over_support(): void
    {
        $sum = 0.0;
        for ($k = 0; $k <= 30; $k++) {
            $sum += $this->poisson->pmf($k, 1.6);
        }
        $this->assertEqualsWithDelta(1.0, $sum, 1e-6);
    }

    public function test_score_matrix_normalizes_to_one(): void
    {
        $matrix = $this->poisson->scoreMatrix(1.8, 1.1, 10, -0.05);
        $total = 0.0;
        foreach ($matrix as $row) {
            foreach ($row as $p) {
                $this->assertGreaterThanOrEqual(0.0, $p);
                $total += $p;
            }
        }
        $this->assertEqualsWithDelta(1.0, $total, 1e-9);
    }

    public function test_outcome_probabilities_sum_to_one(): void
    {
        $matrix = $this->poisson->scoreMatrix(1.5, 1.5, 10, -0.05);
        $o = $this->poisson->outcomeProbabilities($matrix);
        $this->assertEqualsWithDelta(1.0, $o['home_win'] + $o['draw'] + $o['away_win'], 1e-9);
        // Symmetric rates ⇒ symmetric win probabilities.
        $this->assertEqualsWithDelta($o['home_win'], $o['away_win'], 1e-9);
    }

    public function test_most_likely_score_is_the_matrix_maximum(): void
    {
        $matrix = $this->poisson->scoreMatrix(1.7, 0.9, 10, -0.05);
        $best = $this->poisson->mostLikelyScore($matrix);

        $max = 0.0;
        foreach ($matrix as $row) {
            $max = max($max, max($row));
        }
        $this->assertEqualsWithDelta($max, $best['prob'], 1e-12);
        $this->assertEqualsWithDelta($matrix[$best['home']][$best['away']], $best['prob'], 1e-12);
    }

    public function test_top_scores_are_sorted_descending(): void
    {
        $matrix = $this->poisson->scoreMatrix(2.0, 1.0, 10, -0.05);
        $top = $this->poisson->topScores($matrix, 5);

        $this->assertCount(5, $top);
        for ($i = 1; $i < count($top); $i++) {
            $this->assertGreaterThanOrEqual($top[$i]['prob'], $top[$i - 1]['prob']);
        }
    }

    public function test_dixon_coles_shifts_draw_mass(): void
    {
        $independent = $this->poisson->outcomeProbabilities(
            $this->poisson->scoreMatrix(1.3, 1.3, 10, 0.0)
        );
        $corrected = $this->poisson->outcomeProbabilities(
            $this->poisson->scoreMatrix(1.3, 1.3, 10, -0.05)
        );
        // Negative rho lifts low-scoring draws, so total draw probability moves.
        $this->assertNotEqualsWithDelta($independent['draw'], $corrected['draw'], 1e-6);
    }
}
