<?php

/**
 * Tunable parameters for the prediction model. Data-derived statistics
 * (league averages, Elo/FIFA distributions, coverage) live in the model_meta
 * cache table; these are the fixed coefficients the algorithm uses.
 */
return [
    // Recency weighting for attack/defense strengths (exponential half-life, years).
    'half_life_years' => 3.0,

    // Per-importance weight multiplier for attack/defense strengths, applied on
    // top of the time decay — the goal-rate analogue of Elo's `k_base`. A value
    // > 1.0 makes that tier of match count for more toward a team's
    // scoring/conceding strengths (e.g. weighting World Cup form heavily).
    //
    // Held at 1.0 (neutral) on purpose: a WC-focused backtest (`model:tune
    // --wc-only`) showed that boosting these *raises* RPS on 2018/2022 World Cup
    // matches — Elo's k_base already captures tournament importance for outcomes,
    // and over-weighting the small, high-variance WC goal sample only adds noise.
    // Kept as a tunable lever for future experiments; verify against --wc-only
    // before raising any tier above 1.0.
    'strength_weight' => [
        'world_cup' => 1.0,
        'continental' => 1.0,
        'qualifier' => 1.0,
        'minor_tournament' => 1.0,
        'friendly' => 1.0,
    ],

    // Recent matches considered for form / streaks.
    'form_window' => 10,

    // Competition-only mode: when true, the model is built from ONLY competition
    // matches (the tiers in `competition_importances`) — friendlies and, by
    // default, qualifiers are ignored across Elo, attack/defense, form and the
    // backtest. Off by default; flip to compare a "real games only" model.
    'competition_only' => false,
    'competition_importances' => ['world_cup', 'continental'],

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

    // How Elo, FIFA ranking and squad market value are blended into a single
    // "power" (Elo scale). Must sum to 1; `mv` is squad market value from the
    // free Transfermarkt data (team_market_values), a more responsive strength
    // prior than the sticky FIFA rank. Teams with no rank/value degrade
    // gracefully (present signals renormalise). Tuned by `model:tune`.
    'weights' => ['elo' => 0.55, 'fifa' => 0.25, 'mv' => 0.20],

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

    // Fatigue / freshness. The side with more days of rest (capped at
    // `rest_cap_days`, beyond which a team is fully recovered) gets a small
    // power edge worth `rest_coeff` Elo points per day of rest advantage. Only
    // applies where a scheduled match date exists (World Cup fixtures + the
    // backtest); the date-less generic /predict is unaffected.
    //
    // Default 8.0: a backtest sweep (2018→) showed rest weighting lowers RPS
    // both globally and — more so — on World Cup matches, where the congested
    // schedule makes rest gaps largest. `model:tune` refines it from here.
    'rest_coeff' => 8.0,
    'rest_cap_days' => 7.0,

    // Global multiplier on both expected-goal rates. 1.0 = neutral; the calibrator
    // tunes this to correct any systematic over/under-estimation of goals.
    'goal_scale' => 1.0,

    // Poisson score matrix.
    'max_goals' => 10,
    'dixon_coles_rho' => -0.05, // low-score dependency correction

    // Only teams with at least this many matches feed the Elo distribution stats.
    'min_matches_for_stats' => 30,

    // Use expected goals (matches.home_xg/away_xg, from StatsBomb Open Data) in
    // place of actual goals for the attack/defense strengths, where present
    // (~230 tournament matches; falls back to real goals elsewhere). xG is a
    // lower-noise estimate of scoring/conceding quality. Elo and form always use
    // actual results — only the goal-strength signal is affected.
    'use_xg' => true,
];
