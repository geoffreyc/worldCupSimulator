# World Cup 2026 Match Simulator — dev bench shortcuts.
# Pass UID/GID so files created in containers stay owned by the host user.
export UID := $(shell id -u)
export GID := $(shell id -g)

.PHONY: up down build seed fetch rebuild data test fresh logs shell

up:            ## Start the whole stack
	docker compose up -d

down:          ## Stop the stack
	docker compose down

build:         ## Rebuild images
	docker compose build

seed:          ## Run migrations + seeders
	docker compose exec app php artisan migrate --seed --force

fetch:         ## Download the latest results into the raw tables
	docker compose exec app php artisan data:fetch

rebuild:       ## Recompute the cache tables (ratings/form/meta)
	docker compose exec app php artisan cache:rebuild

data: fetch rebuild  ## Fetch fresh data, then rebuild the cache

fresh:         ## Drop everything, re-migrate, seed, fetch and rebuild
	docker compose exec app php artisan migrate:fresh --seed --force
	$(MAKE) data

test:          ## Run the backend test suite
	docker compose exec app php artisan test

logs:          ## Tail all container logs
	docker compose logs -f

shell:         ## Open a shell in the app container
	docker compose exec app bash
