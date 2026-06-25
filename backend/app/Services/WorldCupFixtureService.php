<?php

namespace App\Services;

use App\Models\ModelMeta;
use App\Models\Team;
use App\Models\Wc2026Fixture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Assembles every World Cup 2026 group fixture, grouped and sorted by date, with
 * a point-in-time prediction (using only data dated before the fixture) and, for
 * matches already played, the actual scoreline pulled from the live `matches`
 * dataset.
 */
class WorldCupFixtureService
{
    /** How long a point-in-time build stays cached (it's keyed on the data freshness too). */
    private const CACHE_TTL = 86400;

    /** Re-orient / dedupe tolerance between a fixture's scheduled date and the played date. */
    private const ACTUAL_DATE_WINDOW_DAYS = 2;

    /** Earliest possible knockout-stage kickoff — separates knockout results from the group rematch a final could replay. */
    private const KNOCKOUT_START = '2026-06-28';

    /** @var array<string,PointInTimeRatings> in-process memo, one build per cutoff date */
    private array $ratingsMemo = [];

    private bool $maxLoaded = false;

    private ?string $maxMatchDateMemo = null;

    public function __construct(
        private readonly PointInTimeRatingBuilder $ratingBuilder,
        private readonly PredictionService $predictions,
    ) {
    }

    public function fixturesByDate(): array
    {
        $fixtures = Wc2026Fixture::with(['homeTeam', 'awayTeam'])
            ->where('stage', 'group')
            ->orderByRaw('kickoff is null') // scheduled first, unscheduled last
            ->orderBy('kickoff')
            ->orderBy('id')
            ->get();

        $actuals = $this->loadActualResults($fixtures);

        $buckets = [];
        foreach ($fixtures as $fixture) {
            if (! $fixture->homeTeam || ! $fixture->awayTeam) {
                continue;
            }

            $cutoff = $fixture->kickoff?->toDateString();
            $dateKey = $cutoff ?? 'unscheduled';

            $buckets[$dateKey] ??= [
                'date' => $cutoff,
                'matchday' => $cutoff ? $this->matchday($cutoff) : null,
                'fixtures' => [],
            ];

            $buckets[$dateKey]['fixtures'][] = [
                'id' => $fixture->id,
                'group' => $fixture->group_letter,
                'kickoff' => $fixture->kickoff?->toIso8601String(),
                'home' => $this->teamBrief($fixture->homeTeam),
                'away' => $this->teamBrief($fixture->awayTeam),
                'predicted' => $cutoff
                    ? $this->predictMatch($fixture->homeTeam, $fixture->awayTeam, $cutoff)
                    : null,
                'actual' => $this->actualFor($fixture, $actuals),
            ];
        }

        return [
            'tournament' => '2026 FIFA World Cup',
            'as_of' => now()->toDateString(),
            'calibration' => ModelMeta::get('tuning_report'),
            'fixtures_by_date' => array_values($buckets),
        ];
    }

    /**
     * Predict any pairing as of $cutoff, reusing one rating build per date. When
     * $knockout is set, the payload also carries the advance probabilities and the
     * regulation/extra-time/penalties breakdown. Shared by the group-fixtures tab
     * and the final-bracket builder.
     */
    public function predictMatch(Team $home, Team $away, string $cutoff, bool $knockout = false): array
    {
        $ratings = $this->ratingsFor($cutoff);

        $result = $this->predictions->compose(
            $ratings->inputsFor($home),
            $ratings->inputsFor($away),
            $this->withWorldCupGoalEnv($ratings->params),
            neutral: true,
            knockout: $knockout,
        );

        $payload = [
            'expected_goals' => $result['expected_goals'],
            'most_likely_score' => $result['most_likely_score'],
            'top_scores' => $result['top_scores'],
            'outcome' => $result['outcome'],
            'power' => [
                'home' => $result['home']['power'],
                'away' => $result['away']['power'],
            ],
            'head_to_head' => $this->headToHead($home->id, $away->id, $cutoff),
            'cutoff' => $cutoff,
        ];

        if ($knockout) {
            $payload['advance'] = $result['advance'];
            $payload['knockout_path'] = $result['knockout_path'];
        }

        return $payload;
    }

    /**
     * Re-centre the per-team goal baseline on the (recency-weighted) World-Cup
     * scoring environment for World Cup predictions. The global goal_scale is tuned
     * to minimise RPS over all of history and suppresses goal totals; that bias is
     * worst at a high-scoring tournament. Since the predicted baseline rate is
     * league_avg_goals * goal_scale, we target league_avg = wc_avg_goals / goal_scale
     * so the baseline tracks the WC goal rate, then shrink toward the global mean by
     * a pseudo-count so it's stable early and self-corrects as the tournament plays
     * out. With no World Cup history it's a no-op.
     */
    private function withWorldCupGoalEnv(array $params): array
    {
        $league = (float) ($params['league_avg_goals'] ?? 1.4);
        $wcAvg = (float) ($params['wc_avg_goals'] ?? $league);
        $wcWeight = (float) ($params['wc_weight'] ?? 0.0);
        $scale = (float) config('model.goal_scale', 1.0);

        if ($wcWeight > 0.0 && $scale > 0.0) {
            $prior = (float) config('model.wc_goal_env_prior', 30.0);
            $trust = $wcWeight / ($wcWeight + $prior);
            $leagueTarget = $wcAvg / $scale;
            $params['league_avg_goals'] = round($league + ($leagueTarget - $league) * $trust, 4);
        }

        return $params;
    }

    /**
     * Resolve every group fixture to a single scoreline — the real result where
     * played, otherwise the model's most-likely score — so standings can be
     * computed. Keyed by group letter.
     *
     * @return array<string,list<array{home_id:int,away_id:int,home:int,away:int,played:bool}>>
     */
    public function groupResults(): array
    {
        $fixtures = Wc2026Fixture::with(['homeTeam', 'awayTeam'])
            ->where('stage', 'group')
            ->orderBy('kickoff')
            ->orderBy('id')
            ->get();

        $actuals = $this->loadActualResults($fixtures);

        $byGroup = [];
        foreach ($fixtures as $fixture) {
            if (! $fixture->homeTeam || ! $fixture->awayTeam) {
                continue;
            }

            $cutoff = $fixture->kickoff?->toDateString();
            $actual = $this->actualFor($fixture, $actuals);
            $played = (bool) ($actual['played'] ?? false);

            if ($played) {
                $home = (int) $actual['home'];
                $away = (int) $actual['away'];
            } elseif ($cutoff) {
                $score = $this->predictMatch($fixture->homeTeam, $fixture->awayTeam, $cutoff)['most_likely_score'];
                $home = (int) $score['home'];
                $away = (int) $score['away'];
            } else {
                continue; // unscheduled and unplayed — can't place it
            }

            $byGroup[$fixture->group_letter][] = [
                'home_id' => (int) $fixture->home_team_id,
                'away_id' => (int) $fixture->away_team_id,
                'home' => $home,
                'away' => $away,
                'played' => $played,
            ];
        }

        return $byGroup;
    }

    /**
     * The real result of a knockout pairing, if it's been played — oriented to the
     * given home/away and resolving a level game via the shootout winner. Limited to
     * matches from the knockout window so a group-stage meeting isn't mistaken for it.
     *
     * @return array{played:bool,home:int,away:int,winner_id:?int,date:string}|null
     */
    public function knockoutActual(int $homeId, int $awayId): ?array
    {
        $row = DB::table('matches')
            ->where('match_date', '>=', self::KNOCKOUT_START)
            ->where(function ($q) use ($homeId, $awayId) {
                $q->where(fn ($w) => $w->where('home_team_id', $homeId)->where('away_team_id', $awayId))
                    ->orWhere(fn ($w) => $w->where('home_team_id', $awayId)->where('away_team_id', $homeId));
            })
            ->orderBy('match_date')
            ->first(['match_date', 'home_team_id', 'away_team_id', 'home_score', 'away_score']);

        if (! $row) {
            return null;
        }

        $sameOrientation = (int) $row->home_team_id === $homeId;
        $home = (int) ($sameOrientation ? $row->home_score : $row->away_score);
        $away = (int) ($sameOrientation ? $row->away_score : $row->home_score);

        $winnerId = match ($home <=> $away) {
            1 => $homeId,
            -1 => $awayId,
            default => $this->shootoutWinner($row->match_date, $homeId, $awayId),
        };

        return [
            'played' => true,
            'home' => $home,
            'away' => $away,
            'winner_id' => $winnerId,
            'date' => Carbon::parse($row->match_date)->toDateString(),
        ];
    }

    /** The penalty-shootout winner for a level knockout tie, if recorded. */
    private function shootoutWinner(string $matchDate, int $homeId, int $awayId): ?int
    {
        $row = DB::table('shootouts')
            ->where('match_date', $matchDate)
            ->where(function ($q) use ($homeId, $awayId) {
                $q->where(fn ($w) => $w->where('home_team_id', $homeId)->where('away_team_id', $awayId))
                    ->orWhere(fn ($w) => $w->where('home_team_id', $awayId)->where('away_team_id', $homeId));
            })
            ->first(['winner_team_id']);

        return $row?->winner_team_id ? (int) $row->winner_team_id : null;
    }

    /** All-time head-to-head as of the cutoff (matches strictly before kickoff). */
    private function headToHead(int $homeId, int $awayId, string $cutoff): array
    {
        $rows = DB::table('matches')
            ->where('match_date', '<', $cutoff)
            ->where(function ($q) use ($homeId, $awayId) {
                $q->where(fn ($w) => $w->where('home_team_id', $homeId)->where('away_team_id', $awayId))
                    ->orWhere(fn ($w) => $w->where('home_team_id', $awayId)->where('away_team_id', $homeId));
            })
            ->get(['home_team_id', 'home_score', 'away_score']);

        $homeWins = $draws = $awayWins = 0;
        foreach ($rows as $r) {
            $perspective = (int) $r->home_team_id === $homeId
                ? $r->home_score <=> $r->away_score
                : $r->away_score <=> $r->home_score;
            match ($perspective) {
                1 => $homeWins++,
                0 => $draws++,
                -1 => $awayWins++,
            };
        }

        return [
            'played' => $rows->count(),
            'home_wins' => $homeWins,
            'draws' => $draws,
            'away_wins' => $awayWins,
        ];
    }

    /** One point-in-time build per cutoff date, memoized in-process and in the cache store. */
    private function ratingsFor(string $cutoff): PointInTimeRatings
    {
        $maxMatchDate = $this->maxMatchDate();

        return $this->ratingsMemo[$cutoff] ??= PointInTimeRatings::fromArray(Cache::remember(
            "pit_ratings:{$cutoff}:".($maxMatchDate ?? 'none'),
            self::CACHE_TTL,
            fn () => $this->ratingBuilder->build($cutoff)->toArray(),
        ));
    }

    /** Latest ingested match date — part of the rating cache key, memoized per request. */
    private function maxMatchDate(): ?string
    {
        if (! $this->maxLoaded) {
            $this->maxMatchDateMemo = DB::table('matches')->max('match_date');
            $this->maxLoaded = true;
        }

        return $this->maxMatchDateMemo;
    }

    /**
     * Pre-fetch every 2026 World Cup result among the finalists in one query,
     * keyed by an unordered team-pair so each fixture can find its real score.
     *
     * @return array<string,list<object>>
     */
    private function loadActualResults($fixtures): array
    {
        $teamIds = $fixtures
            ->flatMap(fn ($f) => [$f->home_team_id, $f->away_team_id])
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($teamIds)) {
            return [];
        }

        $rows = DB::table('matches')
            ->where('tournament', 'like', '%World Cup%')
            ->where('match_date', '>=', '2026-01-01') // this edition only, not past World Cups
            ->whereIn('home_team_id', $teamIds)
            ->whereIn('away_team_id', $teamIds)
            ->get(['match_date', 'home_team_id', 'away_team_id', 'home_score', 'away_score']);

        $byPair = [];
        foreach ($rows as $row) {
            $byPair[$this->pairKey($row->home_team_id, $row->away_team_id)][] = $row;
        }

        return $byPair;
    }

    /** @param array<string,list<object>> $actuals */
    private function actualFor(Wc2026Fixture $fixture, array $actuals): array
    {
        $candidates = $actuals[$this->pairKey($fixture->home_team_id, $fixture->away_team_id)] ?? [];
        if (empty($candidates)) {
            return ['played' => false];
        }

        $kickoff = $fixture->kickoff ? Carbon::parse($fixture->kickoff) : null;
        $match = null;
        $bestDelta = null;
        foreach ($candidates as $row) {
            $delta = $kickoff ? abs(Carbon::parse($row->match_date)->diffInDays($kickoff)) : 0;
            if ($kickoff && $delta > self::ACTUAL_DATE_WINDOW_DAYS) {
                continue;
            }
            if ($bestDelta === null || $delta < $bestDelta) {
                $bestDelta = $delta;
                $match = $row;
            }
        }

        if (! $match) {
            return ['played' => false];
        }

        // Re-orient the stored score to the fixture's home/away.
        $sameOrientation = (int) $match->home_team_id === (int) $fixture->home_team_id;

        return [
            'played' => true,
            'home' => (int) ($sameOrientation ? $match->home_score : $match->away_score),
            'away' => (int) ($sameOrientation ? $match->away_score : $match->home_score),
            'date' => Carbon::parse($match->match_date)->toDateString(),
        ];
    }

    private function pairKey(int|string $a, int|string $b): string
    {
        $a = (int) $a;
        $b = (int) $b;

        return $a < $b ? "{$a}-{$b}" : "{$b}-{$a}";
    }

    /** Matchdays don't overlap on the calendar: MD1 ≤ Jun 17, MD2 ≤ Jun 23, MD3 after. */
    private function matchday(string $date): int
    {
        return match (true) {
            $date <= '2026-06-17' => 1,
            $date <= '2026-06-23' => 2,
            default => 3,
        };
    }

    private function teamBrief(Team $team): array
    {
        return [
            'code' => $team->code,
            'name' => $team->name,
            'flag' => $team->flag_emoji,
        ];
    }
}
