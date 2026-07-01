#!/usr/bin/env bash
#
# One-click deploy for the World Cup 2026 simulator to a HestiaCP server.
#
#   1. builds the React frontend to static files
#   2. stages the Laravel backend + built SPA (excluding dev/runtime files)
#   3. syncs it over SSH (rsync-over-SSH) into the domain's public_html
#   4. runs the release steps remotely (composer, migrate, caches)
#
# Usage:
#   ./deploy/deploy.sh [--seed] [--data] [--tune] [--no-build] [--dry-run]
#
#   --seed      run `db:seed` after migrating (first deploy / reseed reference data)
#   --data      refresh data sources (`data:fetch` + `data:transfermarkt` + `data:xg`) + `cache:rebuild`
#   --tune      run `model:tune` after deploying (backtest + auto-calibrate the model)
#   --no-build  reuse the existing frontend/dist instead of rebuilding
#   --dry-run   show what rsync would transfer, change nothing
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
STAGING="$SCRIPT_DIR/.build"

# ---------- pretty logging ----------
c_blue=$'\033[1;34m'; c_green=$'\033[1;32m'; c_red=$'\033[1;31m'; c_dim=$'\033[2m'; c_off=$'\033[0m'
step() { echo "${c_blue}▶ $*${c_off}"; }
ok()   { echo "${c_green}✓ $*${c_off}"; }
die()  { echo "${c_red}✗ $*${c_off}" >&2; exit 1; }

# ---------- flags ----------
DO_SEED=false; DO_DATA=false; DO_TUNE=false; DO_BUILD=true; DRY_RUN=false
for arg in "$@"; do
  case "$arg" in
    --seed) DO_SEED=true ;;
    --data) DO_DATA=true ;;
    --tune) DO_TUNE=true ;;
    --no-build) DO_BUILD=false ;;
    --dry-run) DRY_RUN=true ;;
    -h|--help) sed -n '2,18p' "$0"; exit 0 ;;
    *) die "Unknown option: $arg" ;;
  esac
done

# ---------- config ----------
CONFIG="$SCRIPT_DIR/deploy.config.sh"
[ -f "$CONFIG" ] || die "Missing $CONFIG — copy deploy.config.example.sh and fill it in."
# shellcheck source=/dev/null
source "$CONFIG"
: "${SSH_HOST:?set SSH_HOST in deploy.config.sh}"
: "${SSH_USER:?set SSH_USER}"
: "${REMOTE_PATH:?set REMOTE_PATH}"
SSH_PORT="${SSH_PORT:-22}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

# ---------- prerequisites ----------
command -v rsync >/dev/null || die "rsync is required on this machine."
command -v ssh   >/dev/null || die "ssh is required on this machine."

SSH_OPTS=(-p "$SSH_PORT" -o StrictHostKeyChecking=accept-new)
[ -n "${SSH_KEY:-}" ] && SSH_OPTS+=(-i "$SSH_KEY")
SSH_TARGET="$SSH_USER@$SSH_HOST"

# ---------- resolve the environment file ----------
# A real deploy/.env.production is the source of truth (uploaded to the server's
# .env every deploy). Falling back to the example means a first-deploy bootstrap.
warn() { echo "${c_dim}! $*${c_off}"; }
if [ -f "$SCRIPT_DIR/.env.production" ]; then
  ENV_SRC="$SCRIPT_DIR/.env.production"; USING_REAL_ENV=true
elif [ -f "$SCRIPT_DIR/.env.production.example" ]; then
  ENV_SRC="$SCRIPT_DIR/.env.production.example"; USING_REAL_ENV=false
  warn "No deploy/.env.production — using the example as a first-deploy bootstrap."
else
  die "No deploy/.env.production or .env.production.example found."
fi

# Make sure a real env has an APP_KEY (generate + persist one if it's blank).
if $USING_REAL_ENV && grep -qE '^APP_KEY=[[:space:]]*$' "$ENV_SRC"; then
  command -v openssl >/dev/null || die "APP_KEY is empty and openssl isn't available to generate one."
  NEW_KEY="base64:$(openssl rand -base64 32)"
  sed -i.bak "s|^APP_KEY=.*|APP_KEY=$NEW_KEY|" "$ENV_SRC" && rm -f "$ENV_SRC.bak"
  ok "Generated a new APP_KEY in $ENV_SRC"
fi

# Public URL (for the post-deploy health check).
APP_URL="$(grep -E '^APP_URL=' "$ENV_SRC" | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"

# ---------- 1. build frontend ----------
if $DO_BUILD; then
  step "Building frontend"
  ( cd "$PROJECT_ROOT" && eval "${BUILD_FRONTEND_CMD:-cd frontend && npm ci && npm run build}" )
  ok "Frontend built"
fi
[ -d "$PROJECT_ROOT/frontend/dist" ] || die "frontend/dist not found — run without --no-build first."

# ---------- 2. stage release ----------
step "Staging release"
rm -rf "$STAGING"
mkdir -p "$STAGING"
rsync -a \
  --exclude='.git' --exclude='.github' --exclude='node_modules' --exclude='vendor' \
  --exclude='.env' --exclude='tests' --exclude='.phpunit.result.cache' \
  --exclude='storage/logs/*' --exclude='storage/framework/cache/*' \
  --exclude='storage/framework/sessions/*' --exclude='storage/framework/views/*' \
  --exclude='storage/app/*' \
  "$PROJECT_ROOT/backend/" "$STAGING/"
# built SPA lives alongside Laravel's public/ (index.php) — same origin, no proxy
cp -r "$PROJECT_ROOT/frontend/dist/." "$STAGING/public/"
# ship the example so an example-only first deploy can bootstrap a server .env
[ -f "$SCRIPT_DIR/.env.production.example" ] && \
  cp "$SCRIPT_DIR/.env.production.example" "$STAGING/.env.production.example"
ok "Staged at $STAGING"

# ---------- 3. sync to server ----------
step "Syncing to $SSH_TARGET:$REMOTE_PATH"
RSYNC_FLAGS=(-az --delete-after
  --exclude='.env' --exclude='/vendor' --exclude='/storage' \
  --exclude='/bootstrap/cache' --exclude='/composer.phar')
$DRY_RUN && RSYNC_FLAGS+=(--dry-run --itemize-changes)
rsync "${RSYNC_FLAGS[@]}" -e "ssh ${SSH_OPTS[*]}" "$STAGING/" "$SSH_TARGET:$REMOTE_PATH/"
ok "Files synced"

if $DRY_RUN; then ok "Dry run complete — nothing else changed."; exit 0; fi

# ---------- 3b. upload environment ----------
# rsync deliberately skips .env; push the real env here as the source of truth.
if $USING_REAL_ENV; then
  step "Uploading environment to server .env"
  rsync -az -e "ssh ${SSH_OPTS[*]}" "$ENV_SRC" "$SSH_TARGET:$REMOTE_PATH/.env"
  ok "Environment uploaded"
fi

# ---------- 4. remote release steps ----------
SEED_CMD="true"; $DO_SEED && SEED_CMD="$PHP_BIN artisan db:seed --force"
# data:transfermarkt + data:xg ingest committed CSV assets (database/data/) into
# team_market_values / matches.*_xg; both must precede cache:rebuild so the model
# stats (mv_mean/std) and xG-based strengths are current.
DATA_CMD="true"; $DO_DATA && DATA_CMD="$PHP_BIN artisan data:fetch && $PHP_BIN artisan data:transfermarkt && $PHP_BIN artisan data:xg && $PHP_BIN artisan cache:rebuild"
# model:tune backtests vs actual results, persists tuned params, and runs its own
# cache:rebuild — so it must come after data is present.
TUNE_CMD="true"; $DO_TUNE && TUNE_CMD="$PHP_BIN artisan model:tune"

step "Running release steps on server"
set +e
ssh "${SSH_OPTS[@]}" "$SSH_TARGET" bash -s <<EOF
set -euo pipefail
cd "$REMOTE_PATH"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public bootstrap/cache

# Resolve Composer; bootstrap a local composer.phar if none is on the server PATH.
if command -v "$COMPOSER_BIN" >/dev/null 2>&1; then
  COMPOSER="$COMPOSER_BIN"
elif [ -f composer.phar ]; then
  COMPOSER="$PHP_BIN composer.phar"
else
  echo "[server] Composer not found — downloading composer.phar"
  if command -v curl >/dev/null 2>&1; then
    curl -fsSL https://getcomposer.org/composer-stable.phar -o composer.phar
  elif command -v wget >/dev/null 2>&1; then
    wget -q https://getcomposer.org/composer-stable.phar -O composer.phar
  else
    $PHP_BIN -r "copy('https://getcomposer.org/composer-stable.phar','composer.phar');"
  fi
  COMPOSER="$PHP_BIN composer.phar"
fi
echo "[server] Using composer: \$COMPOSER"

if [ ! -f .env ]; then
  echo "[server] No .env yet — bootstrapping from example."
  cp .env.production.example .env
  \$COMPOSER install --no-dev --optimize-autoloader --no-interaction
  $PHP_BIN artisan key:generate --force
  echo "__NEEDS_ENV__"
  exit 7
fi

\$COMPOSER install --no-dev --optimize-autoloader --no-interaction
$PHP_BIN artisan down || true
$PHP_BIN artisan migrate --force
$SEED_CMD
$PHP_BIN artisan config:cache
$PHP_BIN artisan route:cache
$PHP_BIN artisan view:cache
$DATA_CMD
$TUNE_CMD
$PHP_BIN artisan up || true
chmod -R 775 storage bootstrap/cache 2>/dev/null || true
echo "__DEPLOY_OK__"
EOF
rc=$?
set -e

if [ "$rc" -eq 7 ]; then
  echo
  echo "${c_dim}First deploy detected.${c_off} Edit the database credentials at:"
  echo "    $REMOTE_PATH/.env"
  echo "then run this script again (add --seed --data on that run to load the data)."
  exit 0
fi
[ "$rc" -eq 0 ] || die "Remote release failed (exit $rc)."
ok "Release steps complete"

# ---------- post-deploy health check ----------
if [ -n "${APP_URL:-}" ] && command -v curl >/dev/null; then
  step "Health check → $APP_URL/api/health"
  code="$(curl -s -m 15 -o /dev/null -w '%{http_code}' "$APP_URL/api/health" || echo 000)"
  if [ "$code" = "200" ]; then
    ok "API healthy — deployed to $APP_URL"
  else
    warn "API health check returned HTTP $code."
    warn "Most common cause: the domain's PHP-FPM version doesn't match (this app needs PHP 8.3)."
    warn "Check the domain's backend template in Hestia, and tail: $REMOTE_PATH/storage/logs/laravel.log"
    exit 1
  fi
else
  ok "Deployed to $APP_URL"
fi
