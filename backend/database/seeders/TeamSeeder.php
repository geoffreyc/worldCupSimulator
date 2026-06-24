<?php

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    public function run(): void
    {
        $data = require __DIR__.'/data/wc2026_teams.php';

        foreach ($data['teams'] as $t) {
            Team::updateOrCreate(
                ['code' => $t['code']],
                [
                    'name' => $t['name'],
                    'aliases' => $t['aliases'],
                    'confederation' => $t['conf'],
                    'flag_emoji' => $t['flag'],
                ],
            );
        }
    }
}
