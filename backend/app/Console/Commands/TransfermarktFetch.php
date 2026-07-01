<?php

namespace App\Console\Commands;

use App\Models\IngestLog;
use App\Services\TeamResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads the compact national-team squad-value timeline (built by
 * tools/transfermarkt_national_values.py from the free dcaribou Transfermarkt
 * raw data) into the team_market_values table. The heavy pull/compute lives in
 * the Python tool; this just reconciles country names to teams and upserts.
 */
class TransfermarktFetch extends Command
{
    protected $signature = 'data:transfermarkt
        {--file= : Path to the values CSV (default database/data/transfermarkt_national_values.csv)}';

    protected $description = 'Ingest national-team squad market values (Transfermarkt) into team_market_values';

    /** Transfermarkt country names that differ from our canonical team names. */
    private const ALIASES = [
        'Korea, South' => 'South Korea',
        'Korea, North' => 'North Korea',
        'The Gambia' => 'Gambia',
        'Hongkong' => 'Hong Kong',
        'Chinese Taipei' => 'Taiwan',
        'Ireland' => 'Republic of Ireland',
        'Southern Sudan' => 'South Sudan',
    ];

    public function __construct(private readonly TeamResolver $resolver)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/transfermarkt_national_values.csv');
        if (! is_file($path)) {
            $this->error("Values file not found: {$path}");
            $this->line('Run: python3 tools/transfermarkt_national_values.py');

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $idx = array_flip($header);
        $now = now();

        $batch = [];
        $count = 0;
        $unmatched = [];   // country => row count skipped
        $matched = [];     // country => team id

        while (($row = fgetcsv($handle)) !== false) {
            $country = $row[$idx['country']] ?? null;
            if (! $country) {
                continue;
            }

            if (! array_key_exists($country, $matched)) {
                $lookup = self::ALIASES[$country] ?? $country;
                $matched[$country] = $this->resolver->find($lookup)?->id;
            }
            $teamId = $matched[$country];
            if (! $teamId) {
                $unmatched[$country] = ($unmatched[$country] ?? 0) + 1;

                continue;
            }

            $batch[] = [
                'team_id' => $teamId,
                'as_of_date' => $row[$idx['as_of_date']],
                'squad_value_eur' => (int) $row[$idx['squad_value_eur']],
                'players_counted' => (int) ($row[$idx['players_counted']] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= 1000) {
                $count += $this->upsert($batch);
                $batch = [];
            }
        }
        if ($batch) {
            $count += $this->upsert($batch);
        }
        fclose($handle);

        $matchedCountries = count(array_filter($matched));
        $this->info("Upserted {$count} market-value rows for {$matchedCountries} teams.");
        if ($unmatched) {
            arsort($unmatched);
            $names = array_slice(array_keys($unmatched), 0, 15);
            $this->warn(count($unmatched).' Transfermarkt countries did not match a team (skipped): '.implode(', ', $names));
        }

        IngestLog::create([
            'source' => 'transfermarkt:values',
            'last_fetched_at' => $now,
            'row_count' => $count,
            'status' => 'ok',
        ]);

        return self::SUCCESS;
    }

    private function upsert(array $batch): int
    {
        DB::table('team_market_values')->upsert(
            $batch,
            ['team_id', 'as_of_date'],
            ['squad_value_eur', 'players_counted', 'updated_at'],
        );

        return count($batch);
    }
}
