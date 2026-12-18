# Impl 1 — Project foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver a runnable Laravel foundation with custom Docker Compose (Redis included), Makefile, Vite/Tailwind-ready app, QA tooling (Pest, Pint, Larastan 5, PHPMD, PCOV coverage), and GitHub Actions CI aligned with local `make qa` + tests.

**Architecture:** Two-phase delivery. Phase A adapts Docker/Make in the repo root (no `make up`). Phase B scaffolds Laravel via `create-project` in a temp directory, merges into the non-empty root, then starts the stack (only after user OK), wires QA + Redis env, and adapts `.github/workflows/ci.yml` for CI.

**Tech Stack:** PHP 8.5-fpm, nginx, MySQL 9, Redis, Mailpit, Adminer, Laravel (current stable), Vite, Tailwind, Pest, Pint, Larastan, PHPMD, PCOV, GitHub Actions.

**Spec:** [`docs/superpowers/specs/2026-12-17-impl-1-foundation-design.md`](../specs/2026-12-17-impl-1-foundation-design.md)

## Global Constraints

- Agent does **not** run git (`init`, `commit`, `push`, `add` for the purpose of committing). User owns all VCS. Plan steps say “User may commit” only.
- First `make up` only after Laravel exists in repo root, and only after explicit user approval.
- Ask before destructive ops (`migrate:fresh`, `docker compose down -v`).
- One stack at a time on host ports `80`, `3306`, `8081`, `8025`.
- Container/network/volume names: `helpdesk-*` prefix.
- App URL / nginx `server_name`: `laravel-helpdesk.localhost` (`APP_URL=http://laravel-helpdesk.localhost`).
- Do not name other personal projects in committed docs/rules/README.
- Preserve `docs/`, `.cursor/`, `AGENTS.md` when merging or copying.
- No domain/auth/Livewire/Filament in this plan. **CI is in scope** (`.github/workflows/ci.yml`).
- Scaffolding is install-first; behavior TDD starts with domain work in later impl steps. Impl 1 verifies with default Pest suite + `make qa` + optional `make test-coverage` + CI workflow adapted to the same commands.
- Delete Windows `*:Zone.Identifier` sidecar files if present after copy; do not commit them.

## File map (end state)

| Path | Responsibility |
|------|----------------|
| `AGENTS.md`, `.cursor/rules/collaboration.mdc` | Agent collaboration including no-git rule |
| `docker-compose.yml` | nginx, php, mysql, redis, mailpit, adminer |
| `docker/php/Dockerfile` | PHP 8.5-fpm, extensions, phpredis, PCOV, Xdebug, composer |
| `docker/php/conf.d/99-xdebug.ini` | `xdebug.mode=off` by default |
| `docker/nginx/default.conf` | vhost → `public/`, `server_name laravel-helpdesk.localhost` |
| `Makefile` | All MVP Make targets |
| Laravel app tree (`app/`, `bootstrap/`, `config/`, …) | Application (from create-project merge) |
| `.env.example` | Documented local defaults (Redis, Mailpit, MySQL) |
| `phpstan.neon` | Larastan level 5 |
| `phpmd.xml` | PHPMD ruleset |
| `tests/` | Pest (default + smoke as needed) |
| `.github/workflows/ci.yml` | CI: Pint, PHPStan, PHPMD, Pest on PHP 8.5 |

---

### Task 1: Record git ownership in agent rules

**Files:**
- Modify: `AGENTS.md`
- Modify: `.cursor/rules/collaboration.mdc`

**Interfaces:**
- Consumes: none
- Produces: collaboration rule — agent must not run git VCS commands; user owns init/commit/push

- [ ] **Step 1: Update `AGENTS.md` Collaboration / CLI section**

Add a bullet (English):

```markdown
- Do **not** run git commands (`init`, `add`, `commit`, `push`, etc.). The user owns all version control.
```

Keep existing “Commit / push / PR only when the user asks” consistent with this stronger rule (agent never runs git).

- [ ] **Step 2: Update `.cursor/rules/collaboration.mdc`**

Under Collaboration or CLI, add the same rule:

```markdown
- Do **not** run git commands (`init`, `add`, `commit`, `push`, etc.). The user owns all version control.
```

- [ ] **Step 3: Verify**

Open both files and confirm the no-git bullet is present and does not mention other projects.

- [ ] **Step 4: User may commit**

User decides whether/when to commit. Agent does not run git.

---

### Task 2: Phase A prerequisite — Docker sources in root

**Files:**
- Expect or create: `docker-compose.yml`, `docker/php/**`, `docker/nginx/**`, `Makefile`

**Interfaces:**
- Consumes: User-copied Docker/Make tree (preferred) or empty root needing full create
- Produces: Baseline files present for Task 3–6 adaptation

- [ ] **Step 1: Check what exists**

Run:

```bash
ls -la docker-compose.yml Makefile docker/php docker/nginx 2>&1
```

Expected: either files present (user copied) or missing.

- [ ] **Step 2: If missing — stop and ask user**

If Compose/Make/`docker/` are absent, ask the user to copy their known-good stack into the repo root (without overwriting `docs/`, `.cursor/`, `AGENTS.md`), then resume Task 2. Do not invent a second parallel stack while waiting.

If the user explicitly asks the agent to author Docker from scratch instead, proceed to Tasks 3–6 creating files greenfield (same end contract).

- [ ] **Step 3: Confirm preserve list**

Confirm these still exist and were not wiped:

```bash
test -f AGENTS.md && test -d docs/plans && test -d .cursor/rules && echo OK
```

Expected: `OK`

- [ ] **Step 4: User may commit**

Optional user commit of copied baseline before adaptation.

---

### Task 3: Adapt `docker-compose.yml` to helpdesk contract

**Files:**
- Modify or Create: `docker-compose.yml`

**Interfaces:**
- Consumes: baseline Compose from Task 2
- Produces: services nginx, php, mysql, redis, mailpit, adminer; `helpdesk-*` names; ports 80, 3306, 8081, 8025

- [ ] **Step 1: Set naming and ports**

Ensure roughly this shape (adjust image tags only if baseline differs but keep PHP 8.5 build + MySQL 9 + Redis):

```yaml
services:
  nginx:
    image: nginx:latest
    container_name: helpdesk-nginx
    ports:
      - "80:80"
    volumes:
      - ./:/var/www/html
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      - php
    networks:
      - helpdesk

  php:
    build:
      context: ./docker/php
      dockerfile: Dockerfile
    image: helpdesk-php:8.5-fpm
    container_name: helpdesk-php
    user: "1000:1000"
    volumes:
      - ./:/var/www/html
      - helpdesk-composer-cache:/home/composer/cache
    environment:
      COMPOSER_HOME: /home/composer
      COMPOSER_CACHE_DIR: /home/composer/cache
    extra_hosts:
      - "host.docker.internal:host-gateway"
    depends_on:
      mysql:
        condition: service_healthy
    networks:
      - helpdesk

  mysql:
    image: mysql:9
    container_name: helpdesk-mysql
    ports:
      - "3306:3306"
    environment:
      MYSQL_ROOT_PASSWORD: "${DB_ROOT_PASSWORD:-secret}"
      MYSQL_DATABASE: "${DB_DATABASE:-laravel_helpdesk}"
      MYSQL_USER: "${DB_USERNAME:-laravel}"
      MYSQL_PASSWORD: "${DB_PASSWORD:-secret}"
    volumes:
      - helpdesk-mysql-data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "127.0.0.1", "-uroot", "-p${DB_ROOT_PASSWORD:-secret}"]
      interval: 5s
      timeout: 5s
      retries: 20
    networks:
      - helpdesk

  redis:
    image: redis:alpine
    container_name: helpdesk-redis
    networks:
      - helpdesk

  adminer:
    image: adminer:latest
    container_name: helpdesk-adminer
    ports:
      - "8081:8080"
    environment:
      ADMINER_DEFAULT_SERVER: mysql
    depends_on:
      mysql:
        condition: service_healthy
    networks:
      - helpdesk

  mailpit:
    image: axllent/mailpit:latest
    container_name: helpdesk-mailpit
    ports:
      - "8025:8025"
      - "1025:1025"
    networks:
      - helpdesk

  node:
    image: node:latest
    container_name: helpdesk-node
    working_dir: /var/www/html
    user: "1000:1000"
    volumes:
      - ./:/var/www/html
    profiles:
      - frontend
    networks:
      - helpdesk
    entrypoint: ["npm"]

volumes:
  helpdesk-mysql-data:
  helpdesk-composer-cache:

networks:
  helpdesk:
    driver: bridge
```

- [ ] **Step 2: Remove old name prefixes**

Search and replace any non-`helpdesk` project prefixes on `container_name`, volumes, and networks.

- [ ] **Step 3: Verify Redis present**

Run:

```bash
grep -A5 '^  redis:' docker-compose.yml
```

Expected: redis service block with `helpdesk-redis` and `helpdesk` network.

- [ ] **Step 4: Do not run `make up`**

Phase A only.

---

### Task 4: PHP image — phpredis, PCOV, Xdebug off

**Files:**
- Modify or Create: `docker/php/Dockerfile`
- Modify or Create: `docker/php/conf.d/99-xdebug.ini`

**Interfaces:**
- Consumes: Compose `php` build context from Task 3
- Produces: image with `pdo_mysql`, `redis`, `pcov`, `xdebug` (mode off)

- [ ] **Step 1: Ensure Dockerfile installs extensions**

`docker/php/Dockerfile` must be based on `php:8.5-fpm` and include (among existing apt/ext installs):

```dockerfile
FROM php:8.5-fpm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip curl libzip-dev libpng-dev libicu-dev $PHPIZE_DEPS \
    && docker-php-ext-configure intl \
    && docker-php-ext-install pdo_mysql zip bcmath pcntl intl \
    && pecl install xdebug pcov redis \
    && docker-php-ext-enable pcov redis \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

# Match host UID/GID (compose user: "1000:1000")
RUN sed -i \
        -e 's/^user = www-data/user = 1000/' \
        -e 's/^group = www-data/group = 1000/' \
        -e 's/^;listen.owner = www-data/listen.owner = 1000/' \
        -e 's/^;listen.group = www-data/listen.group = 1000/' \
        /usr/local/etc/php-fpm.d/www.conf

RUN echo "; project docker/php/conf.d/99-xdebug.ini is loaded via PHP_INI_SCAN_DIR" \
        > /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && printf '%s\n' '[www]' 'clear_env = no' > /usr/local/etc/php-fpm.d/zz-clear-env.conf

ENV PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d:/var/www/html/docker/php/conf.d

RUN mkdir -p /home/composer/cache && chown -R 1000:1000 /home/composer
ENV COMPOSER_HOME=/home/composer
ENV COMPOSER_CACHE_DIR=/home/composer/cache

WORKDIR /var/www/html
```

If the baseline Dockerfile already has most of this, **add only** `pecl install redis` + `docker-php-ext-enable redis` (and PCOV if missing).

- [ ] **Step 2: Xdebug default off**

Create/update `docker/php/conf.d/99-xdebug.ini`:

```ini
zend_extension=xdebug
xdebug.mode=off
xdebug.client_host=host.docker.internal
xdebug.client_port=9003
xdebug.start_with_request=trigger
```

- [ ] **Step 3: Sanity grep**

```bash
grep -E 'redis|pcov|xdebug' docker/php/Dockerfile docker/php/conf.d/99-xdebug.ini
```

Expected: redis + pcov in Dockerfile; `xdebug.mode=off` in ini.

---

### Task 5: nginx vhost for helpdesk

**Files:**
- Modify or Create: `docker/nginx/default.conf`

**Interfaces:**
- Consumes: Compose nginx volume mount
- Produces: `server_name laravel-helpdesk.localhost`; root `/var/www/html/public`

- [ ] **Step 1: Write vhost**

```nginx
server {
    listen 80;
    server_name laravel-helpdesk.localhost;
    root /var/www/html/public;
    index index.php index.html;

    charset utf-8;
    client_max_body_size 64M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass php:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_read_timeout 300;
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

- [ ] **Step 2: Verify server_name**

```bash
grep server_name docker/nginx/default.conf
```

Expected: `laravel-helpdesk.localhost`

---

### Task 6: Makefile MVP targets

**Files:**
- Modify or Create: `Makefile`

**Interfaces:**
- Consumes: Compose service name `php`, optional `node` profile
- Produces: all targets listed in Global Constraints / spec

- [ ] **Step 1: Ensure core variables and help**

```makefile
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
```

- [ ] **Step 2: Stack + Xdebug + frontend**

```makefile
up start: ## Start the Docker stack
	@test -f $(ENV_FILE) || cp .env.example $(ENV_FILE)
	$(COMPOSE) up -d --build

down stop: ## Stop the Docker stack
	$(COMPOSE) down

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
	$(NODE) ci
	$(NODE) run build

npm-dev: ## Run Vite dev server (foreground)
	$(COMPOSE) run --rm --service-ports --entrypoint npm node run dev
```

- [ ] **Step 3: QA + test + queue + wrappers**

```makefile
pint: ## Check code style with Laravel Pint (no writes)
	$(PHP) vendor/bin/pint --test

pint-fix: ## Fix code style with Laravel Pint
	$(PHP) vendor/bin/pint

phpstan: ## Run Larastan / PHPStan
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

phpmd: ## Run PHPMD
	$(PHP) vendor/bin/phpmd app text phpmd.xml --no-cache

qa: ## Gate: Pint --test + PHPStan + PHPMD
	$(PHP) vendor/bin/pint --test
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G
	$(PHP) vendor/bin/phpmd app text phpmd.xml --no-cache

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
```

- [ ] **Step 4: List targets**

```bash
make help
```

Expected: includes `up`, `qa`, `test`, `test-coverage`, `queue-work`, `xdebug-on`.

- [ ] **Step 5: Phase A checkpoint — pause for user**

Announce Phase A DoD met (Compose + docker + Makefile + rules). **Do not** run `make up`. Wait for user OK before Phase B (Task 7).

---

### Task 7: Scaffold Laravel into temp directory and merge to root

**Files:**
- Create (temp): `/tmp/laravel-helpdesk-scaffold/` (or `../.laravel-helpdesk-scaffold/`)
- Create/Modify in root: Laravel application files (`artisan`, `app/`, `bootstrap/`, `composer.json`, …)
- Preserve: `docs/`, `.cursor/`, `AGENTS.md`, `docker-compose.yml`, `docker/`, `Makefile`

**Interfaces:**
- Consumes: Phase A Docker ready; PHP/Composer available via host or one-off container
- Produces: Laravel app in repo root alongside Docker

- [ ] **Step 1: Create project in temp dir**

Prefer running Composer via Docker so host PHP is not required:

```bash
docker run --rm -u "$(id -u):$(id -g)" -v /tmp:/tmp -w /tmp composer:2 \
  create-project laravel/laravel laravel-helpdesk-scaffold
```

Expected: `/tmp/laravel-helpdesk-scaffold` contains `artisan` and `composer.json`.

- [ ] **Step 2: Merge into repo root without clobbering protected paths**

From repo root:

```bash
# Copy Laravel files; do not overwrite Docker/docs/rules/agents
shopt -s dotglob
for item in /tmp/laravel-helpdesk-scaffold/*; do
  name=$(basename "$item")
  case "$name" in
    docs|.cursor|AGENTS.md|docker|docker-compose.yml|Makefile) echo "skip $name";;
    *)
      if [ -e "$name" ]; then echo "EXISTS $name — merge carefully"; else cp -a "$item" .; fi
      ;;
  esac
done
# Also copy hidden Laravel files except .git
for item in /tmp/laravel-helpdesk-scaffold/.[!.]*; do
  name=$(basename "$item")
  case "$name" in
    .git|.env) echo "skip $name";;
    *) [ -e "$name" ] || cp -a "$item" . ;;
  esac
done
```

If `composer.json` already exists from a partial copy, stop and resolve manually.

- [ ] **Step 3: Confirm Laravel + Docker coexist**

```bash
test -f artisan && test -f docker-compose.yml && test -f Makefile && test -f AGENTS.md && echo OK
```

Expected: `OK`

- [ ] **Step 4: Pause before `make up`**

Ask user for explicit OK to start the stack (Task 8).

---

### Task 8: First `make up` and smoke HTTP

**Files:**
- Create (local, untracked): `.env` (from `.env.example` after Task 9 — if Task 9 not done yet, finish Task 9 first)
- Order: complete Task 9 env keys **before** or immediately as part of first `up` (Makefile copies `.env.example` → `.env` if missing)

**Interfaces:**
- Consumes: User approval; Laravel + Docker in root; `.env.example` with Redis/MySQL/Mailpit
- Produces: Running stack; HTTP 200 from welcome page

- [ ] **Step 1: Confirm user OK**

Do not proceed without explicit approval to run `make up`.

- [ ] **Step 2: Ensure `.env` exists with Docker hosts**

If Task 9 already updated `.env.example`, then:

```bash
test -f .env || cp .env.example .env
```

- [ ] **Step 3: Start stack**

```bash
make up
```

Expected: containers `helpdesk-nginx`, `helpdesk-php`, `helpdesk-mysql`, `helpdesk-redis`, `helpdesk-mailpit`, `helpdesk-adminer` healthy/up.

- [ ] **Step 4: Generate app key if needed**

```bash
make artisan cmd="key:generate"
```

Expected: application key set in `.env`.

- [ ] **Step 5: Smoke HTTP**

```bash
curl -s -o /dev/null -w "%{http_code}" -H "Host: laravel-helpdesk.localhost" http://127.0.0.1/
```

Expected: `200` (or redirect `302` to HTTPS-less welcome — accept 200/302).

---

### Task 9: `.env.example` — Redis, MySQL, Mailpit, logging

**Files:**
- Modify: `.env.example`

**Interfaces:**
- Consumes: Compose service hostnames from Task 3
- Produces: documented defaults for local Docker

- [ ] **Step 1: Set required keys in `.env.example`**

Ensure these values (keep other Laravel defaults):

```env
APP_NAME="Laravel Helpdesk"
APP_URL=http://laravel-helpdesk.localhost

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel_helpdesk
DB_USERNAME=laravel
DB_PASSWORD=secret
DB_ROOT_PASSWORD=secret

SESSION_DRIVER=database

CACHE_STORE=redis
QUEUE_CONNECTION=redis

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="noreply@laravel-helpdesk.localhost"
MAIL_FROM_NAME="${APP_NAME}"

LOG_CHANNEL=stack
LOG_STACK=single,stderr
```

Exact `LOG_*` may follow Laravel 12 defaults; ensure a stack suitable for containers (file + stderr) without inventing unsupported channels.

- [ ] **Step 2: Sync local `.env` if stack already running**

```bash
# User-local file — do not commit
grep -E '^(APP_URL|DB_HOST|CACHE_STORE|QUEUE_CONNECTION|REDIS_HOST|MAIL_HOST)=' .env
```

Expected: URL/host/redis/mailpit values match example.

- [ ] **Step 3: Note on ordering**

If implementing strictly in order: run Task 9 **before** Task 8 Step 2 so first `make up` picks up correct defaults. If Task 8 already ran, update `.env` and `make restart` or recreate php container.

---

### Task 10: Install and configure QA tooling

**Files:**
- Modify: `composer.json` / `composer.lock` (via composer require)
- Create: `phpstan.neon`
- Create: `phpmd.xml`
- Modify: `tests/` as Pest requires (Pest installer)

**Interfaces:**
- Consumes: Running `helpdesk-php` container with vendor writable
- Produces: `vendor/bin/pint`, `phpstan`, `phpmd`; Pest as test runner; Make qa/test/test-coverage work

- [ ] **Step 1: Require packages**

```bash
make composer cmd="require --dev pestphp/pest pestphp/pest-plugin-laravel laravel/pint larastan/larastan phpmd/phpmd"
```

If Laravel already shipped Pint, skip duplicate. Run Pest installer as prompted:

```bash
make php cmd="vendor/bin/pest --init"
```

(or the project’s documented Pest Laravel install command if the installer differs)

Expected: `tests/Pest.php` exists; `phpunit.xml` / Pest config present.

- [ ] **Step 2: Create `phpstan.neon`**

```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
    level: 5
```

- [ ] **Step 3: Create `phpmd.xml`**

```xml
<?xml version="1.0"?>
<ruleset name="Laravel Helpdesk">
    <description>PHPMD ruleset</description>
    <rule ref="rulesets/cleancode.xml">
        <exclude name="StaticAccess"/>
        <exclude name="ElseExpression"/>
    </rule>
    <rule ref="rulesets/codesize.xml"/>
    <rule ref="rulesets/controversial.xml"/>
    <rule ref="rulesets/design.xml"/>
    <rule ref="rulesets/naming.xml">
        <exclude name="ShortVariable"/>
        <exclude name="LongVariable"/>
    </rule>
    <rule ref="rulesets/unusedcode.xml"/>
</ruleset>
```

Tune excludes only if `make phpmd` fails on framework-idiomatic code; do not silence blindly.

- [ ] **Step 4: Run tests**

```bash
make test
```

Expected: PASS (default Laravel/Pest suite).

- [ ] **Step 5: Run QA**

```bash
make qa
```

Expected: Pint `--test`, PHPStan, PHPMD all exit 0. Fix reported issues in app/config as needed.

- [ ] **Step 6: Run coverage (no gate)**

```bash
make test-coverage
```

Expected: command succeeds; `coverage/` HTML report created. No minimum % required.

---

### Task 11: Adapt GitHub Actions CI

**Files:**
- Modify: `.github/workflows/ci.yml` (user already dropped a baseline)

**Interfaces:**
- Consumes: Task 10 QA packages + `.env.example`; Pest as test runner
- Produces: CI job equivalent to local Pint + PHPStan + PHPMD + `php artisan test`

- [ ] **Step 1: Confirm workflow exists**

```bash
test -f .github/workflows/ci.yml && echo OK
```

Expected: `OK` (already present in repo).

- [ ] **Step 2: Align workflow with Makefile / Pest**

Target content (adapt from baseline; keep `actions/checkout@v4` and `shivammathur/setup-php@v2`):

```yaml
name: CI

on:
  push:
    branches: [main]
  pull_request:
    branches: [main]

jobs:
  qa:
    name: Pint, PHPStan, PHPMD, Pest
    runs-on: ubuntu-latest

    steps:
      - name: Checkout
        uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.5'
          extensions: mbstring, pdo_sqlite, sqlite3, intl, zip
          coverage: none

      - name: Prepare application
        run: |
          mkdir -p bootstrap/cache storage/framework/{cache,sessions,views} storage/logs
          cp .env.example .env

      - name: Install Composer dependencies
        run: composer install --prefer-dist --no-interaction --no-progress

      - name: Generate application key
        run: php artisan key:generate

      - name: Pint
        run: vendor/bin/pint --test

      - name: PHPStan
        run: vendor/bin/phpstan analyse --memory-limit=1G

      - name: PHPMD
        run: vendor/bin/phpmd app text phpmd.xml --no-cache

      - name: Pest
        run: php artisan test
```

Notes:
- Job title and final step use **Pest** (`php artisan test`), not “PHPUnit” labeling alone.
- PHPMD CLI must match Makefile: `phpmd app text phpmd.xml --no-cache` (not a non-standard `analyze` subcommand unless the installed PHPMD version requires it — prefer Makefile parity).
- CI does **not** need Redis/MySQL services for MVP: ensure `phpunit.xml` / `.env.testing` (or CI env) uses `sqlite` / `array` / `sync` for DB/cache/queue so Actions stays self-contained. Add that testing env in Task 10 if missing.
- No coverage step/gate in CI for MVP.

- [ ] **Step 3: Remove Windows Zone.Identifier junk if present**

```bash
find . -name '*:Zone.Identifier' -type f -delete
```

Expected: no `Makefile:Zone.Identifier` / `ci.yml:Zone.Identifier` left to commit.

- [ ] **Step 4: Document for user**

CI will only run after the repo is on GitHub with `main` and Laravel+vendor tooling from Tasks 7–10 exist. Local verification remains `make test` && `make qa`.

---

### Task 12: Impl 1 closure docs

**Files:**
- Modify: `docs/superpowers/specs/2026-12-17-impl-1-foundation-design.md` (status line)
- Optionally note in `docs/plans/helpdesk.md` that Impl 1 foundation files exist (only if a single clear status line is appropriate — do not rewrite planning history)

**Interfaces:**
- Consumes: Tasks 1–11 DoD met
- Produces: Spec marked reviewed/implemented for Impl 1 foundation

- [ ] **Step 1: Update spec status**

```markdown
Status: approved — implemented (Impl 1 foundation)
```

- [ ] **Step 2: Final verification checklist**

```bash
make test && make qa
curl -s -o /dev/null -w "%{http_code}" -H "Host: laravel-helpdesk.localhost" http://127.0.0.1/
```

Expected: tests/qa green; HTTP 200/302. CI file present and aligned.

- [ ] **Step 3: User may commit**

User creates git history when ready. Agent does not run git.

---

## Self-review (vs spec)

| Spec requirement | Task |
|------------------|------|
| Git ownership in AGENTS + collaboration | Task 1 |
| User copy then adapt / preserve docs | Task 2 |
| Compose: nginx/php/mysql/redis/mailpit/adminer, helpdesk-*, ports | Task 3 |
| phpredis, PCOV, Xdebug off | Task 4 |
| nginx `laravel-helpdesk.localhost` | Task 5 |
| Makefile targets including test-coverage + qa | Task 6 |
| Phase A pause / no make up | Task 6 Step 5 |
| create-project temp + merge | Task 7 |
| make up only with user OK + smoke HTTP | Task 8 |
| .env.example Redis/MySQL/Mailpit/logs | Task 9 |
| Pest, Pint, Larastan 5, PHPMD, coverage | Task 10 |
| GitHub Actions CI aligned with make qa/test | Task 11 |
| User owns git; no domain/Filament | Global Constraints + Task 12 |

No TBD placeholders. Task 8/9 ordering noted explicitly (env before first up when possible).
