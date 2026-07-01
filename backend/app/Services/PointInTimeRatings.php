<?php

namespace App\Services;

use App\Models\Team;

/**
 * Immutable snapshot of every rating signal computed as of a single cutoff date
 * (using only matches dated strictly before it). Keyed by team id. Feeds
 * {@see PredictionService::compose()} via {@see inputsFor()}.
 */
final class PointInTimeRatings
{
    public function __construct(
        /** @var array<int,float> */
        public readonly array $elo,
        /** @var array<int,float> */
        public readonly array $attack,
        /** @var array<int,float> */
        public readonly array $defense,
        /** @var array<int,array{form_score:float,streak_type:?string,streak_len:int,last_results:array}> */
        public readonly array $form,
        /** @var array<int,array{rank:?int,total_points:?float}> */
        public readonly array $fifa,
        /** @var array<int,float> team id => squad market value (EUR) as of the cutoff */
        public readonly array $marketValue,
        /** @var array<int,int> */
        public readonly array $matchesUsed,
        /** @var array<string,float> */
        public readonly array $params,
        public readonly string $cutoff,
    ) {
    }

    /**
     * Flatten to a plain array for caching. We deliberately avoid caching the
     * object itself: under php-fpm a freshly-added class can fail to autoload
     * during cache unserialization (yielding __PHP_Incomplete_Class), whereas a
     * plain nested array always round-trips.
     */
    public function toArray(): array
    {
        return [
            'elo' => $this->elo,
            'attack' => $this->attack,
            'defense' => $this->defense,
            'form' => $this->form,
            'fifa' => $this->fifa,
            'marketValue' => $this->marketValue,
            'matchesUsed' => $this->matchesUsed,
            'params' => $this->params,
            'cutoff' => $this->cutoff,
        ];
    }

    public static function fromArray(array $a): self
    {
        return new self(
            elo: $a['elo'],
            attack: $a['attack'],
            defense: $a['defense'],
            form: $a['form'],
            fifa: $a['fifa'],
            marketValue: $a['marketValue'] ?? [],
            matchesUsed: $a['matchesUsed'],
            params: $a['params'],
            cutoff: $a['cutoff'],
        );
    }

    /** Resolve the prediction inputs for one team, filling display fields from the model. */
    public function inputsFor(Team $team): RatingInputs
    {
        $id = $team->id;
        $form = $this->form[$id] ?? null;
        $fifa = $this->fifa[$id] ?? null;

        // Rest since the team's most recent match before the cutoff (last_results
        // are most-recent-first and carry the match date).
        $lastDate = $form['last_results'][0]['date'] ?? null;
        $restDays = $lastDate !== null
            ? max(0.0, (strtotime($this->cutoff) - strtotime($lastDate)) / 86400)
            : null;

        return new RatingInputs(
            code: $team->code,
            name: $team->name,
            flag: $team->flag_emoji,
            confederation: $team->confederation,
            elo: (float) ($this->elo[$id] ?? config('model.elo.start')),
            attack: (float) ($this->attack[$id] ?? 1.0),
            defense: (float) ($this->defense[$id] ?? 1.0),
            formScore: (float) ($form['form_score'] ?? 0.0),
            fifaRank: $fifa['rank'] ?? null,
            fifaPoints: isset($fifa['total_points']) ? (float) $fifa['total_points'] : null,
            streakType: $form['streak_type'] ?? null,
            streakLen: (int) ($form['streak_len'] ?? 0),
            lastResults: $form['last_results'] ?? [],
            restDays: $restDays,
            marketValue: $this->marketValue[$id] ?? null,
        );
    }
}
