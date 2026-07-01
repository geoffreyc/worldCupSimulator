<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Computes recent form and streaks for every team from its most recent matches:
 * a normalized form score in [-1, 1] (recent games weighted more) plus the
 * current unbeaten/winless-style streak.
 */
class FormBuilder
{
    /**
     * @return array<int,array{last_results: array, streak_type: ?string, streak_len: int, form_score: float}>
     */
    public function build(): array
    {
        $window = (int) config('model.form_window');
        $competitionOnly = (bool) config('model.competition_only');
        $teams = Team::select('id', 'code', 'name', 'flag_emoji')->get()->keyBy('id');

        $out = [];
        foreach ($teams as $id => $team) {
            $query = DB::table('matches')
                ->where(fn ($q) => $q->where('home_team_id', $id)->orWhere('away_team_id', $id))
                ->orderByDesc('match_date')
                ->orderByDesc('id');

            // Competition-only: pull a wider slice and keep the last $window that count.
            $rows = $competitionOnly
                ? $query->get(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'match_date', 'tournament'])
                    ->filter(fn ($r) => TournamentImportance::counts($r->tournament))
                    ->take($window)
                    ->values()
                : $query->limit($window)
                    ->get(['home_team_id', 'away_team_id', 'home_score', 'away_score', 'match_date']);

            if ($rows->isEmpty()) {
                continue;
            }

            $results = [];
            foreach ($rows as $r) {
                $isHome = $r->home_team_id === $id;
                $gf = $isHome ? $r->home_score : $r->away_score;
                $ga = $isHome ? $r->away_score : $r->home_score;
                $oppId = $isHome ? $r->away_team_id : $r->home_team_id;
                $opp = $teams->get($oppId);

                $results[] = [
                    'date' => $r->match_date,
                    'opp' => $opp?->name,
                    'opp_code' => $opp?->code,
                    'opp_flag' => $opp?->flag_emoji,
                    'gf' => $gf,
                    'ga' => $ga,
                    'result' => $gf > $ga ? 'W' : ($gf === $ga ? 'D' : 'L'),
                ];
            }

            $out[$id] = [
                'last_results' => $results,
                'streak_type' => $this->streakType($results),
                'streak_len' => $this->streakLen($results),
                'form_score' => $this->formScore($results),
            ];
        }

        return $out;
    }

    private function streakType(array $results): ?string
    {
        return $results[0]['result'] ?? null;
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
}
