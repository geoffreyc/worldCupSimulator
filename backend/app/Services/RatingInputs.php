<?php

namespace App\Services;

use App\Models\Team;

/**
 * The fully-resolved rating signals the prediction formula needs for one team,
 * decoupled from where they came from. The live path fills these from the
 * precomputed cache tables (current ratings); the point-in-time path fills them
 * from ratings recomputed as of a fixture's date. Either way PredictionService
 * runs the exact same maths over them.
 */
final class RatingInputs
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly ?string $flag,
        public readonly ?string $confederation,
        public readonly float $elo,
        public readonly float $attack,
        public readonly float $defense,
        public readonly float $formScore,
        public readonly ?int $fifaRank,
        public readonly ?float $fifaPoints,
        public readonly ?string $streakType,
        public readonly int $streakLen,
        /** @var list<array{result:string}> */
        public readonly array $lastResults,
        /** Days since this team's previous match (null when no schedule context, e.g. the generic /predict). */
        public readonly ?float $restDays = null,
        /** National-team squad market value in EUR (null when unknown). */
        public readonly ?float $marketValue = null,
    ) {
    }

    /** Build inputs from the live cache tables on a loaded Team model. */
    public static function fromModel(Team $team): self
    {
        return new self(
            code: $team->code,
            name: $team->name,
            flag: $team->flag_emoji,
            confederation: $team->confederation,
            elo: (float) ($team->rating?->elo ?? config('model.elo.start')),
            attack: (float) ($team->rating?->attack_strength ?? 1.0),
            defense: (float) ($team->rating?->defense_strength ?? 1.0),
            formScore: (float) ($team->form?->form_score ?? 0.0),
            fifaRank: $team->latestFifaRanking?->rank,
            fifaPoints: $team->latestFifaRanking?->total_points !== null
                ? (float) $team->latestFifaRanking->total_points
                : null,
            streakType: $team->form?->streak_type,
            streakLen: (int) ($team->form?->streak_len ?? 0),
            lastResults: array_values($team->form?->last_results ?? []),
            marketValue: $team->latestMarketValue?->squad_value_eur !== null
                ? (float) $team->latestMarketValue->squad_value_eur
                : null,
        );
    }
}
