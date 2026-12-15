# Whizzonby Platform

Corporate website, procurement resource centre and internal business development platform for **Whizzonby**, a UK-incorporated technology consultancy.

> **Status: Sprint 1 (foundation) complete.** See [SPRINT_1_REPORT.md](SPRINT_1_REPORT.md). The public site shows a *development preview* only. The full homepage arrives in Sprint 2. The live whizzonby.com has **not** been modified.

## Repository

```text
apps/
  web/        Next.js 16 public website (TypeScript strict, Tailwind 4, shadcn/ui on Radix)
  backend/    Laravel 13 API + Filament 5 administration (PHP 8.3, PostgreSQL)
infrastructure/
  docker/     Dockerfiles (dev + prod targets), Postgres init
  nginx/      Reference production Nginx config (single origin)
  scripts/    dev.sh: setup, up, down, migrate, seed, admin, test, logs, reset
docs/         architecture · api · security · design · deployment · screenshots
brand-assets/ Original logo files (source of truth)
.github/      CI: backend, frontend (+ E2E/axe), security (gitleaks, audits)
sprint1       Sprint 1 specification (as supplied)
```

## Quick start

**Docker** (reference setup):
```bash
./infrastructure/scripts/dev.sh setup
./infrastructure/scripts/dev.sh admin      # create your administrator
```
Site: http://localhost:3000 · Admin: http://localhost:8000/admin · Mail: http://localhost:8025

**Native** (Laravel Herd + local PostgreSQL), as verified in Sprint 1: see [docs/deployment/LOCAL_DEVELOPMENT.md](docs/deployment/LOCAL_DEVELOPMENT.md#b-native-herd--postgresql-as-used-in-sprint-1).

## Everyday commands

| | Backend (`apps/backend`) | Frontend (`apps/web`) |
|---|---|---|
| Run | `php artisan serve` | `pnpm dev` |
| Migrate / seed | `php artisan migrate --seed` · `php artisan db:seed --class=DevelopmentSeeder` | |
| Create admin | `php artisan whizzonby:create-admin` | |
| Tests | `php artisan test` | `pnpm test` · `pnpm test:e2e` |
| Quality | `vendor/bin/pint --test` · `vendor/bin/phpstan analyse` | `pnpm typecheck` · `pnpm lint` · `pnpm check:contrast` |

## Ground rules (from the specification)

- **Never fabricate** clients, contracts, certifications, testimonials, statistics, staff numbers, offices or partnerships.
- Company facts are configurable and **stay unpublished until verified** in the admin panel (`settings.verify`).
- British English. WCAG 2.2 AA target. No gradients.
- Never commit secrets. `.env` files are ignored; `.env.example` files are documented.

## Documentation

- Architecture: [system](docs/architecture/SYSTEM_ARCHITECTURE.md) · [database](docs/architecture/DATABASE_ARCHITECTURE.md) · [decisions](docs/architecture/ARCHITECTURE_DECISIONS.md) · [modules](docs/architecture/MODULE_BOUNDARIES.md)
- Design: [brand](docs/design/BRAND_GUIDELINES.md) · [design system](docs/design/DESIGN_SYSTEM.md) · [information architecture](docs/design/INFORMATION_ARCHITECTURE.md) · [asset register](docs/design/ASSET_REGISTER.md) · [design research](docs/design/DESIGN_RESEARCH.md)
- Content: [guidelines](docs/content/CONTENT_GUIDELINES.md) · [legal review checklist](docs/content/LEGAL_REVIEW_CHECKLIST.md) · [portfolio](docs/content/PORTFOLIO_GUIDELINES.md) · [project verification checklist](docs/content/PROJECT_VERIFICATION_CHECKLIST.md) · [case studies](docs/content/CASE_STUDY_GUIDELINES.md) · [industry content](docs/content/INDUSTRY_CONTENT_GUIDELINES.md) · **[portfolio approval register](docs/content/PORTFOLIO_APPROVAL_REGISTER.md)**
- Security: [baseline](docs/security/SECURITY_BASELINE.md) · [threat model](docs/security/THREAT_MODEL.md) · [access control](docs/security/ACCESS_CONTROL.md)
- API: [conventions](docs/api/API_CONVENTIONS.md) · [OpenAPI](docs/api/OPENAPI.yaml)
- Deployment: [local development](docs/deployment/LOCAL_DEVELOPMENT.md) · [production architecture](docs/deployment/PRODUCTION_ARCHITECTURE.md) · [legacy redirect map](docs/deployment/LEGACY_REDIRECT_MAP.md) · [PostgreSQL hardening](docs/deployment/POSTGRESQL_HARDENING.md)
- Sprint reports: [Sprint 1](SPRINT_1_REPORT.md) · [Sprint 2](SPRINT_2_REPORT.md) · [Sprint 3](SPRINT_3_REPORT.md)
