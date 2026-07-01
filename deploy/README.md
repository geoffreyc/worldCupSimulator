# Deploying to HestiaCP

One-click deploy of the World Cup 2026 simulator to a Hestia (HestiaCP) server
over SSH. The script builds the React frontend, syncs the Laravel app into your
domain's `public_html`, and runs the release steps remotely.

## One-time server setup (Hestia panel)

1. **Web domain** — create e.g. `worldcup.example.com`, enable **Let's Encrypt SSL**.
2. **PHP** — set the domain's backend to **PHP-FPM 8.3** (install via Multi-PHP if needed).
   Needs `pdo_mysql`, `bcmath`, `mbstring`, `curl`.
3. **Database** — create a MariaDB DB + user; note the (user-prefixed) name/credentials.
4. **Cron** — add, to run the scheduled `data:fetch` / `cache:rebuild` jobs:
   ```
   * * * * * /usr/bin/php8.3 /home/USER/web/worldcup.example.com/public_html/artisan schedule:run
   ```
5. **Point nginx at Laravel's `public/`** — the app is deployed *into* `public_html`,
   but Laravel serves from `public_html/public`. Add a custom nginx template:
   ```bash
   cd /usr/local/hestia/data/templates/web/nginx/php-fpm/
   cp default.tpl laravel.tpl && cp default.stpl laravel.stpl
   ```
   In **both** new files change only two things (leave every `%placeholder%` as-is):
   - the `root ...;` line → add `/public` at the end
   - the main `location / { ... }` → `try_files $uri $uri/ /index.php?$query_string;`

   Then select **laravel** as the domain's web template and rebuild:
   ```bash
   v-rebuild-web-domains USER
   ```

## Configure the deploy

```bash
cp deploy/deploy.config.example.sh deploy/deploy.config.sh    # SSH_HOST, SSH_USER, REMOTE_PATH, PHP_BIN, …
cp deploy/.env.production.example  deploy/.env.production      # real DB creds, APP_URL, …
```

Both files are gitignored. `deploy/.env.production` is the **source of truth** for
the server's environment — the script uploads it to the server's `.env` on every
deploy (so you manage config locally, not over SSH). If its `APP_KEY` is blank,
the script generates one and writes it back into the file on first run.

Use SSH keys for a true one-click run (`ssh-copy-id USER@host`, or set `SSH_KEY`).

## Deploy

```bash
./deploy/deploy.sh                 # build, sync, migrate, cache
./deploy/deploy.sh --dry-run       # preview the file transfer only
./deploy/deploy.sh --no-build      # reuse the existing frontend/dist
./deploy/deploy.sh --seed --data   # also seed reference data + fetch/rebuild ratings
```

`--data` refreshes every data source — `data:fetch` (match results), `data:transfermarkt`
(national-team squad values from the committed `database/data/*.csv`), then `cache:rebuild`.
Run it once when deploying a release that adds/changes a data source (e.g. the
market-value feature) so the new `team_market_values` table gets populated.

### First deploy
With `deploy/.env.production` filled in, the first run uploads it as the server's
`.env`, then migrates. Add `--seed --data` on that first run to seed the
teams/WC2026 draw and load the ~49k-match history:

```bash
./deploy/deploy.sh --seed --data
```

After that, routine deploys are just `./deploy/deploy.sh`. The hourly cron keeps
results and ratings up to date, so you don't need `--data` on every deploy — only
when you ship a refreshed squad-value CSV (rebuilt via
`backend/tools/transfermarkt_national_values.py`), which needs one `--data` run to
re-ingest.

> If you have no `deploy/.env.production`, the script falls back to bootstrapping
> the server from the example and stops so you can edit `REMOTE_PATH/.env` by hand.

## What gets transferred

- **Synced:** the Laravel app + built SPA (into `public/`).
- **`.env`:** uploaded separately from your local `deploy/.env.production` (source of truth).
- **Never touched on the server:** `vendor/`, `storage/`, `bootstrap/cache/`
  (so dependencies and runtime data survive every deploy).
- `vendor/` is (re)built on the server via `composer install --no-dev`.
