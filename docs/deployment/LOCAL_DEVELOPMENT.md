# Local Development

Two supported setups. Both need no paid third-party services.

| | **A. Docker Compose** (reference) | **B. Native: Laravel Herd + local PostgreSQL** |
|---|---|---|
| Needs | Docker Desktop (WSL2 on Windows) | PHP 8.3 (Herd), Composer, Node 22+, pnpm, PostgreSQL 17+ |
| Includes | backend, queue, scheduler, web, PostgreSQL 17, Redis 7, Mailpit, MinIO | backend + web; you supply PostgreSQL. Without Redis, use the `database` cache and queue drivers |
| Verified in Sprint 1 | Configuration written, **not run on the author's machine** (Docker Desktop's WSL engine failed to start; see the Sprint 1 report) | **Yes**: the whole Sprint 1 verification ran this way |

---

## A. Docker Compose

```bash
cp .env.example .env
cp apps/backend/.env.example apps/backend/.env
./infrastructure/scripts/dev.sh setup      # build, install, key, migrate + seed roles/menus
./infrastructure/scripts/dev.sh admin      # create your administrator (interactive)
```

| Task | Command |
|---|---|
| Start / stop | `./infrastructure/scripts/dev.sh up` / `down` |
| Migrate | `./infrastructure/scripts/dev.sh migrate` |
| Development seed (sample `[DEV]` data) | `./infrastructure/scripts/dev.sh seed` |
| Create administrator | `./infrastructure/scripts/dev.sh admin` |
| Tests (backend + frontend unit) | `./infrastructure/scripts/dev.sh test` |
| End-to-end tests | `./infrastructure/scripts/dev.sh e2e` |
| Logs | `./infrastructure/scripts/dev.sh logs [backend\|web\|queue…]` |
| Reset all local data | `./infrastructure/scripts/dev.sh reset` (asks first) |

URLs: site http://localhost:3000 · admin http://localhost:8000/admin · Mailpit http://localhost:8025 · MinIO console http://localhost:9001.
All ports bind to `127.0.0.1` only. PostgreSQL creates `whizzonby` and `whizzonby_test` on first start.

**Windows:** run from Git Bash or WSL2. File watching on bind mounts uses polling (`WATCHPACK_POLLING`). If Docker Desktop reports `\\wsl$\docker-desktop … network name cannot be found`, try **Troubleshoot → Restart**, `wsl --update`, then a reboot.

---

## B. Native (Herd + PostgreSQL), as used in Sprint 1

1. **Create the database role and databases** (as the `postgres` superuser):
   ```bash
   psql -U postgres -h 127.0.0.1 \
     -c "CREATE ROLE whizzonby LOGIN PASSWORD 'local-dev-only';" \
     -c "CREATE DATABASE whizzonby OWNER whizzonby;" \
     -c "CREATE DATABASE whizzonby_test OWNER whizzonby;"
   ```
2. **Backend**
   ```bash
   cd apps/backend
   composer install
   cp .env.example .env
   # Without Redis: set CACHE_STORE=database and QUEUE_CONNECTION=database, and MAIL_MAILER=log
   php artisan key:generate
   php artisan migrate --seed                         # roles, permissions, menus (production-safe)
   php artisan db:seed --class=DevelopmentSeeder      # optional [DEV] sample data
   php artisan whizzonby:create-admin                 # your own administrator
   php artisan serve --host=127.0.0.1 --port=8000
   php artisan queue:work                             # separate terminal, if testing queued work
   ```
3. **Frontend**
   ```bash
   cd apps/web
   pnpm install
   printf 'SITE_ENV=development\nSITE_URL=http://localhost:3000\nAPI_INTERNAL_URL=http://127.0.0.1:8000\n' > .env.local
   pnpm dev
   ```

### Development accounts (`DevelopmentSeeder` only)

`<role>@example.test` (e.g. `super-administrator@example.test`). The password is **not stored in the repository**: set `DEV_SEED_PASSWORD` in your local `apps/backend/.env` before seeding, or the seeder generates one and prints it once. **Local only.** The seeder refuses to run when `APP_ENV=production`. Each account is forced through MFA setup at first sign-in (or set `ADMIN_REQUIRE_MFA=false` in a *local* `.env`; it is ignored in every other environment).

---

## Tests

| Suite | Command | Needs |
|---|---|---|
| Backend unit + feature (Pest, PostgreSQL `whizzonby_test`) | `cd apps/backend && php artisan test` (or `vendor/bin/pest`) | PostgreSQL |
| Code style / static analysis | `vendor/bin/pint --test` · `vendor/bin/phpstan analyse --memory-limit=1G` | |
| Frontend types / lint / unit | `cd apps/web && pnpm typecheck && pnpm lint && pnpm test` | |
| Contrast tokens | `pnpm check:contrast` | |
| E2E + axe (Playwright) | `pnpm exec playwright install chromium` once, then `pnpm test:e2e` | API running with `DevelopmentSeeder` data |
| MFA browser verification + report screenshots | `node scripts/capture-sprint1.mjs` | both servers; the dev Super Administrator's MFA must be unset (it is enabled by the run) |

The test suite refuses to run against any database other than `whizzonby_test`.

## Sprint 2 additions

**Backend `.env`** (see `.env.example` for all values):

| Variable | Purpose |
|---|---|
| `INTERNAL_API_TOKEN` | Shared secret: lets the Next.js server forward the visitor IP (`X-Client-IP`). Same value in `apps/web/.env.local`. |
| `FRONTEND_INTERNAL_URL`, `FRONTEND_REVALIDATE_SECRET` | Optional: instant cache refresh on content edits. Same secret as `REVALIDATE_SECRET` in the web app. Leave empty to rely on the one-minute cache lifetime. |
| `DEV_SEED_PASSWORD` | Password for the `[DEV]` accounts. If unset, `DevelopmentSeeder` generates and prints one. |
| `RATE_LIMIT_ENQUIRIES_PER_HOUR` / `_PER_DAY` | Enquiry limits per IP (production defaults 5 and 20). Raise locally for testing. |
| `ENQUIRY_*_RETENTION_DAYS`, `ENQUIRY_PRIVACY_NOTICE_VERSION` | Retention and privacy-notice versioning |

**Seed content:** `php artisan db:seed --class=ContentSeeder` (services, draft legal pages, navigation). `DevelopmentSeeder` calls it and adds seven `[DEV]` sample enquiries.

**Queue worker (needed for enquiry emails):** `php artisan queue:work database --tries=5`. Mail goes to the `log` mailer (`storage/logs/laravel.log`) or Mailpit. The team notification is only sent once **Settings → Company Information → System → Enquiry notification recipient** is set **and verified**. Never point it at a real third-party address during testing.

**Images:** `pnpm build` needs `sharp` (a direct dependency). The standalone server copies its native libraries via `outputFileTracingIncludes`. For a local production run, copy `public/` and `.next/static/` into `.next/standalone/` (as the Dockerfile does).

**Screenshots:** `DEV_ADMIN_PASSWORD=... node scripts/capture-sprint2.mjs` (writes to `docs/screenshots/sprint-2/`; sets up and masks MFA for the dev Super Administrator). Reset that account's MFA first if it was already set up.

## Sprint 3 additions

- `php artisan db:seed --class=ContentSeeder` now also runs `PortfolioSeeder` (technologies, industries, private draft candidates, navigation).
- `php artisan portfolio:fixtures --images`: labelled placeholder images on the drafts, for admin previews (run by `DevelopmentSeeder`).
- `php artisan portfolio:fixtures --publish`: publishes `[DEV FIXTURE]` records through the real workflow (for E2E tests of public portfolio pages). `--remove` deletes them. Never available in production.
- Previews: set `FRONTEND_URL` (backend, default `http://localhost:3000`) and the same `INTERNAL_API_TOKEN` in both apps. The admin **Preview** action opens `/preview/{token}`.
- Evidence files are stored in `apps/backend/storage/app/evidence` (git-ignored, private).
- Backend tests never call the frontend (`phpunit.xml` blanks `FRONTEND_INTERNAL_URL`).
- PostgreSQL hardening: [POSTGRESQL_HARDENING.md](POSTGRESQL_HARDENING.md).
- Low memory: running `artisan serve`, `pnpm dev`, a queue worker and Playwright together needs several GB free. Stop the production-build server when not testing it.

## Sprint 4 additions

- **Seeding:** `ProcurementSeeder` runs from `DatabaseSeeder` and again from `ContentSeeder`, so the procurement navigation is created whichever runs first. It is idempotent: templates, a readiness checklist with every item Missing, draft compliance statements. No company records.
- **Fixtures:** `php artisan procurement:fixtures` creates `[DEV FIXTURE]` company facts (only where no real published fact exists), four documents (public, on request, on request with email verification, internal only), a published capability statement, supplier records, opportunities and requests, all through the real workflows. `--remove` restores the previous state. The procurement Playwright spec needs them. Never available in production.
- **Sample PDFs:** `php artisan procurement:sample-statements --out=../../docs/screenshots/sprint-4/pdfs` renders all seven variants plus two stress cases (long content, missing optional fields) with a development watermark. Check them with `python apps/web/scripts/pdf-qa.py docs/screenshots/sprint-4/pdfs --images` (needs `pip install pymupdf`): A4 size, embedded fonts, page numbers, clipping, overlaps, watermark, selectable text, and a PNG per page.
- **Scheduler:** `php artisan schedule:work` runs `procurement:reminders` (every 15 minutes, idempotent), `procurement:refresh` (daily: expiry statuses, statement integrity) and `procurement:prune` (daily retention). Reminder emails need the queue worker.
- **Private storage:** documents in `apps/backend/storage/app/procurement-documents`, supplier evidence in `storage/app/procurement-evidence` (both git-ignored). Dompdf font cache in `storage/framework/cache/dompdf`.
- **Settings (`.env`, optional):** `PROCUREMENT_REMINDER_OFFSETS` (default `30d,14d,7d,3d,24h`), `PROCUREMENT_ACCESS_TTL_DAYS` (14), `PROCUREMENT_ACCESS_MAX_DOWNLOADS` (10), `RATE_LIMIT_DOCUMENT_REQUESTS_PER_HOUR` / `_PER_DAY` (5 / 20), `RATE_LIMIT_PROCUREMENT_ACCESS` (20 per minute), and `PROCUREMENT_*_RETENTION_DAYS` (proposed defaults pending owner review).
- **Secure access links** need the same `INTERNAL_API_TOKEN` in both apps: `proxy.ts` validates each token against the API before rendering.
- **Lighthouse:** `CHROME_PATH=… node apps/web/scripts/lighthouse-run.mjs <outDir> mobile 3 "" procurement …` against a production build (`pnpm build && pnpm start --port 3100`). Stop the server afterwards to free memory.
- **Screenshots:** `DEV_ADMIN_PASSWORD=… node apps/web/scripts/capture-sprint4.mjs` writes to `docs/screenshots/sprint-4/` (fixtures required; reset the dev Super Administrator's MFA first).
- **Windows only:** Filament builds its font stylesheet URL with `DIRECTORY_SEPARATOR`, giving a broken `/fonts/filament/filament/interindex.css`. `App\Filament\Support\PortableFont` rewrites it on Windows; Linux servers are unaffected.
- **Docker** is still unavailable on this machine (the WSL engine doesn't start), so the Compose environment (Redis, MinIO, Mailpit, workers) has not been tested in Sprint 4.


## Sprint 5 additions

- **Migrations and seed:** `php artisan migrate`, then `php artisan db:seed --class=CrmSeeder` (10 email templates, four approval policies, all off) and re-run `RolesAndPermissionsSeeder` for the new permissions.
- **CRM fixtures:** `php artisan crm:fixtures` creates ten labelled scenarios (`[DEV FIXTURE]`, `example.test`) through the real workflows: new enquiry, qualified lead, cloud opportunity with discovery and follow-up, linked tender, partnership discussion, draft and in-review proposals, an approved and accepted proposal with an issued quotation and an executed contract (closed won), and an overdue follow-up. Add `--volume=500` for performance testing. Remove everything with `php artisan crm:fixtures --remove` (also deletes generated PDFs, deadlines and notifications, and restores company settings it touched; audit entries are kept). Never available in production.
- **Sample PDFs:** `php artisan commercial:sample-pdfs --out=../../docs/screenshots/sprint-5/pdfs` (four proposals, fixed-price and retainer quotations, drafts and a long-content stress case; nothing is stored), then `python apps/web/scripts/pdf-qa.py docs/screenshots/sprint-5/pdfs --images`.
- **Scheduler:** `crm:refresh --notify-only` every 15 minutes (overdue-task notifications) and `crm:refresh` daily at 01:30 (expiry of proposals, quotations and contracts, deadline sync, notification pruning), alongside the Sprint 4 commands.
- **Notifications:** the admin bell polls every 60 s. Email copies need a queue worker and are off by default per user.
- **File scanning:** `FILE_SCANNER=none` locally (no ClamAV), so uploads stay quarantined until reviewed. See docs/security/SECURITY_BASELINE.md.
- **Testing publication caching properly:** `next dev` doesn't cache, so publication tests pass trivially there. To test caching, build and start production with a revalidation secret and point the API at it for that run:
  ```bash
  cd apps/web && pnpm build && REVALIDATE_SECRET=<s> pnpm start --port 3200
  E2E_PORT=3200 FRONTEND_INTERNAL_URL=http://localhost:3200 FRONTEND_REVALIDATE_SECRET=<s> pnpm exec playwright test --workers=2
  ```
  Use two workers locally: `php artisan serve` handles one request at a time, and more parallel workers cause API timeouts. The `publication-consistency` project runs after the others.
- **Screenshots:** `DEV_ADMIN_PASSWORD=… node apps/web/scripts/capture-sprint5.mjs` (requires no CRM records; it creates the fixtures itself after the empty-dashboard shot).
- **Docker / Linux:** still unavailable here. See docs/deployment/LINUX_VALIDATION.md. Email: docs/deployment/EMAIL_DELIVERY_SES.md.

## Sprint 6

- `php artisan migrate` adds the Insights, SEO and marketing tables; `php artisan db:seed --class=InsightsEditorialSeeder` adds the ten topics, the unverified organisational author and the twelve article **drafts** (idempotent, never overwrites edits); `SeoLegacyRedirectSeeder` imports legacy redirects as inactive.
- `php artisan marketing:fixtures` / `--remove`: labelled marketing fixtures (nothing published or sent; analytics fixtures excluded from reports).
- Scheduler: `insights:publish-scheduled` (every minute) and `analytics:aggregate` (daily 00:20).
- New environment variables are listed in `apps/backend/.env.example` (marketing sending stays false).
- Production-build testing: `pnpm build && REVALIDATE_SECRET=x pnpm start --port 3200`, then `E2E_PORT=3200 FRONTEND_INTERNAL_URL=http://localhost:3200 FRONTEND_REVALIDATE_SECRET=x pnpm exec playwright test --workers=2`. Playwright starts with optional cookies refused (consent cookie in `storageState`); the consent specs clear it.
- `pnpm build` against the single-threaded `php artisan serve` can occasionally time out while prerendering (11 build workers, one PHP process); re-run the build. It fails closed, never caching an outage.
