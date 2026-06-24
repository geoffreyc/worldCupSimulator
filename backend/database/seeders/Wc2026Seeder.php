<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\Wc2026Fixture;
use App\Models\Wc2026Group;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Wc2026Seeder extends Seeder
{
    public function run(): void
    {
        $data = require __DIR__.'/data/wc2026_teams.php';
        $teams = Team::whereIn('code', collect($data['teams'])->pluck('code'))
            ->get()->keyBy('code');

        // Reset tournament tables so re-seeding stays idempotent.
        DB::table('wc2026_fixtures')->delete();
        DB::table('wc2026_groups')->delete();

        // Group standings rows.
        foreach ($data['groups'] as $letter => $codes) {
            foreach ($codes as $pos => $code) {
                $team = $teams->get($code);
                if (! $team) {
                    continue;
                }
                Wc2026Group::create([
                    'group_letter' => $letter,
                    'team_id' => $team->id,
                    'seed_position' => $pos + 1,
                ]);
            }
        }

        // Real group fixtures with official kickoff dates (Jun 11–27, 2026).
        // Sorted by date so the round-robin reads chronologically.
        foreach ($data['fixtures'] as [$letter, $date, $homeCode, $awayCode]) {
            $home = $teams->get($homeCode);
            $away = $teams->get($awayCode);
            if (! $home || ! $away) {
                continue;
            }
            Wc2026Fixture::create([
                'stage' => 'group',
                'group_letter' => $letter,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff' => $date.' 18:00:00',
            ]);
        }
    }
}
