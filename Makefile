# Laravel Helpdesk — Docker Compose wrappers (nginx, php-fpm, MySQL, Redis, Mailpit).
# Prefer these targets over raw docker compose / artisan in the container.

COMPOSE := docker compose
PHP     := $(COMPOSE) exec php
NODE    := $(COMPOSE) run --rm --entrypoint npm node
ENV_FILE := .env
XDEBUG_INI := docker/php/conf.d/99-xdebug.ini

.DEFAULT_GOAL := help

.PHONY: help up start down stop build restart \
	xdebug-on xdebug-off xdebug-status \
	frontend npm-dev \
	pint pint-fix phpstan phpmd qa \
	test test-coverage \
	queue-work \
	artisan composer php shell

help: ## Show available targets
	@awk 'BEGIN {FS = ":.*##"} /^[a-zA-Z_-]+:.*##/ {printf "  %-18s %s\n", $$1, $$2}' $(MAKEFILE_LIST)

up: ## Start the Docker stack
	@test -f $(ENV_FILE) || cp .env.example $(ENV_FILE)
	$(COMPOSE) up -d --build

start: up ## Alias for up

down: ## Stop the Docker stack
	$(COMPOSE) down

stop: down ## Alias for down

build: ## Rebuild images
	$(COMPOSE) build

restart: ## Restart all services
	$(COMPOSE) restart

xdebug-on: ## Enable Xdebug (xdebug.mode=debug) and restart php
	sed -i 's/^xdebug\.mode=.*/xdebug.mode=debug/' $(XDEBUG_INI)
	$(COMPOSE) restart php
	@echo "Xdebug enabled (mode=debug). Listen on port 9003 in the IDE."

xdebug-off: ## Disable Xdebug (xdebug.mode=off) and restart php
	sed -i 's/^xdebug\.mode=.*/xdebug.mode=off/' $(XDEBUG_INI)
	$(COMPOSE) restart php
	@echo "Xdebug disabled (mode=off)."

xdebug-status: ## Show xdebug.mode inside the php container
	@$(PHP) php -r 'echo "xdebug.mode=" . ini_get("xdebug.mode") . PHP_EOL;'

frontend: ## Install JS deps and run production build
	@if [ -f package-lock.json ]; then $(NODE) ci; else $(NODE) install; fi
	$(NODE) run build

npm-dev: ## Run Vite dev server (foreground)
	$(COMPOSE) run --rm --service-ports --entrypoint npm node run dev

pint: ## Check code style with Laravel Pint (no writes)
	$(PHP) vendor/bin/pint --test

pint-fix: ## Fix code style with Laravel Pint
	$(PHP) vendor/bin/pint

phpstan: ## Run Larastan / PHPStan
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

phpmd: ## Run PHPMD
	$(PHP) sh -c 'rm -rf ~/.pdepend /tmp/pdepend* && vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml --no-cache'

qa: ## Gate: Pint --test + PHPStan + PHPMD
	$(PHP) vendor/bin/pint --test
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G
	$(PHP) sh -c 'rm -rf ~/.pdepend /tmp/pdepend* && vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml --no-cache'

test: ## Run all Pest tests
	$(PHP) php artisan test

test-coverage: ## Pest with HTML coverage (PCOV; no % gate)
	$(PHP) php artisan test --coverage-html=coverage

queue-work: ## Foreground queue worker (Redis → Mailpit)
	$(PHP) php artisan queue:work

artisan: ## Run artisan; usage: make artisan cmd="migrate"
	$(PHP) php artisan $(cmd)

composer: ## Run composer; usage: make composer cmd="install"
	$(PHP) composer $(cmd)

php: ## Run php; usage: make php cmd="-v"
	$(PHP) php $(cmd)

shell: ## Shell into php container
	$(COMPOSE) exec php sh