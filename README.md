# World Cup 2026 — Match Prediction Engine ⚽

A gamified web app, built around the **2026 World Cup**, that simulates
international football matches and predicts the most likely scoreline. Three tabs:

- **Simulator** — pick two nations, hit **Simulate**, and a stadium split-flap
  board flips to the predicted score, alongside win/draw/win probabilities, the
  five most likely scorelines, expected goals and the all-time head-to-head.
  Fixtures can be auto-selected from the live World Cup 2026 draw.
- **Group Fixtures** — every WC2026 group match, each predicted point-in-time
  (using only data dated before kickoff) and scored against the actual result.
- **Final Bracket** — the full knockout tree projected from the group standings,
  redrawing itself as real results come in.

All modelling runs **server-side**. The raw match history lives in MySQL; a nightly
scheduler recomputes the cache tables the algorithm reads from; the React frontend
only fetches and renders.

## Architecture

```
frontend/  React + Vite SPA  ─fetch /api/*─►  nginx ─► php-fpm (Laravel) ─► MySQL
                                                              ▲
                                              scheduler ──────┘  (data:fetch + cache:rebuild)
```

- **Backend** — Laravel 13 (PHP 8.3). Raw tables (`matches`, `shootouts`,
  `fifa_rankings`, …) hold ingested data; **cache tables** (`team_ratings`,
  `team_form`, `model_meta`) hold the precomputed aggregates the prediction
  algorithm reads.
- **Algorithm** — `cache:rebuild` computes a World-Football-Elo rating
  (chronological, so recent games weigh most), time-decay-weighted attack/defense
  strengths, and recent form. `PredictionService` blends Elo + FIFA ranking +
  form into Poisson goal rates, builds a Dixon-Coles-corrected score matrix, and
  derives the outputs — all per request, reading only the cache tables.
- **Knockout bracket** — `WorldCupBracketService` builds group standings from real
  results where played and most-likely scores elsewhere, ranks and slots the eight
  best third-placed teams via FIFA's **Annex C** combination table, then predicts
  every tie point-in-time (knockout rules); played ties use the real result and
  carry the real winner forward. The fixed tree + Annex C data live in
  `backend/config/wc2026.php` and `backend/config/wc2026_third_place.php`.
- **Data** — the public [martj42 international results](https://github.com/martj42/international_results)
  dataset (~49k matches, 1872→present). Re-fetched daily so live results flow in.
- **Frontend** — React + Vite SPA (Simulator / Group Fixtures / Final Bracket tabs,
  English + French), World Cup 2026 theme. It only renders; no modelling client-side.

## Running it

Requires Docker. From the repo root:

```bash
make up          # start mysql, app (php-fpm), nginx, scheduler, node (Vite)
make fresh       # migrate, seed teams + WC2026 draw, fetch ~49k matches, rebuild cache
```

Then open:

- **App (Vite dev):** http://localhost:5173
- **API (nginx):** http://localhost:8080/api/health

First boot, `node` installs frontend deps and starts Vite automatically.

### Common tasks

```bash
make data        # re-fetch latest results + rebuild cache
make test        # full backend test suite (PHPUnit, runs in the app container)
make rebuild     # recompute ratings only
docker compose exec app php artisan schedule:list   # show the scheduled jobs
```

The scheduler container runs `php artisan schedule:work`, which fires
`data:fetch` (05:00) then `cache:rebuild` (05:30) daily.

## API

| Endpoint | Description |
| --- | --- |
| `GET /api/teams` | All teams with Elo, FIFA rank and a WC2026 flag |
| `GET /api/wc2026` | The 12 groups, fixtures, hosts and data coverage |
| `GET /api/wc2026/fixtures` | Every group fixture, predicted (point-in-time) vs actual |
| `GET /api/wc2026/bracket` | The full knockout bracket — group standings, the eight best thirds slotted via FIFA's Annex C, and every tie predicted point-in-time, redrawing as real results land |
| `GET /api/predict?home=ARG&away=BRA&neutral=1&knockout=0` | Full prediction payload |

## Model parameters

Tunable coefficients live in `backend/config/model.php` (Elo K-factors, recency
half-life, Elo/FIFA blend weights, Dixon-Coles ρ, …). Data-derived statistics
(league averages, Elo/FIFA distributions, coverage) are stored in `model_meta`
and refreshed on every `cache:rebuild`.
