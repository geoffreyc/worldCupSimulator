<?php

namespace App\Console\Commands;

use App\Models\IngestLog;
use App\Services\TeamResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loads match-level expected goals (built by tools/statsbomb_xg.py from the free
 * StatsBomb Open Data) into matches.home_xg / away_xg. Matches on date (±1 day)
 * and the unordered team pair, orienting xG to our stored home/away — StatsBomb's
 * home/away is arbitrary at neutral tournament venues.
 */
class XgFetch extends Command
{
    protected $signature = 'data:xg {--file= : xG CSV (default database/data/statsbomb_xg.csv)}';

    protected $description = 'Ingest StatsBomb match xG into matches.home_xg / away_xg';

    public function __construct(private readonly TeamResolver $resolver)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/statsbomb_xg.csv');
        if (! is_file($path)) {
            $this->error("xG file not found: {$path} — run: python3 tools/statsbomb_xg.py");

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        $idx = array_flip(fgetcsv($handle));
        $updated = 0;
        $unmatched = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $home = $this->resolver->find($row[$idx['home_team']]);
            $away = $this->resolver->find($row[$idx['away_team']]);
            if (! $home || ! $away) {
                $unmatched++;

                continue;
            }
            $date = $row[$idx['date']];
            $hxg = (float) $row[$idx['home_xg']];
            $axg = (float) $row[$idx['away_xg']];

            // Same team pair (either orientation), within a day of the stored date.
            $match = DB::table('matches')
                ->whereBetween('match_date', [
                    Carbon::parse($date)->subDay()->toDateString(),
                    Carbon::parse($date)->addDay()->toDateString(),
                ])
                ->where(function ($q) use ($home, $away) {
                    $q->where(fn ($w) => $w->where('home_team_id', $home->id)->where('away_team_id', $away->id))
                        ->orWhere(fn ($w) => $w->where('home_team_id', $away->id)->where('away_team_id', $home->id));
                })
                ->first(['id', 'home_team_id']);

            if (! $match) {
                $unmatched++;

                continue;
            }

            // Orient xG to the stored home/away.
            $aligned = $match->home_team_id === $home->id;
            DB::table('matches')->where('id', $match->id)->update([
                'home_xg' => $aligned ? $hxg : $axg,
                'away_xg' => $aligned ? $axg : $hxg,
            ]);
            $updated++;
        }
        fclose($handle);

        $this->info("Matched xG for {$updated} matches ({$unmatched} unmatched).");
        IngestLog::create([
            'source' => 'statsbomb:xg',
            'last_fetched_at' => now(),
            'row_count' => $updated,
            'status' => 'ok',
        ]);

        return self::SUCCESS;
    }
}
