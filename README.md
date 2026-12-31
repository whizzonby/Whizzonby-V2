# Whizzonby Platform

Corporate website, procurement resource centre and internal business development platform for **Whizzonby**, a UK-incorporated technology consultancy.

> **Status: Sprint 6 (marketing, Insights, analytics, SEO and customer acquisition) delivered for review.** See [SPRINT_6_REPORT.md](SPRINT_6_REPORT.md). Twelve article drafts await editorial review; nothing is published automatically and **live marketing email is disabled** until SES is verified. Analytics is first-party and consent-based. Owner decisions are listed in [marketing owner actions](docs/marketing/MARKETING_OWNER_ACTIONS.md). The live whizzonby.com has **not** been modified.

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
sprint1 … Sprint 6   Sprint specifications (as supplied)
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
| Procurement | `php artisan procurement:fixtures [--remove]` · `procurement:sample-statements` · `schedule:work` | |
| CRM / commercial | `php artisan crm:fixtures [--remove] [--volume=N]` · `commercial:sample-pdfs` · `crm:refresh` | |
| Marketing / Insights | `php artisan db:seed --class=InsightsEditorialSeeder` · `marketing:fixtures [--remove]` · `insights:publish-scheduled` · `analytics:aggregate` | `node scripts/capture-sprint6.mjs` |
| Quality | `vendor/bin/pint --test` · `vendor/bin/phpstan analyse` | `pnpm typecheck` · `pnpm lint` · `pnpm check:contrast` |

## Ground rules (from the specification)

- **Never fabricate** clients, contracts, supplier registrations, insurance, certifications, testimonials, statistics, staff numbers, offices or partnerships.
- Company facts are configurable and **stay unpublished until verified** in the admin panel (`settings.verify`).
- British English. WCAG 2.2 AA target. No gradients.
- Never commit secrets. `.env` files are ignored; `.env.example` files are documented.

## Documentation

- Architecture: [system](docs/architecture/SYSTEM_ARCHITECTURE.md) · [database](docs/architecture/DATABASE_ARCHITECTURE.md) · [decisions](docs/architecture/ARCHITECTURE_DECISIONS.md) · [modules](docs/architecture/MODULE_BOUNDARIES.md)
- Design: [brand](docs/design/BRAND_GUIDELINES.md) · [design system](docs/design/DESIGN_SYSTEM.md) · [information architecture](docs/design/INFORMATION_ARCHITECTURE.md) · [asset register](docs/design/ASSET_REGISTER.md) · [design research](docs/design/DESIGN_RESEARCH.md)
- Content: [guidelines](docs/content/CONTENT_GUIDELINES.md) · [legal review checklist](docs/content/LEGAL_REVIEW_CHECKLIST.md) · [portfolio](docs/content/PORTFOLIO_GUIDELINES.md) · [project verification checklist](docs/content/PROJECT_VERIFICATION_CHECKLIST.md) · [case studies](docs/content/CASE_STUDY_GUIDELINES.md) · [industry content](docs/content/INDUSTRY_CONTENT_GUIDELINES.md) · **[portfolio approval register](docs/content/PORTFOLIO_APPROVAL_REGISTER.md)** · [procurement content](docs/content/PROCUREMENT_CONTENT_GUIDELINES.md) · [capability statements](docs/content/CAPABILITY_STATEMENT_GUIDELINES.md) · [document publication](docs/content/DOCUMENT_PUBLICATION_GUIDELINES.md)
- Business (Sprint 4): [procurement research](docs/business/PROCUREMENT_RESEARCH.md) · [readiness checklist](docs/business/PROCUREMENT_READINESS_CHECKLIST.md) · [supplier registration register](docs/business/SUPPLIER_REGISTRATION_REGISTER.md) · [document approval register](docs/business/PROCUREMENT_DOCUMENT_APPROVAL_REGISTER.md) · **[owner actions](docs/business/PROCUREMENT_OWNER_ACTIONS.md)** · [draft policies](docs/business/policy-drafts/README.md)
- Security: [baseline](docs/security/SECURITY_BASELINE.md) · [threat model](docs/security/THREAT_MODEL.md) · [access control](docs/security/ACCESS_CONTROL.md)
- API: [conventions](docs/api/API_CONVENTIONS.md) · [OpenAPI](docs/api/OPENAPI.yaml)
- Deployment: [local development](docs/deployment/LOCAL_DEVELOPMENT.md) · [production architecture](docs/deployment/PRODUCTION_ARCHITECTURE.md) · [legacy redirect map](docs/deployment/LEGACY_REDIRECT_MAP.md) · [PostgreSQL hardening](docs/deployment/POSTGRESQL_HARDENING.md)
- Business (Sprint 5): [business development playbook](docs/business/BUSINESS_DEVELOPMENT_PLAYBOOK.md) · [CRM operating guide](docs/business/CRM_OPERATING_GUIDE.md) · [lead qualification](docs/business/LEAD_QUALIFICATION_GUIDE.md) · [proposal preparation](docs/business/PROPOSAL_PREPARATION_GUIDE.md) · [commercial approval matrix](docs/business/COMMERCIAL_APPROVAL_MATRIX.md) · [partnership development](docs/business/PARTNERSHIP_DEVELOPMENT_GUIDE.md) · **[CRM owner actions](docs/business/CRM_OWNER_ACTIONS.md)**
- Admin: [information architecture](docs/design/ADMIN_INFORMATION_ARCHITECTURE.md) · Deployment: [email (SES)](docs/deployment/EMAIL_DELIVERY_SES.md) · [Linux validation](docs/deployment/LINUX_VALIDATION.md)
- Marketing (Sprint 6): [strategy](docs/marketing/MARKETING_STRATEGY.md) · [SEO strategy](docs/marketing/SEO_STRATEGY.md) · [keyword map](docs/marketing/SEO_KEYWORD_MAP.md) · [content strategy](docs/marketing/CONTENT_STRATEGY.md) · [editorial guidelines](docs/marketing/EDITORIAL_GUIDELINES.md) · [90-day calendar](docs/marketing/CONTENT_CALENDAR_90_DAYS.md) · [email marketing](docs/marketing/EMAIL_MARKETING_GUIDE.md) · [analytics events](docs/marketing/ANALYTICS_EVENT_TAXONOMY.md) · [attribution](docs/marketing/ATTRIBUTION_MODEL.md) · [consent and privacy](docs/marketing/CONSENT_AND_PRIVACY.md) · [search launch checklist](docs/marketing/SEARCH_ENGINE_LAUNCH_CHECKLIST.md) · **[marketing owner actions](docs/marketing/MARKETING_OWNER_ACTIONS.md)**
- Sprint reports: [Sprint 1](SPRINT_1_REPORT.md) · [Sprint 2](SPRINT_2_REPORT.md) · [Sprint 3](SPRINT_3_REPORT.md) · [Sprint 4](SPRINT_4_REPORT.md) · [Sprint 5](SPRINT_5_REPORT.md) · [Sprint 6](SPRINT_6_REPORT.md)
