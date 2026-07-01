# World Cup 2026 — Match Prediction Engine

Gamified web app: pick two nations → server predicts the most likely scoreline,
win/draw/win probabilities, top-5 scorelines, expected goals, and all-time H2H.
Can auto-select real fixtures from the live WC2026 draw. All modelling is
**server-side**; the React frontend only renders.

## Architecture

```
frontend/  React + Vite SPA ─fetch /api/*─► nginx ─► php-fpm (Laravel) ─► MySQL
                                                          ▲
                                          scheduler ──────┘  (data:fetch + cache:rebuild)
```

- **backend/** — Laravel 13, PHP 8.3. Raw tables (`matches`, `shootouts`,
  `fifa_rankings`) hold ingested data; **cache tables** (`team_ratings`,
  `team_form`, `model_meta`) hold precomputed aggregates the predictor reads.
- **Algorithm** — `cache:rebuild` computes World-Football-Elo (chronological),
  time-decay-weighted attack/defense strengths, and recent form.
  `PredictionService` blends Elo + FIFA rank + squad market value into a power,
  adds form + fatigue (rest-days), builds Poisson goal rates → Dixon-Coles-
  corrected score matrix, derives outputs per request (reads cache tables only).
- **Data** — public [martj42 international results](https://github.com/martj42/international_results)
  (~49k matches, 1872→present), re-fetched daily; FIFA rankings; and free
  [Transfermarkt](https://github.com/dcaribou/transfermarkt-datasets) national-team
  squad market values (`team_market_values`, dated → point-in-time); and free
  [StatsBomb](https://github.com/statsbomb/open-data) match xG (`matches.home_xg/away_xg`,
  WC 2018/22 + Euro 2020/24) used in place of goals for strengths when `use_xg` is on.
- **frontend/** — React + Vite SPA, WC2026 theme, en/fr i18n.

## Key code

- Services: `backend/app/Services/` — `PredictionService`, `PoissonService`,
  `EloBuilder`, `RatingBuilder`, `FormBuilder`, `BacktestEngine`,
  `ModelCalibrator`, `PointInTimeRatings*` (backtest), `WorldCupFixtureService`,
  `TeamResolver`.
- Commands: `backend/app/Console/Commands/` — `DataFetch`, `CacheRebuild`, `ModelTune`,
  `TransfermarktFetch` (`data:transfermarkt`, ingests the squad-value CSV built by
  `backend/tools/transfermarkt_national_values.py` from free Transfermarkt raw data),
  `XgFetch` (`data:xg`, ingests the xG CSV built by `backend/tools/statsbomb_xg.py`).
- Controllers: `PredictionController`, `WorldCupController`, `TeamController`.
- Routes: `backend/routes/api.php`. Frontend: `frontend/src/`.
- Model params: `backend/config/model.php` (Elo K-factors, recency half-life,
  Elo/FIFA/market-value blend `weights`, `rest_coeff` fatigue, `use_xg`,
  `competition_only` toggle, Dixon-Coles ρ).
  Data-derived stats (incl. `mv_mean`/`mv_std`) live in `model_meta`, refreshed
  each `cache:rebuild`.

## API

| Endpoint | Description |
| --- | --- |
| `GET /api/teams` | All teams w/ Elo, FIFA rank, WC2026 flag |
| `GET /api/wc2026` | 12 groups, fixtures, hosts, data coverage |
| `GET /api/wc2026/fixtures` | Group fixtures, predicted (point-in-time) vs actual |
| `GET /api/wc2026/bracket` | Full knockout bracket (standings → Annex C thirds → predicted ties, redraws on real results) |
| `GET /api/predict?home=ARG&away=BRA&neutral=1&knockout=0` | Full prediction |
| `GET /api/health` | Health check |

## Final Bracket feature

The "Final Bracket" tab (`frontend/src/components/BracketBoard.jsx`) renders the
knockout tree from `WorldCupBracketService`. It computes group standings (real
results where played, model most-likely scores elsewhere; tiebreak pts→GD→GF→H2H
mini-table→FIFA rank), ranks the 12 thirds and slots the best 8 via FIFA's **Annex
C** combination table, then walks the fixed bracket tree (`config/wc2026.php`)
predicting each tie under knockout rules, propagating real winners forward.
- `config/wc2026.php` — knockout match tree (sources + dates) + third-place pools.
- `config/wc2026_third_place.php` — the 495-row Annex C lookup (validated: every
  row is a pool-respecting perfect matching). Source: FIFA regs Annex C.
- `WorldCupFixtureService::predictMatch/groupResults/knockoutActual` are shared by
  both the group-fixtures and bracket paths.

## Running & testing — Docker

**Docker is available and the stack is typically already running** (`docker compose ps`).
The host itself only has **PHP 8.1** (suite needs 8.3) and Node 22, so backend
commands run **in the container** — `docker compose exec -T app php artisan …`, or
the Makefile targets. Host `php` is only good for `php -l` linting; run tests via
`make test` (or `docker compose exec -T app php artisan test`). Use the Makefile:

```bash
make up      # start mysql, app (php-fpm), nginx, scheduler, node (Vite)
make fresh   # migrate, seed teams + WC2026 draw, fetch ~49k matches, rebuild cache
make data    # re-fetch results + rebuild cache
make rebuild # recompute ratings only
make test    # backend test suite (Poisson + Prediction)
make shell   # shell in the app container
```

Ports: app (Vite) http://localhost:5173 · API (nginx) http://localhost:8080/api ·
MySQL host 33060.

## Scheduling (`backend/routes/console.php`)

The scheduler container (`schedule:work` locally; OS cron `* * * * * artisan
schedule:run` in prod) runs:
- `data:fetch` **hourly** (:00) + `cache:rebuild` **hourly** (:15) — re-sync the
  raw data each hour and recompute the cache tables so live results surface within
  the hour (the algorithm only reads the cache tables, so the rebuild must follow
  the fetch).
- `model:tune` **daily at 05:30** — backtest + auto-tune coefficients (RPS); it
  only persists on improvement, writes tuned params to `model_meta` (merged over
  `config/model.php`), and rebuilds the cache itself afterward.

To change cadence, edit `routes/console.php` (read live each `schedule:run`, not
config/route-cached). On the prod server this file is the source of truth — push
just it (no full redeploy needed).

## Deploy

`deploy/deploy.sh` → one-click deploy to a HestiaCP server over SSH (builds the
SPA, syncs Laravel, runs release steps). Config in gitignored
`deploy/deploy.config.sh` + `deploy/.env.production` (source of truth for server
`.env`). See `deploy/README.md`. `vendor/`, `storage/`, `bootstrap/cache/` are
never touched on the server.

> Note: `backend/README.md` is stock Laravel boilerplate — ignore it. This repo
> is not a git repository.
