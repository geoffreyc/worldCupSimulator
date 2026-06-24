<?php

namespace App\Console\Commands;

use App\Models\IngestLog;
use App\Services\TeamResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DataFetch extends Command
{
    protected $signature = 'data:fetch
        {--results= : Override results CSV URL}
        {--shootouts= : Override shootouts CSV URL}';

    protected $description = 'Download the latest international results into the raw MySQL tables';

    public function __construct(private readonly TeamResolver $resolver)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $resultsUrl = $this->option('results') ?: config('data.results_url');
        $shootoutsUrl = $this->option('shootouts') ?: config('data.shootouts_url');

        $this->info('Fetching match results …');
        $matchRows = $this->ingestResults($resultsUrl);
        $this->info("  upserted {$matchRows} matches.");

        if ($shootoutsUrl) {
            $this->info('Fetching shootouts …');
            $shootoutRows = $this->ingestShootouts($shootoutsUrl);
            $this->info("  upserted {$shootoutRows} shootouts.");
        }

        // Best-effort: refresh FIFA rankings from the live API. On any failure
        // the previously stored ranking (incl. the seeded snapshot) is kept.
        $this->ingestFifaRankings(config('data.fifa_url'));

        $this->info('Done.');

        return self::SUCCESS;
    }

    private function ingestFifaRankings(?string $url): void
    {
        if (! $url) {
            return;
        }

        $this->info('Fetching FIFA rankings …');
        try {
            $response = Http::timeout(60)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get($url);

            if (! $response->successful()) {
                throw new \RuntimeException("HTTP {$response->status()}");
            }
            $results = $response->json('Results') ?: [];
            if (empty($results)) {
                throw new \RuntimeException('no Results in response');
            }

            $today = now()->toDateString();
            $now = now();
            $rows = [];
            $confByTeam = []; // team_id => confederation, to backfill teams.confederation
            foreach ($results as $r) {
                $code = $r['IdCountry'] ?? null;
                $name = $r['TeamName'][0]['Description'] ?? null;
                // Match on FIFA code first (covers all WC finalists), then name.
                $team = ($code ? $this->resolver->find($code) : null)
                    ?? ($name ? $this->resolver->find($name) : null);
                if (! $team) {
                    continue; // unknown team — never create from the ranking feed
                }

                $conf = $r['ConfederationName'] ?? null;
                if ($conf) {
                    $confByTeam[$team->id] = $conf;
                }

                $rows[] = [
                    'team_id' => $team->id,
                    'rank' => (int) ($r['Rank'] ?? 0),
                    'total_points' => round((float) ($r['TotalPoints'] ?? 0), 2),
                    'confederation' => $conf,
                    'rank_date' => $today,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('fifa_rankings')->upsert(
                    $chunk,
                    ['team_id', 'rank_date'],
                    ['rank', 'total_points', 'confederation', 'updated_at'],
                );
            }

            // Keep teams.confederation in step with the feed (the confederation
            // model adjustment depends on every team having one).
            $byConf = [];
            foreach ($confByTeam as $id => $conf) {
                $byConf[$conf][] = $id;
            }
            foreach ($byConf as $conf => $ids) {
                DB::table('teams')->whereIn('id', $ids)->update(['confederation' => $conf]);
            }

            $this->info('  upserted '.count($rows).' FIFA rankings.');
            $this->logIngest('fifa:rankings', count($rows));
        } catch (\Throwable $e) {
            $this->warn('  FIFA ranking fetch failed ('.$e->getMessage().') — keeping existing rankings.');
            $this->logIngest('fifa:rankings', 0, 'error', $e->getMessage());
        }
    }

    private function download(string $url): string
    {
        $response = Http::timeout(180)->get($url);
        if (! $response->successful()) {
            throw new \RuntimeException("Failed to download {$url} (HTTP {$response->status()})");
        }

        $path = tempnam(sys_get_temp_dir(), 'wc26_');
        file_put_contents($path, $response->body());

        return $path;
    }

    private function ingestResults(string $url): int
    {
        $path = $this->download($url);
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $idx = array_flip($header);

        $now = now();
        $batch = [];
        $count = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $date = $row[$idx['date']] ?? null;
            $hs = $row[$idx['home_score']] ?? null;
            $as = $row[$idx['away_score']] ?? null;

            if (! $this->validDate($date) || ! is_numeric($hs) || ! is_numeric($as)) {
                continue;
            }

            $home = $this->resolver->resolve($row[$idx['home_team']]);
            $away = $this->resolver->resolve($row[$idx['away_team']]);
            $neutral = strtolower((string) ($row[$idx['neutral']] ?? '')) === 'true';

            $batch[] = [
                'match_date' => $date,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'home_score' => (int) $hs,
                'away_score' => (int) $as,
                'tournament' => $row[$idx['tournament']] ?? 'Friendly',
                'neutral' => $neutral,
                'source' => 'martj42',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= 1000) {
                $count += $this->upsertMatches($batch);
                $batch = [];
            }
        }
        if ($batch) {
            $count += $this->upsertMatches($batch);
        }

        fclose($handle);
        @unlink($path);

        $this->logIngest('martj42:results', $count);

        return $count;
    }

    private function upsertMatches(array $batch): int
    {
        DB::table('matches')->upsert(
            $batch,
            ['match_date', 'home_team_id', 'away_team_id'],
            ['home_score', 'away_score', 'tournament', 'neutral', 'source', 'updated_at'],
        );

        return count($batch);
    }

    private function ingestShootouts(string $url): int
    {
        $path = $this->download($url);
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $idx = array_flip($header);

        $now = now();
        $batch = [];
        $count = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $date = $row[$idx['date']] ?? null;
            if (! $this->validDate($date)) {
                continue;
            }

            $home = $this->resolver->resolve($row[$idx['home_team']]);
            $away = $this->resolver->resolve($row[$idx['away_team']]);
            $winnerName = $row[$idx['winner']] ?? null;
            $winner = $winnerName ? $this->resolver->resolve($winnerName) : null;

            $batch[] = [
                'match_date' => $date,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'winner_team_id' => $winner?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= 1000) {
                $count += $this->upsertShootouts($batch);
                $batch = [];
            }
        }
        if ($batch) {
            $count += $this->upsertShootouts($batch);
        }

        fclose($handle);
        @unlink($path);

        $this->logIngest('martj42:shootouts', $count);

        return $count;
    }

    private function upsertShootouts(array $batch): int
    {
        DB::table('shootouts')->upsert(
            $batch,
            ['match_date', 'home_team_id', 'away_team_id'],
            ['winner_team_id', 'updated_at'],
        );

        return count($batch);
    }

    private function validDate(?string $date): bool
    {
        if (! $date) {
            return false;
        }

        try {
            Carbon::createFromFormat('Y-m-d', $date);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function logIngest(string $source, int $rows, string $status = 'ok', ?string $message = null): void
    {
        IngestLog::create([
            'source' => $source,
            'last_fetched_at' => now(),
            'row_count' => $rows,
            'status' => $status,
            'message' => $message,
        ]);
    }
}
