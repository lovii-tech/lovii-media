# Deploy model (lovii-media)

This document defines the safe delivery model for `lovii-media` as a **public** repository.

## Principles

- **Public code, no secrets in git.** The repository contains no credentials, hostnames, private keys, tokens, or production env files. Real values live only in GitHub Environment secrets or on the target hosts.
- **GitHub-hosted CI/build only.** All workflows run on `ubuntu-latest` GitHub-hosted runners. No self-hosted runners are used for this public repository.
- **Secrets only in GitHub Environments.** Deploy secrets are scoped to `dev` and `prod` environments, not repository-wide secrets.
- **Prod requires human approval.** The `prod` environment must require reviewers before a deploy job can use its secrets.
- **Minimal permissions.** Workflows declare explicit `permissions` (least privilege). The default is `contents: read`.
- **Pinned actions.** GitHub Actions are pinned to full commit SHAs (with the version in a comment) to reduce supply-chain risk.
- **No `pull_request_target`.** PR workflows do not run with write/base-repo secrets. The CI workflow uses `pull_request`.
- **No deploy on fork PRs.** Deploy workflows are not triggered by `pull_request`/`pull_request_target`. Build publishes only on pushes to `main` or `v*` tags in this repository.

## Workflows

| Workflow | File | Trigger | Runner | Purpose |
|---|---|---|---|---|
| CI | `.github/workflows/ci.yml` | `push` to `main`, `pull_request` | `ubuntu-latest` | Composer validate + PHPUnit tests. No secrets. |
| Build image | `.github/workflows/build-image.yml` | `push` to `main`, tags `v*` | `ubuntu-latest` | Build Docker image and push to GHCR. Uses only `GITHUB_TOKEN`. |
| Deploy dev | `.github/workflows/deploy-dev.yml` | `workflow_dispatch` (main only), or after successful Build image on `main` | `ubuntu-latest` | SSH deploy to dev using `dev` environment secrets. |
| Deploy prod | `.github/workflows/deploy-prod.yml` | `workflow_dispatch` only | `ubuntu-latest` | SSH deploy to prod using `prod` environment secrets. |

## Image publishing

`build-image.yml` builds `docker/Dockerfile` and pushes to GHCR:

- Registry: `ghcr.io`
- Image: `ghcr.io/lovii-tech/lovii-media`
- Tags:
  - `sha-<full-commit-sha>` (always)
  - branch/tag ref (`main`, `v1.2.3`)
  - `latest` (default branch only)

The build uses `GITHUB_TOKEN` with `packages: write` permission. No personal tokens or registry secrets are stored in the repo.

## Deploy flow

Deploy workflows connect from a GitHub-hosted runner to the target host over SSH and run a minimal deploy script:

1. Validate the selected ref (dev: `main` only; prod: `main` or `v*` tag, prefer tag).
2. Resolve/validate the image tag.
3. SSH to the host using environment secrets.
4. `cd` to the deploy path, pull the selected image tag, run `docker compose up -d`.

The deploy script is intentionally small. Host-side prerequisites (Docker, Compose, `.env.prod`, compose file, GHCR pull access, nginx/static config) are managed outside this public repo.

### Dev

- GitHub Environment: `dev`
- Trigger: manual (`workflow_dispatch`, main ref only) or automatic after a successful image build on `main`
- Concurrency: one dev deploy at a time (`deploy-dev`)
- Secrets (environment-scoped):
  - `DEV_HOST` — SSH host (placeholder until infra is ready)
  - `DEV_USER` — SSH user
  - `DEV_SSH_KEY` — private key for deploy user
  - `DEV_PATH` — absolute path to the deploy directory on the host

### Prod

- GitHub Environment: `prod`
- Trigger: manual (`workflow_dispatch`) only
- Ref policy: `main` or `v*` tag allowed; **prefer deploying a released `v*` tag**
- Concurrency: one prod deploy at a time (`deploy-prod`)
- Secrets (environment-scoped):
  - `PROD_HOST` — SSH host (placeholder until infra is ready)
  - `PROD_USER` — SSH user
  - `PROD_SSH_KEY` — private key for deploy user
  - `PROD_PATH` — absolute path to the deploy directory on the host

## Rollback

Rollback is a redeploy of a previously known-good image tag (no git revert required for an emergency rollback):

1. Pick a previous `sha-<commit>` or released `v*` tag that exists in GHCR.
2. Run **Deploy prod** (or **Deploy dev**) via `workflow_dispatch`.
3. Select the appropriate ref (prefer the release tag for prod) and provide the known-good `image_tag`.
4. The workflow pulls that tag and recreates containers.

If a DB migration is not backward-compatible, roll forward with a fix release instead of rolling the image back.

## GitHub settings the owner must enable

These are repository/org settings; workflows cannot enforce them by themselves.

### 1. Environments

Create GitHub Environments in repository settings:

- `dev`
  - Add secrets: `DEV_HOST`, `DEV_USER`, `DEV_SSH_KEY`, `DEV_PATH`.
  - Optional: restrict deployment branches to `main`.
  - No required reviewers needed (dev is fast path), unless owner prefers.
- `prod`
  - Add secrets: `PROD_HOST`, `PROD_USER`, `PROD_SSH_KEY`, `PROD_PATH`.
  - **Required reviewers:** enable and add the minimal trusted reviewer set (owners/release managers).
  - Restrict deployment branches/tags to `main` and `v*` (or tags only, if you want stricter prod policy).
  - Optional: deployment wait timer.

### 2. Branch protection / ruleset for `main`

Recommended for a public repo:

- Require a pull request before merging (no direct pushes).
- Require approvals (at least 1 trusted reviewer; 2 for higher assurance).
- Require status checks to pass: `CI / test` (and build check if desired).
- Require branches to be up to date before merging (optional, but safer).
- Disallow force pushes.
- Disallow branch deletion.
- Restrict who can push/merge to trusted maintainers.

### 3. Tag/release protection

- Restrict who can create/push `v*` tags (trusted maintainers/release managers only).
- Prefer creating prod releases from reviewed tags.

### 4. Actions/security settings

- Actions allowed: selected/allowed actions only (at minimum the pinned actions used here) or GitHub-owned + trusted verified creators.
- Keep "Require actions to be pinned to a full-length commit SHA" enabled where available.
- Disable unused workflow permissions; default workflow token permission should be read-only.
- Do not enable self-hosted runners for this public repository.
- Keep Dependabot/security alerts enabled.

### 5. GHCR package access

- Ensure the image package `ghcr.io/lovii-tech/lovii-media` has appropriate visibility.
- If package is private, preconfigure hosts with a read-only deploy credential for GHCR pulls (not stored in git). If package is public, no pull secret is needed.

## Infra placeholders (until hosts are ready)

The workflows are safe and ready, but they assume host-side deploy layout exists:

- A deploy directory (`DEV_PATH` / `PROD_PATH`) containing the compose file used by the workflow (`docker-compose.prod.yml`) and a valid `.env.prod`.
- Docker + Docker Compose installed on the host.
- Host can pull the selected GHCR image tag.
- nginx/static `/media/*` config is applied per `docker/nginx/default.conf` and `docker-compose.prod.yml` comments.
- For the single prod host serving both stg/prod app contexts, keep separation by token/storage prefix/env as described in `docker-compose.prod.yml`.

Until these are ready, keep environment secrets unset/placeholder and do not run deploy workflows against real hosts.
