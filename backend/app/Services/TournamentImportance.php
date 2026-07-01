<?php

namespace App\Services;

/**
 * Classifies a raw tournament name into one of the model's importance tiers.
 * Shared by every engine that weights matches by importance — the Elo K-factor
 * ({@see EloBuilder}), the attack/defense strength weights ({@see RatingBuilder},
 * {@see BacktestEngine}) — so they always agree on what counts as a World Cup,
 * a continental final, a qualifier, etc.
 */
class TournamentImportance
{
    /**
     * Whether a match should feed the model. Always true unless competition-only
     * mode is on, in which case only the configured competition tiers (World Cup
     * + regional/continental tournaments by default) count — see config/model.php.
     */
    public static function counts(string $tournament): bool
    {
        if (! config('model.competition_only')) {
            return true;
        }

        $tiers = config('model.competition_importances') ?? ['world_cup', 'continental'];

        return in_array(self::classify($tournament), $tiers, true);
    }

    public static function classify(string $tournament): string
    {
        $t = strtolower($tournament);

        return match (true) {
            // "FIFA World Cup qualification" contains both tokens — qualifier wins.
            str_contains($t, 'qualifi') => 'qualifier',
            str_contains($t, 'world cup') => 'world_cup',
            str_contains($t, 'friendly') => 'friendly',
            str_contains($t, 'euro') ||
            str_contains($t, 'copa am') ||
            str_contains($t, 'african cup') ||
            str_contains($t, 'africa cup') ||
            str_contains($t, 'asian cup') ||
            str_contains($t, 'gold cup') ||
            str_contains($t, 'nations league') ||
            str_contains($t, 'confederations') => 'continental',
            default => 'minor_tournament',
        };
    }
}
