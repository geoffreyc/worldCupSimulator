<?php

namespace App\Services;

use App\Models\ModelMeta;
use App\Models\Team;
use App\Models\Wc2026Group;

/**
 * Builds the full World Cup 2026 knockout bracket as a living projection.
 *
 * Group standings are computed from real results where played and the model's
 * most-likely scores everywhere else. From those standings the group winners,
 * runners-up and the eight best third-placed teams are resolved into the fixed
 * Round-of-32 slots — the third-placed allocation following FIFA's Annex C table.
 * Every knockout match is then predicted point-in-time (knockout rules), and where
 * a tie has actually been played the real result is used and its real winner is
 * propagated forward, so the bracket redraws itself as the tournament unfolds.
 */
class WorldCupBracketService
{
    public function __construct(private readonly WorldCupFixtureService $fixtures)
    {
    }

    public function bracket(): array
    {
        $config = config('wc2026');

        [$teamsById, $groupTeamIds, $meta] = $this->loadGroups();
        $results = $this->fixtures->groupResults();

        // --- Group standings ---
        $standings = [];
        $groupComplete = [];
        foreach ($groupTeamIds as $letter => $teamIds) {
            $groupResults = $results[$letter] ?? [];
            $standings[$letter] = $this->standings($teamIds, $meta, $groupResults);
            $played = 0;
            foreach ($groupResults as $r) {
                $played += $r['played'] ? 1 : 0;
            }
            $groupComplete[$letter] = $played === count($groupResults) && count($groupResults) > 0;
        }
        $allComplete = ! in_array(false, $groupComplete, true) && count($groupComplete) === 12;

        // --- Best eight third-placed teams → Annex C slot allocation ---
        $thirdRace = $this->rankThirds($standings, $meta);
        $qualifiedLetters = collect($thirdRace)->take(8)->pluck('letter')->sort()->values()->all();
        $slotThird = $this->allocateThirds($config, $standings, $qualifiedLetters);
        $qualifiedSet = array_flip($qualifiedLetters);

        // --- Walk the bracket; config lists matches so every dependency precedes it ---
        $resolved = [];   // match no => ['winner_id','loser_id','decided']
        $matchesByStage = [];
        foreach ($config['matches'] as $no => $cfg) {
            $home = $this->resolveSource($cfg['home'], $standings, $groupComplete, $slotThird, $allComplete, $resolved, $config);
            $away = $this->resolveSource($cfg['away'], $standings, $groupComplete, $slotThird, $allComplete, $resolved, $config);

            $homeId = $home['team_id'];
            $awayId = $away['team_id'];
            $homeTeam = $teamsById[$homeId] ?? null;
            $awayTeam = $teamsById[$awayId] ?? null;

            if (! $homeTeam || ! $awayTeam) {
                // Should not happen — standings always fully resolve — but stay defensive.
                $resolved[$no] = ['winner_id' => null, 'loser_id' => null, 'decided' => false];

                continue;
            }

            $pred = $this->fixtures->predictMatch($homeTeam, $awayTeam, $cfg['date'], knockout: true);
            $predWinnerSide = $pred['advance']['home'] >= $pred['advance']['away'] ? 'home' : 'away';
            $predWinnerId = $predWinnerSide === 'home' ? $homeId : $awayId;

            $actual = $this->fixtures->knockoutActual($homeId, $awayId);
            $teamsDecided = $home['decided'] && $away['decided'];
            $hasRealWinner = $actual !== null && $actual['winner_id'] !== null;

            $effectiveWinnerId = $hasRealWinner ? $actual['winner_id'] : $predWinnerId;
            $effectiveLoserId = $effectiveWinnerId === $homeId ? $awayId : $homeId;
            $winnerSide = $effectiveWinnerId === $homeId ? 'home' : 'away';

            $resolved[$no] = [
                'winner_id' => $effectiveWinnerId,
                'loser_id' => $effectiveLoserId,
                'decided' => $hasRealWinner && $teamsDecided,
            ];

            $actualOut = ['played' => false];
            if ($actual !== null) {
                $actualWinnerSide = $actual['winner_id'] === null
                    ? null
                    : ($actual['winner_id'] === $homeId ? 'home' : 'away');
                $actualOut = [
                    'played' => true,
                    'home' => $actual['home'],
                    'away' => $actual['away'],
                    'winner' => $actualWinnerSide,
                    'date' => $actual['date'],
                ];
            }

            $matchesByStage[$cfg['stage']][] = [
                'match' => $no,
                'stage' => $cfg['stage'],
                'date' => $cfg['date'],
                'home' => $this->slotBrief($homeTeam, $home),
                'away' => $this->slotBrief($awayTeam, $away),
                'predicted' => [
                    'most_likely_score' => $pred['most_likely_score'],
                    'advance' => $pred['advance'],
                    'knockout_path' => $pred['knockout_path'],
                    'outcome' => $pred['outcome'],
                    'expected_goals' => $pred['expected_goals'],
                    'top_scores' => $pred['top_scores'],
                    'head_to_head' => $pred['head_to_head'],
                    'power' => $pred['power'],
                    'rest' => $pred['rest'],
                    'market_value' => $pred['market_value'],
                    'winner' => $predWinnerSide,
                ],
                'actual' => $actualOut,
                'winner' => $winnerSide,
                'teams_decided' => $teamsDecided,
                'result_decided' => $hasRealWinner && $teamsDecided,
            ];
        }

        $rounds = [];
        foreach ($config['rounds'] as $key => $name) {
            $rounds[] = [
                'key' => $key,
                'name' => $name,
                'matches' => $matchesByStage[$key] ?? [],
            ];
        }

        $championId = $resolved[104]['winner_id'] ?? null;

        return [
            'tournament' => '2026 FIFA World Cup',
            'as_of' => now()->toDateString(),
            'all_groups_complete' => $allComplete,
            'calibration' => ModelMeta::get('tuning_report'),
            'champion' => $championId && isset($teamsById[$championId])
                ? $this->teamBrief($teamsById[$championId]) + ['decided' => $resolved[104]['decided'] ?? false]
                : null,
            'groups' => $this->groupsPayload($standings, $groupComplete, $qualifiedSet),
            'third_place_race' => $this->thirdRacePayload($thirdRace, $qualifiedSet),
            'rounds' => $rounds,
        ];
    }

    /**
     * @return array{0:array<int,Team>,1:array<string,list<int>>,2:array<int,array{code:string,name:string,flag:string,fifa_rank:?int}>}
     */
    private function loadGroups(): array
    {
        $rows = Wc2026Group::with(['team.latestFifaRanking'])
            ->orderBy('group_letter')
            ->orderBy('seed_position')
            ->get();

        $teamsById = [];
        $groupTeamIds = [];
        $meta = [];
        foreach ($rows as $row) {
            $team = $row->team;
            if (! $team) {
                continue;
            }
            $teamsById[$team->id] = $team;
            $groupTeamIds[$row->group_letter][] = $team->id;
            $meta[$team->id] = [
                'code' => $team->code,
                'name' => $team->name,
                'flag' => $team->flag_emoji,
                'fifa_rank' => $team->latestFifaRanking?->rank,
            ];
        }

        return [$teamsById, $groupTeamIds, $meta];
    }

    /**
     * Order one group: points → goal difference → goals for, then a head-to-head
     * mini-table among teams still level, then FIFA ranking as the final tiebreak.
     *
     * @param  list<int>  $teamIds
     * @param  array<int,array>  $meta
     * @param  list<array>  $results
     * @return list<array>
     */
    private function standings(array $teamIds, array $meta, array $results): array
    {
        $stats = [];
        foreach ($teamIds as $id) {
            $stats[$id] = ['team_id' => $id, 'pts' => 0, 'gf' => 0, 'ga' => 0, 'gd' => 0, 'played' => 0, 'real_played' => 0];
        }

        foreach ($results as $r) {
            $h = $r['home_id'];
            $a = $r['away_id'];
            if (! isset($stats[$h], $stats[$a])) {
                continue;
            }
            $stats[$h]['gf'] += $r['home'];
            $stats[$h]['ga'] += $r['away'];
            $stats[$a]['gf'] += $r['away'];
            $stats[$a]['ga'] += $r['home'];
            $stats[$h]['played']++;
            $stats[$a]['played']++;
            if ($r['played']) {
                $stats[$h]['real_played']++;
                $stats[$a]['real_played']++;
            }
            if ($r['home'] > $r['away']) {
                $stats[$h]['pts'] += 3;
            } elseif ($r['home'] < $r['away']) {
                $stats[$a]['pts'] += 3;
            } else {
                $stats[$h]['pts']++;
                $stats[$a]['pts']++;
            }
        }
        foreach ($stats as &$s) {
            $s['gd'] = $s['gf'] - $s['ga'];
        }
        unset($s);

        $ids = array_keys($stats);
        usort($ids, fn ($x, $y) => $this->byOverall($stats[$x], $stats[$y]));

        // Re-order each cluster still tied on points/GD/GF via head-to-head.
        $ordered = [];
        $i = 0;
        $n = count($ids);
        while ($i < $n) {
            $j = $i + 1;
            while ($j < $n && $this->byOverall($stats[$ids[$i]], $stats[$ids[$j]]) === 0) {
                $j++;
            }
            $cluster = array_slice($ids, $i, $j - $i);
            if (count($cluster) > 1) {
                $h2h = $this->miniTable($cluster, $results);
                usort($cluster, function ($x, $y) use ($h2h, $meta) {
                    $c = ($h2h[$y]['pts'] <=> $h2h[$x]['pts'])
                        ?: ($h2h[$y]['gd'] <=> $h2h[$x]['gd'])
                        ?: ($h2h[$y]['gf'] <=> $h2h[$x]['gf']);

                    return $c !== 0 ? $c : $this->byFifa($meta, $x, $y);
                });
            }
            foreach ($cluster as $id) {
                $ordered[] = $id;
            }
            $i = $j;
        }

        $out = [];
        $rank = 1;
        foreach ($ordered as $id) {
            $out[] = $stats[$id] + [
                'rank' => $rank++,
                'code' => $meta[$id]['code'],
                'name' => $meta[$id]['name'],
                'flag' => $meta[$id]['flag'],
                'fifa_rank' => $meta[$id]['fifa_rank'],
            ];
        }

        return $out;
    }

    private function byOverall(array $a, array $b): int
    {
        return ($b['pts'] <=> $a['pts']) ?: ($b['gd'] <=> $a['gd']) ?: ($b['gf'] <=> $a['gf']);
    }

    private function byFifa(array $meta, int $x, int $y): int
    {
        $rx = $meta[$x]['fifa_rank'] ?? 999;
        $ry = $meta[$y]['fifa_rank'] ?? 999;

        return ($rx <=> $ry) ?: strcmp($meta[$x]['code'], $meta[$y]['code']);
    }

    /**
     * Points/GD/GF in matches played strictly among the given cluster of teams.
     *
     * @param  list<int>  $cluster
     * @param  list<array>  $results
     * @return array<int,array{pts:int,gd:int,gf:int}>
     */
    private function miniTable(array $cluster, array $results): array
    {
        $set = array_flip($cluster);
        $t = [];
        foreach ($cluster as $id) {
            $t[$id] = ['pts' => 0, 'gd' => 0, 'gf' => 0];
        }
        foreach ($results as $r) {
            if (! isset($set[$r['home_id']], $set[$r['away_id']])) {
                continue;
            }
            $h = $r['home_id'];
            $a = $r['away_id'];
            $t[$h]['gf'] += $r['home'];
            $t[$h]['gd'] += $r['home'] - $r['away'];
            $t[$a]['gf'] += $r['away'];
            $t[$a]['gd'] += $r['away'] - $r['home'];
            if ($r['home'] > $r['away']) {
                $t[$h]['pts'] += 3;
            } elseif ($r['home'] < $r['away']) {
                $t[$a]['pts'] += 3;
            } else {
                $t[$h]['pts']++;
                $t[$a]['pts']++;
            }
        }

        return $t;
    }

    /**
     * Rank the twelve third-placed teams (points → GD → GF → FIFA rank). The first
     * eight qualify for the Round of 32.
     *
     * @param  array<string,list<array>>  $standings
     * @return list<array{letter:string,team_id:int,code:string,flag:string,pts:int,gd:int,gf:int,fifa_rank:?int}>
     */
    private function rankThirds(array $standings, array $meta): array
    {
        $thirds = [];
        foreach ($standings as $letter => $rows) {
            $third = $rows[2] ?? null;
            if (! $third) {
                continue;
            }
            $thirds[] = [
                'letter' => $letter,
                'team_id' => $third['team_id'],
                'code' => $third['code'],
                'name' => $third['name'],
                'flag' => $third['flag'],
                'pts' => $third['pts'],
                'gd' => $third['gd'],
                'gf' => $third['gf'],
                'fifa_rank' => $third['fifa_rank'],
            ];
        }

        usort($thirds, function ($x, $y) {
            $c = ($y['pts'] <=> $x['pts']) ?: ($y['gd'] <=> $x['gd']) ?: ($y['gf'] <=> $x['gf']);
            if ($c !== 0) {
                return $c;
            }
            $rx = $x['fifa_rank'] ?? 999;
            $ry = $y['fifa_rank'] ?? 999;

            return ($rx <=> $ry) ?: strcmp($x['code'], $y['code']);
        });

        return $thirds;
    }

    /**
     * Map each third-place host match (74, 77, …) to the team_id that fills it,
     * per FIFA's Annex C allocation for the qualifying group combination.
     *
     * @param  array<string,list<array>>  $standings
     * @param  list<string>  $qualifiedLetters
     * @return array<int,int>
     */
    private function allocateThirds(array $config, array $standings, array $qualifiedLetters): array
    {
        if (count($qualifiedLetters) !== 8) {
            return [];
        }

        $key = implode('', $qualifiedLetters);
        $assignment = $config['third_place']['assignments'][$key] ?? null;
        if ($assignment === null) {
            return [];
        }

        $order = $config['third_place']['match_order'];
        $slotThird = [];
        foreach ($order as $i => $matchNo) {
            $letter = $assignment[$i];
            $thirdTeamId = $standings[$letter][2]['team_id'] ?? null;
            if ($thirdTeamId !== null) {
                $slotThird[$matchNo] = $thirdTeamId;
            }
        }

        return $slotThird;
    }

    /**
     * Resolve one match side to a concrete team, plus whether its identity is yet
     * settled by real results and a human-readable placeholder.
     *
     * @return array{team_id:?int,decided:bool,placeholder:string}
     */
    private function resolveSource(array $src, array $standings, array $groupComplete, array $slotThird, bool $allComplete, array $resolved, array $config): array
    {
        $type = $src[0];

        if ($type === 'group') {
            [, $letter, $pos] = $src;
            $idx = $pos === 'W' ? 0 : 1;

            return [
                'team_id' => $standings[$letter][$idx]['team_id'] ?? null,
                'decided' => $groupComplete[$letter] ?? false,
                'placeholder' => ($pos === 'W' ? 'Winner Group ' : 'Runner-up Group ').$letter,
            ];
        }

        if ($type === 'third') {
            $slot = $src[1];
            $pool = $config['third_place']['pools'][$slot] ?? '';

            return [
                'team_id' => $slotThird[$slot] ?? null,
                'decided' => $allComplete,
                'placeholder' => '3rd '.implode('/', str_split($pool)),
            ];
        }

        // winner / loser of a prior match
        $ref = $src[1];
        $key = $type === 'winner' ? 'winner_id' : 'loser_id';

        return [
            'team_id' => $resolved[$ref][$key] ?? null,
            'decided' => $resolved[$ref]['decided'] ?? false,
            'placeholder' => ($type === 'winner' ? 'Winner Match ' : 'Loser Match ').$ref,
        ];
    }

    private function slotBrief(Team $team, array $slot): array
    {
        return $this->teamBrief($team) + [
            'decided' => $slot['decided'],
            'placeholder' => $slot['placeholder'],
        ];
    }

    private function teamBrief(Team $team): array
    {
        return [
            'team_id' => $team->id,
            'code' => $team->code,
            'name' => $team->name,
            'flag' => $team->flag_emoji,
        ];
    }

    /**
     * @param  array<string,list<array>>  $standings
     * @param  array<string,bool>  $groupComplete
     * @param  array<string,int>  $qualifiedSet
     */
    private function groupsPayload(array $standings, array $groupComplete, array $qualifiedSet): array
    {
        $out = [];
        foreach ($standings as $letter => $rows) {
            $table = [];
            foreach ($rows as $row) {
                $status = match ($row['rank']) {
                    1 => 'W',
                    2 => 'RU',
                    3 => isset($qualifiedSet[$letter]) ? '3Q' : '3',
                    default => 'out',
                };
                $table[] = [
                    'rank' => $row['rank'],
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'flag' => $row['flag'],
                    'played' => $row['played'],
                    'real_played' => $row['real_played'],
                    'pts' => $row['pts'],
                    'gf' => $row['gf'],
                    'ga' => $row['ga'],
                    'gd' => $row['gd'],
                    'status' => $status,
                ];
            }
            $out[] = [
                'letter' => $letter,
                'complete' => $groupComplete[$letter] ?? false,
                'standings' => $table,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array>  $thirdRace
     * @param  array<string,int>  $qualifiedSet
     */
    private function thirdRacePayload(array $thirdRace, array $qualifiedSet): array
    {
        $out = [];
        foreach ($thirdRace as $i => $third) {
            $out[] = [
                'rank' => $i + 1,
                'letter' => $third['letter'],
                'code' => $third['code'],
                'name' => $third['name'],
                'flag' => $third['flag'],
                'pts' => $third['pts'],
                'gd' => $third['gd'],
                'gf' => $third['gf'],
                'qualified' => isset($qualifiedSet[$third['letter']]),
            ];
        }

        return $out;
    }
}
