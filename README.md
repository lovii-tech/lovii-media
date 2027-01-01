# LOVII Media Service (`lovii-media`)

Separate media service for LOVII (issue #117). It handles catalog product/logo image upload, normalization, storage, and URL delivery for `lovii-core`.

**Status:** S0 scaffold only — no business upload/processing logic yet.

## Purpose

- Accept uploads/imports for catalog product images and merchant logos (v1 scope later).
- Normalize images (EXIF orientation, resize, WebP) and store immutable files (ULID names).
- Return stable public URLs for core to persist.
- Keep AI editing/generation (fonotext) as an optional async contour (later, non-critical).

This service is intentionally separate from `lovii-core` so media processing does not block core releases.

## Environments

| Environment | Host / purpose | Notes |
|---|---|---|
| `dev` | fonotext-stand / t-ai | Dev/test deploy. |
| `prod` (single service) | product host | **One service** serves both app-staging and app-prod. |

### Staging/prod token model (one prod service)

Prod runs as **one** `lovii-media` service (not two). Separation is logical:

- **Token selects contour:** `MEDIA_TOKEN_STG` for app-staging, `MEDIA_TOKEN_PROD` for app-prod.
- **Storage prefix:** `stg/` or `prod/` (no cross-contour file mixing).
- **DB field:** records carry `env` (`stg` / `prod`).
- **No data crossover:** credentials/tokens/prefixes are distinct; one token must never write to the other contour.

Core calls the same prod media URL but uses the contour-specific token.

## Storage (v1)

- `STORAGE_DISK=local` on a mounted volume.
- Nginx serves static files from `STORAGE_LOCAL_ROOT` at `/media/*`.
- Immutable filenames (ULID) + `Cache-Control: public, max-age=31536000, immutable`.
- Storage interface abstraction planned so S3 can be added later without contract changes.

## API (scaffold)

- `GET /up` — Laravel health endpoint.
- `GET /api/v1/health` — JSON health: `{"status":"ok"}`.

Business endpoints (`/v1/uploads`, `/v1/imports`, AI jobs) are added in later slices.

## Local run

### With Docker (recommended)

```bash
cp .env.example .env
# set APP_KEY (or let container generate) and adjust ports if needed
docker compose up --build
```

Then:

```bash
curl http://localhost:8088/up
curl http://localhost:8088/api/v1/health
```

The dev compose runs 3 services: `media` (php-fpm), `nginx` (static + fastcgi), `db` (postgres).

### Without Docker

Requires PHP 8.4+ and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
curl http://127.0.0.1:8000/api/v1/health
```

## Configuration

See `.env.example`. Key variables:

- `APP_*`, `APP_URL` — app basics.
- `DB_*` — database connection.
- `MEDIA_TOKEN_STG`, `MEDIA_TOKEN_PROD` — contour tokens (stg/prod separation).
- `STORAGE_DISK`, `STORAGE_LOCAL_ROOT`, `MEDIA_PUBLIC_BASE_URL` — local static storage.
- `FONOTEXT_*` — optional AI integration (disabled by default; non-critical).

## Docs

- `docs/decisions.md` — S0 decisions.
- Plan: `docs/backlog-audit-2026-12-30/plan-core-117-media-service.md` (in `lovii-core` backlog docs).
- Infra request: `docs/backlog-audit-2026-12-30/issue-infra-media-fonotext.md` (in `lovii-core` backlog docs).
