<?php

/**
 * FIFA World Cup 2026 knockout bracket — the fixed structure the final-bracket
 * tab resolves against. The group winners/runners-up slotting is fixed; the
 * eight third-placed teams are slotted via Annex C (see third_place below).
 *
 * Each knockout match declares its two sides as "sources". A source is a tuple:
 *   ['group', 'A', 'W']  winner of group A
 *   ['group', 'A', 'R']  runner-up of group A
 *   ['third', 79]        the third-placed team allocated to match 79's slot
 *   ['winner', 74]       winner of match 74
 *   ['loser', 101]       loser of match 101 (third-place playoff)
 *
 * Matches are listed per round in bracket (top-to-bottom) order so the frontend
 * can render columns that line up. Kickoff dates follow the official schedule
 * (28 Jun – 19 Jul 2026) and only ever serve as the point-in-time cutoff — every
 * knockout cutoff is after the group stage, so each forecast sees all group results.
 */

return [
    'rounds' => [
        'R32' => 'Round of 32',
        'R16' => 'Round of 16',
        'QF' => 'Quarter-finals',
        'SF' => 'Semi-finals',
        'final' => 'Final',
        'third' => 'Third place',
    ],

    // Bracket-visual order within each round (so columns align with their feeders).
    'matches' => [
        // ---- Round of 32 ----
        74 => ['stage' => 'R32', 'date' => '2026-06-28', 'home' => ['group', 'E', 'W'], 'away' => ['third', 74]],
        77 => ['stage' => 'R32', 'date' => '2026-06-29', 'home' => ['group', 'I', 'W'], 'away' => ['third', 77]],
        73 => ['stage' => 'R32', 'date' => '2026-06-28', 'home' => ['group', 'A', 'R'], 'away' => ['group', 'B', 'R']],
        75 => ['stage' => 'R32', 'date' => '2026-06-29', 'home' => ['group', 'F', 'W'], 'away' => ['group', 'C', 'R']],

        83 => ['stage' => 'R32', 'date' => '2026-07-02', 'home' => ['group', 'K', 'R'], 'away' => ['group', 'L', 'R']],
        84 => ['stage' => 'R32', 'date' => '2026-07-02', 'home' => ['group', 'H', 'W'], 'away' => ['group', 'J', 'R']],
        81 => ['stage' => 'R32', 'date' => '2026-07-01', 'home' => ['group', 'D', 'W'], 'away' => ['third', 81]],
        82 => ['stage' => 'R32', 'date' => '2026-07-01', 'home' => ['group', 'G', 'W'], 'away' => ['third', 82]],

        76 => ['stage' => 'R32', 'date' => '2026-06-29', 'home' => ['group', 'C', 'W'], 'away' => ['group', 'F', 'R']],
        78 => ['stage' => 'R32', 'date' => '2026-06-30', 'home' => ['group', 'E', 'R'], 'away' => ['group', 'I', 'R']],
        79 => ['stage' => 'R32', 'date' => '2026-06-30', 'home' => ['group', 'A', 'W'], 'away' => ['third', 79]],
        80 => ['stage' => 'R32', 'date' => '2026-06-30', 'home' => ['group', 'L', 'W'], 'away' => ['third', 80]],

        86 => ['stage' => 'R32', 'date' => '2026-07-03', 'home' => ['group', 'J', 'W'], 'away' => ['group', 'H', 'R']],
        88 => ['stage' => 'R32', 'date' => '2026-07-03', 'home' => ['group', 'D', 'R'], 'away' => ['group', 'G', 'R']],
        85 => ['stage' => 'R32', 'date' => '2026-07-02', 'home' => ['group', 'B', 'W'], 'away' => ['third', 85]],
        87 => ['stage' => 'R32', 'date' => '2026-07-03', 'home' => ['group', 'K', 'W'], 'away' => ['third', 87]],

        // ---- Round of 16 ----
        89 => ['stage' => 'R16', 'date' => '2026-07-04', 'home' => ['winner', 74], 'away' => ['winner', 77]],
        90 => ['stage' => 'R16', 'date' => '2026-07-04', 'home' => ['winner', 73], 'away' => ['winner', 75]],
        93 => ['stage' => 'R16', 'date' => '2026-07-06', 'home' => ['winner', 83], 'away' => ['winner', 84]],
        94 => ['stage' => 'R16', 'date' => '2026-07-06', 'home' => ['winner', 81], 'away' => ['winner', 82]],
        91 => ['stage' => 'R16', 'date' => '2026-07-05', 'home' => ['winner', 76], 'away' => ['winner', 78]],
        92 => ['stage' => 'R16', 'date' => '2026-07-05', 'home' => ['winner', 79], 'away' => ['winner', 80]],
        95 => ['stage' => 'R16', 'date' => '2026-07-07', 'home' => ['winner', 86], 'away' => ['winner', 88]],
        96 => ['stage' => 'R16', 'date' => '2026-07-07', 'home' => ['winner', 85], 'away' => ['winner', 87]],

        // ---- Quarter-finals ----
        97 => ['stage' => 'QF', 'date' => '2026-07-09', 'home' => ['winner', 89], 'away' => ['winner', 90]],
        98 => ['stage' => 'QF', 'date' => '2026-07-10', 'home' => ['winner', 93], 'away' => ['winner', 94]],
        99 => ['stage' => 'QF', 'date' => '2026-07-10', 'home' => ['winner', 91], 'away' => ['winner', 92]],
        100 => ['stage' => 'QF', 'date' => '2026-07-11', 'home' => ['winner', 95], 'away' => ['winner', 96]],

        // ---- Semi-finals ----
        101 => ['stage' => 'SF', 'date' => '2026-07-14', 'home' => ['winner', 97], 'away' => ['winner', 98]],
        102 => ['stage' => 'SF', 'date' => '2026-07-15', 'home' => ['winner', 99], 'away' => ['winner', 100]],

        // ---- Final ----
        104 => ['stage' => 'final', 'date' => '2026-07-19', 'home' => ['winner', 101], 'away' => ['winner', 102]],

        // ---- Third-place playoff ----
        103 => ['stage' => 'third', 'date' => '2026-07-18', 'home' => ['loser', 101], 'away' => ['loser', 102]],
    ],

    'third_place' => [
        // The eight R32 matches that host a third-placed team, in the column order
        // used by Annex C value strings.
        'match_order' => [74, 77, 79, 80, 81, 82, 85, 87],

        // The groups each host match may draw its third-placed team from.
        'pools' => [
            74 => 'ABCDF',
            77 => 'CDFGH',
            79 => 'CEFHI',
            80 => 'EHIJK',
            81 => 'BEFIJ',
            82 => 'AEHIJ',
            85 => 'EFGIJ',
            87 => 'DEIJL',
        ],

        // 495-row Annex C lookup: sorted qualifying-group combination => assignment.
        'assignments' => require __DIR__.'/wc2026_third_place.php',
    ],
];
