<?php

/**
 * Tunable parameters for the prediction model. Data-derived statistics
 * (league averages, Elo/FIFA distributions, coverage) live in the model_meta
 * cache table; these are the fixed coefficients the algorithm uses.
 */
return [
    // Recency weighting for attack/defense strengths (exponential half-life, years).
    'half_life_years' => 3.0,

    // Recent matches considered for form / streaks.
    'form_window' => 10,

    // Elo engine.
    'elo' => [
        'start' => 1500.0,
        'home_advantage' => 100.0, // Elo points added to the home side on non-neutral grounds
        'k_base' => [               // weight index by tournament importance
            'world_cup' => 60.0,
            'continental' => 50.0,
            'qualifier' => 40.0,
            'minor_tournament' => 30.0,
            'friendly' => 20.0,
        ],
    ],

    // How Elo and FIFA ranking are blended into a single "power" (Elo scale).
    'weights' => ['elo' => 0.65, 'fifa' => 0.35],

    // Per-confederation strength correction (Elo points) added to a team's power.
    // Captures the systematic over/under-rating of confederations in inter-
    // confederation matches (notably at World Cups). Empty = no adjustment;
    // values are learned by `model:tune` relative to a reference confederation.
    'confederation_adj' => [],

    // Expected-goals adjustment from the power difference (applied as exp(coeff * Δpower)).
    // Gentle on purpose: attack/defense strengths carry most of the signal.
    'strength_coeff' => 0.0009,

    // Form influence on expected goals (applied as exp(beta * form_score), form_score ∈ [-1,1]).
    'form_beta' => 0.15,

    // Global multiplier on both expected-goal rates. 1.0 = neutral; the calibrator
    // tunes this to correct any systematic over/under-estimation of goals.
    'goal_scale' => 1.0,

    // Poisson score matrix.
    'max_goals' => 10,
    'dixon_coles_rho' => -0.05, // low-score dependency correction

    // Only teams with at least this many matches feed the Elo distribution stats.
    'min_matches_for_stats' => 30,
];
