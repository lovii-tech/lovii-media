# S0 Decisions — lovii-media

Date: 2026-12-31 (owner-confirmed). Status: scaffold/S0.

## Decisions

1. **Separate service/repo:** `lovii-tech/lovii-media` (private). Separate from `lovii-core`.
2. **Stack:** PHP 8.4 + minimal Laravel API (queues/migrations/validation/logs/tests), Dockerized.
3. **Storage (v1):** local volume + nginx static. Immutable ULID filenames. `Cache-Control: public, max-age=31536000, immutable`. Storage interface abstraction in code for future S3 (no contract change).
4. **Deployments:**
   - `dev`: fonotext-stand / t-ai.
   - `prod`: one product-host service serving **both** app-staging and app-prod (no two prod services).
5. **Stg/prod separation (inside one prod service):** token selects contour (`MEDIA_TOKEN_STG` / `MEDIA_TOKEN_PROD`) + storage prefix `stg/` / `prod/` + `env` field in DB. No data crossover.
6. **v1 scope (later slices):** `catalog_product` + `merchant_logo` + Moysklad import. Avatars later. AI optional later.
7. **Integration model (later):** core proxies upload to media service; idempotency key; fail-safe import (`null` on photo failure); feature flag `MEDIA_SERVICE_ENABLED`; dual-path/rollback.
8. **AI (later, S5):** fonotext optional/non-critical. AI jobs go to registry, executed when available. Sync upload path must never depend on fonotext.
9. **Non-goals now:** no business upload/processing logic, no AI, no avatar migration, no prod deploy.

## References

- Plan: `lovii-core` `docs/backlog-audit-2026-12-30/plan-core-117-media-service.md`
- Infra request: `lovii-core` `docs/backlog-audit-2026-12-30/issue-infra-media-fonotext.md`
