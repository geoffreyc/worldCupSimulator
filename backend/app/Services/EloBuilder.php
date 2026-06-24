<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Computes a World-Football-Elo rating for every team via a single
 * chronological pass over the full match history. Because Elo updates
 * sequentially, recent results dominate a team's current rating — giving the
 * built-in recency weighting the brief calls for.
 */
class EloBuilder
{
    /**
     * @return array{elo: array<int,float>, matches: array<int,int>}
     */
    public function build(): array
    {
        $start = (float) config('model.elo.start');
        $homeAdv = (float) config('model.elo.home_advantage');
        $kBase = config('model.elo.k_base');

        $elo = [];
        $matches = [];

        DB::table('matches')
            ->select(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'tournament', 'neutral'])
            ->orderBy('match_date')
            ->orderBy('id')
            ->cursor()
            ->each(function ($m) use (&$elo, &$matches, $start, $homeAdv, $kBase) {
                $h = $m->home_team_id;
                $a = $m->away_team_id;
                $eh = $elo[$h] ??= $start;
                $ea = $elo[$a] ??= $start;

                $adv = $m->neutral ? 0.0 : $homeAdv;
                $expHome = 1.0 / (1.0 + 10 ** (-(($eh + $adv) - $ea) / 400.0));

                $resultHome = $m->home_score > $m->away_score ? 1.0
                    : ($m->home_score === $m->away_score ? 0.5 : 0.0);

                $gd = abs($m->home_score - $m->away_score);
                $g = $gd <= 1 ? 1.0 : ($gd === 2 ? 1.5 : (11 + $gd) / 8.0);
                $k = $kBase[$this->importance($m->tournament)];

                $delta = $k * $g * ($resultHome - $expHome);
                $elo[$h] = $eh + $delta;
                $elo[$a] = $ea - $delta;

                $matches[$h] = ($matches[$h] ?? 0) + 1;
                $matches[$a] = ($matches[$a] ?? 0) + 1;
            });

        return ['elo' => $elo, 'matches' => $matches];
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
