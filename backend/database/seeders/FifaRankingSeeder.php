<?php

namespace Database\Seeders;

use App\Models\FifaRanking;
use App\Models\Team;
use Illuminate\Database\Seeder;

class FifaRankingSeeder extends Seeder
{
    // Snapshot date of the June 2026 FIFA/Coca-Cola World Ranking update.
    private const RANK_DATE = '2026-06-11';

    public function run(): void
    {
        $data = require __DIR__.'/data/wc2026_teams.php';
        $codes = collect($data['teams'])->pluck('code');
        $teams = Team::whereIn('code', $codes)->get()->keyBy('code');

        foreach ($data['teams'] as $t) {
            $team = $teams->get($t['code']);
            if (! $team) {
                continue;
            }

            // Interpolate plausible point totals from the ranking position:
            // #1 ≈ 1880 down to #48 ≈ 1269 (≈13 pts per place).
            $points = round(1880 - ($t['rank'] - 1) * 13, 2);

            FifaRanking::updateOrCreate(
                ['team_id' => $team->id, 'rank_date' => self::RANK_DATE],
                [
                    'rank' => $t['rank'],
                    'total_points' => $points,
                    'confederation' => $t['conf'],
                ],
            );
        }
    }
}
