<?php

return [
    // Public international results dataset (martj42), refreshed during tournaments.
    'results_url' => env(
        'DATA_RESULTS_URL',
        'https://raw.githubusercontent.com/martj42/international_results/master/results.csv',
    ),
    'shootouts_url' => env(
        'DATA_SHOOTOUTS_URL',
        'https://raw.githubusercontent.com/martj42/international_results/master/shootouts.csv',
    ),

    // Live FIFA/Coca-Cola World Ranking (primary source). If the fetch fails,
    // the previously stored ranking (incl. the seeded snapshot) is kept.
    'fifa_url' => env(
        'DATA_FIFA_URL',
        'https://api.fifa.com/api/v3/fifarankings/rankings/live?gender=1&sportType=0&language=en',
    ),
];
