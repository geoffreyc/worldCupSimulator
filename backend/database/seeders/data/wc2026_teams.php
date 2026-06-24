<?php

/**
 * The 48 finalists of the 2026 FIFA World Cup (drawn 2025-12-05).
 *
 * Each entry carries:
 *   code   - FIFA 3-letter code (canonical key used across seeders/resolver)
 *   name   - canonical display name (kept close to martj42 dataset naming)
 *   flag   - emoji flag (regional-indicator pair, or subdivision tag flag)
 *   conf   - confederation
 *   rank   - approximate FIFA world ranking as of the June 2026 update
 *            (Argentina #1 … used as the "current ranking" factor; the precise
 *            point totals are interpolated in FifaRankingSeeder)
 *   aliases - alternate spellings seen in source datasets, for TeamResolver
 *
 * 'groups' maps each group letter to its four teams (by code), in draw order.
 */

return [
    'teams' => [
        ['code' => 'ARG', 'name' => 'Argentina',           'flag' => '🇦🇷', 'conf' => 'CONMEBOL', 'rank' => 1,  'aliases' => []],
        ['code' => 'ESP', 'name' => 'Spain',               'flag' => '🇪🇸', 'conf' => 'UEFA',     'rank' => 2,  'aliases' => []],
        ['code' => 'FRA', 'name' => 'France',              'flag' => '🇫🇷', 'conf' => 'UEFA',     'rank' => 3,  'aliases' => []],
        ['code' => 'ENG', 'name' => 'England',             'flag' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿', 'conf' => 'UEFA', 'rank' => 4,  'aliases' => []],
        ['code' => 'POR', 'name' => 'Portugal',            'flag' => '🇵🇹', 'conf' => 'UEFA',     'rank' => 5,  'aliases' => []],
        ['code' => 'BRA', 'name' => 'Brazil',              'flag' => '🇧🇷', 'conf' => 'CONMEBOL', 'rank' => 6,  'aliases' => []],
        ['code' => 'NED', 'name' => 'Netherlands',         'flag' => '🇳🇱', 'conf' => 'UEFA',     'rank' => 7,  'aliases' => ['Holland']],
        ['code' => 'BEL', 'name' => 'Belgium',             'flag' => '🇧🇪', 'conf' => 'UEFA',     'rank' => 8,  'aliases' => []],
        ['code' => 'GER', 'name' => 'Germany',             'flag' => '🇩🇪', 'conf' => 'UEFA',     'rank' => 9,  'aliases' => ['West Germany']],
        ['code' => 'CRO', 'name' => 'Croatia',             'flag' => '🇭🇷', 'conf' => 'UEFA',     'rank' => 10, 'aliases' => []],
        ['code' => 'MAR', 'name' => 'Morocco',             'flag' => '🇲🇦', 'conf' => 'CAF',      'rank' => 11, 'aliases' => []],
        ['code' => 'COL', 'name' => 'Colombia',            'flag' => '🇨🇴', 'conf' => 'CONMEBOL', 'rank' => 12, 'aliases' => []],
        ['code' => 'URU', 'name' => 'Uruguay',             'flag' => '🇺🇾', 'conf' => 'CONMEBOL', 'rank' => 13, 'aliases' => []],
        ['code' => 'SUI', 'name' => 'Switzerland',         'flag' => '🇨🇭', 'conf' => 'UEFA',     'rank' => 14, 'aliases' => []],
        ['code' => 'JPN', 'name' => 'Japan',               'flag' => '🇯🇵', 'conf' => 'AFC',      'rank' => 15, 'aliases' => []],
        ['code' => 'USA', 'name' => 'United States',       'flag' => '🇺🇸', 'conf' => 'CONCACAF', 'rank' => 16, 'aliases' => ['USA', 'United States of America']],
        ['code' => 'MEX', 'name' => 'Mexico',              'flag' => '🇲🇽', 'conf' => 'CONCACAF', 'rank' => 17, 'aliases' => []],
        ['code' => 'SEN', 'name' => 'Senegal',             'flag' => '🇸🇳', 'conf' => 'CAF',      'rank' => 18, 'aliases' => []],
        ['code' => 'IRN', 'name' => 'Iran',                'flag' => '🇮🇷', 'conf' => 'AFC',      'rank' => 19, 'aliases' => ['IR Iran']],
        ['code' => 'AUS', 'name' => 'Australia',           'flag' => '🇦🇺', 'conf' => 'AFC',      'rank' => 20, 'aliases' => []],
        ['code' => 'ECU', 'name' => 'Ecuador',             'flag' => '🇪🇨', 'conf' => 'CONMEBOL', 'rank' => 21, 'aliases' => []],
        ['code' => 'AUT', 'name' => 'Austria',             'flag' => '🇦🇹', 'conf' => 'UEFA',     'rank' => 22, 'aliases' => []],
        ['code' => 'SWE', 'name' => 'Sweden',              'flag' => '🇸🇪', 'conf' => 'UEFA',     'rank' => 23, 'aliases' => []],
        ['code' => 'CAN', 'name' => 'Canada',              'flag' => '🇨🇦', 'conf' => 'CONCACAF', 'rank' => 24, 'aliases' => []],
        ['code' => 'TUR', 'name' => 'Türkiye',             'flag' => '🇹🇷', 'conf' => 'UEFA',     'rank' => 25, 'aliases' => ['Turkey']],
        ['code' => 'EGY', 'name' => 'Egypt',               'flag' => '🇪🇬', 'conf' => 'CAF',      'rank' => 26, 'aliases' => []],
        ['code' => 'NOR', 'name' => 'Norway',              'flag' => '🇳🇴', 'conf' => 'UEFA',     'rank' => 27, 'aliases' => []],
        ['code' => 'PAN', 'name' => 'Panama',              'flag' => '🇵🇦', 'conf' => 'CONCACAF', 'rank' => 28, 'aliases' => []],
        ['code' => 'KOR', 'name' => 'South Korea',         'flag' => '🇰🇷', 'conf' => 'AFC',      'rank' => 29, 'aliases' => ['Korea Republic', 'Korea']],
        ['code' => 'CIV', 'name' => 'Ivory Coast',         'flag' => '🇨🇮', 'conf' => 'CAF',      'rank' => 30, 'aliases' => ["Côte d'Ivoire", "Cote d'Ivoire"]],
        ['code' => 'PAR', 'name' => 'Paraguay',            'flag' => '🇵🇾', 'conf' => 'CONMEBOL', 'rank' => 31, 'aliases' => []],
        ['code' => 'TUN', 'name' => 'Tunisia',             'flag' => '🇹🇳', 'conf' => 'CAF',      'rank' => 32, 'aliases' => []],
        ['code' => 'ALG', 'name' => 'Algeria',             'flag' => '🇩🇿', 'conf' => 'CAF',      'rank' => 33, 'aliases' => []],
        ['code' => 'CZE', 'name' => 'Czechia',             'flag' => '🇨🇿', 'conf' => 'UEFA',     'rank' => 34, 'aliases' => ['Czech Republic']],
        ['code' => 'SCO', 'name' => 'Scotland',            'flag' => '🏴󠁧󠁢󠁳󠁣󠁴󠁿', 'conf' => 'UEFA', 'rank' => 35, 'aliases' => []],
        ['code' => 'KSA', 'name' => 'Saudi Arabia',        'flag' => '🇸🇦', 'conf' => 'AFC',      'rank' => 36, 'aliases' => []],
        ['code' => 'QAT', 'name' => 'Qatar',               'flag' => '🇶🇦', 'conf' => 'AFC',      'rank' => 37, 'aliases' => []],
        ['code' => 'IRQ', 'name' => 'Iraq',                'flag' => '🇮🇶', 'conf' => 'AFC',      'rank' => 38, 'aliases' => []],
        ['code' => 'UZB', 'name' => 'Uzbekistan',          'flag' => '🇺🇿', 'conf' => 'AFC',      'rank' => 39, 'aliases' => []],
        ['code' => 'RSA', 'name' => 'South Africa',        'flag' => '🇿🇦', 'conf' => 'CAF',      'rank' => 40, 'aliases' => []],
        ['code' => 'COD', 'name' => 'DR Congo',            'flag' => '🇨🇩', 'conf' => 'CAF',      'rank' => 41, 'aliases' => ['Congo DR', 'Democratic Republic of the Congo', 'Zaire']],
        ['code' => 'CPV', 'name' => 'Cape Verde',          'flag' => '🇨🇻', 'conf' => 'CAF',      'rank' => 42, 'aliases' => ['Cabo Verde']],
        ['code' => 'JOR', 'name' => 'Jordan',              'flag' => '🇯🇴', 'conf' => 'AFC',      'rank' => 43, 'aliases' => []],
        ['code' => 'GHA', 'name' => 'Ghana',               'flag' => '🇬🇭', 'conf' => 'CAF',      'rank' => 44, 'aliases' => []],
        ['code' => 'BIH', 'name' => 'Bosnia-Herzegovina',  'flag' => '🇧🇦', 'conf' => 'UEFA',     'rank' => 45, 'aliases' => ['Bosnia and Herzegovina']],
        ['code' => 'NZL', 'name' => 'New Zealand',         'flag' => '🇳🇿', 'conf' => 'OFC',      'rank' => 46, 'aliases' => []],
        ['code' => 'CUW', 'name' => 'Curaçao',             'flag' => '🇨🇼', 'conf' => 'CONCACAF', 'rank' => 47, 'aliases' => ['Curacao']],
        ['code' => 'HAI', 'name' => 'Haiti',               'flag' => '🇭🇹', 'conf' => 'CONCACAF', 'rank' => 48, 'aliases' => []],
    ],

    'groups' => [
        'A' => ['MEX', 'KOR', 'RSA', 'CZE'],
        'B' => ['CAN', 'SUI', 'QAT', 'BIH'],
        'C' => ['BRA', 'MAR', 'HAI', 'SCO'],
        'D' => ['USA', 'PAR', 'TUR', 'AUS'],
        'E' => ['GER', 'CIV', 'ECU', 'CUW'],
        'F' => ['NED', 'SWE', 'TUN', 'JPN'],
        'G' => ['BEL', 'IRN', 'NZL', 'EGY'],
        'H' => ['ESP', 'KSA', 'URU', 'CPV'],
        'I' => ['FRA', 'SEN', 'IRQ', 'NOR'],
        'J' => ['ARG', 'ALG', 'AUT', 'JOR'],
        'K' => ['POR', 'COD', 'UZB', 'COL'],
        'L' => ['ENG', 'CRO', 'GHA', 'PAN'],
    ],

    /**
     * The 72 group-stage fixtures of the 2026 FIFA World Cup, in official
     * pairing/date order (source: FIFA / ESPN match schedule). Each row is
     * [group, kickoff date (Y-m-d), home code, away code]. Scores are NOT stored
     * here — actual results flow into the `matches` table from the live dataset
     * and are matched back at request time.
     */
    'fixtures' => [
        // Group A
        ['A', '2026-06-11', 'MEX', 'RSA'],
        ['A', '2026-06-11', 'KOR', 'CZE'],
        ['A', '2026-06-18', 'CZE', 'RSA'],
        ['A', '2026-06-18', 'MEX', 'KOR'],
        ['A', '2026-06-24', 'CZE', 'MEX'],
        ['A', '2026-06-24', 'RSA', 'KOR'],
        // Group B
        ['B', '2026-06-12', 'CAN', 'BIH'],
        ['B', '2026-06-13', 'QAT', 'SUI'],
        ['B', '2026-06-18', 'SUI', 'BIH'],
        ['B', '2026-06-18', 'CAN', 'QAT'],
        ['B', '2026-06-24', 'SUI', 'CAN'],
        ['B', '2026-06-24', 'BIH', 'QAT'],
        // Group C
        ['C', '2026-06-13', 'BRA', 'MAR'],
        ['C', '2026-06-13', 'HAI', 'SCO'],
        ['C', '2026-06-19', 'SCO', 'MAR'],
        ['C', '2026-06-19', 'BRA', 'HAI'],
        ['C', '2026-06-24', 'SCO', 'BRA'],
        ['C', '2026-06-24', 'MAR', 'HAI'],
        // Group D
        ['D', '2026-06-12', 'USA', 'PAR'],
        ['D', '2026-06-13', 'AUS', 'TUR'],
        ['D', '2026-06-19', 'USA', 'AUS'],
        ['D', '2026-06-19', 'TUR', 'PAR'],
        ['D', '2026-06-25', 'TUR', 'USA'],
        ['D', '2026-06-25', 'PAR', 'AUS'],
        // Group E
        ['E', '2026-06-14', 'GER', 'CUW'],
        ['E', '2026-06-14', 'CIV', 'ECU'],
        ['E', '2026-06-20', 'GER', 'CIV'],
        ['E', '2026-06-20', 'ECU', 'CUW'],
        ['E', '2026-06-25', 'ECU', 'GER'],
        ['E', '2026-06-25', 'CUW', 'CIV'],
        // Group F
        ['F', '2026-06-14', 'NED', 'JPN'],
        ['F', '2026-06-14', 'SWE', 'TUN'],
        ['F', '2026-06-20', 'NED', 'SWE'],
        ['F', '2026-06-20', 'TUN', 'JPN'],
        ['F', '2026-06-25', 'JPN', 'SWE'],
        ['F', '2026-06-25', 'TUN', 'NED'],
        // Group G
        ['G', '2026-06-15', 'BEL', 'EGY'],
        ['G', '2026-06-15', 'IRN', 'NZL'],
        ['G', '2026-06-21', 'BEL', 'IRN'],
        ['G', '2026-06-21', 'NZL', 'EGY'],
        ['G', '2026-06-26', 'EGY', 'IRN'],
        ['G', '2026-06-26', 'NZL', 'BEL'],
        // Group H
        ['H', '2026-06-15', 'ESP', 'CPV'],
        ['H', '2026-06-15', 'KSA', 'URU'],
        ['H', '2026-06-21', 'ESP', 'KSA'],
        ['H', '2026-06-21', 'URU', 'CPV'],
        ['H', '2026-06-26', 'CPV', 'KSA'],
        ['H', '2026-06-26', 'URU', 'ESP'],
        // Group I
        ['I', '2026-06-16', 'FRA', 'SEN'],
        ['I', '2026-06-16', 'IRQ', 'NOR'],
        ['I', '2026-06-22', 'FRA', 'IRQ'],
        ['I', '2026-06-22', 'NOR', 'SEN'],
        ['I', '2026-06-26', 'NOR', 'FRA'],
        ['I', '2026-06-26', 'SEN', 'IRQ'],
        // Group J
        ['J', '2026-06-16', 'ARG', 'ALG'],
        ['J', '2026-06-16', 'AUT', 'JOR'],
        ['J', '2026-06-22', 'ARG', 'AUT'],
        ['J', '2026-06-22', 'JOR', 'ALG'],
        ['J', '2026-06-27', 'ALG', 'AUT'],
        ['J', '2026-06-27', 'JOR', 'ARG'],
        // Group K
        ['K', '2026-06-17', 'POR', 'COD'],
        ['K', '2026-06-17', 'UZB', 'COL'],
        ['K', '2026-06-23', 'POR', 'UZB'],
        ['K', '2026-06-23', 'COL', 'COD'],
        ['K', '2026-06-27', 'COL', 'POR'],
        ['K', '2026-06-27', 'COD', 'UZB'],
        // Group L
        ['L', '2026-06-17', 'ENG', 'CRO'],
        ['L', '2026-06-17', 'GHA', 'PAN'],
        ['L', '2026-06-23', 'ENG', 'GHA'],
        ['L', '2026-06-23', 'PAN', 'CRO'],
        ['L', '2026-06-27', 'PAN', 'ENG'],
        ['L', '2026-06-27', 'CRO', 'GHA'],
    ],
];
