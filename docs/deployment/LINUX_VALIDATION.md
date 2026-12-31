# Reproducible Linux validation procedure

**Why:** Docker Desktop is not installed on the development machine, and WSL 2 is present but has **no Linux distribution** (checked 31 Dec 2026). The Compose environment (PostgreSQL, Redis, Mailpit, MinIO, queue worker, scheduler) has therefore **not been validated**. Redis, MinIO, Mailpit and containerised workers are **not verified**. Native development uses Herd PHP, native PostgreSQL 18, the `database` queue and the `log` mailer. Installing a distribution or Docker changes the owner's machine, so it is an owner action.

## Option A: on this machine (owner installs)

1. `wsl --install -d Ubuntu-24.04`, reboot, create a user.
2. Install Docker Engine inside Ubuntu (docs.docker.com/engine/install/ubuntu), or Docker Desktop with the WSL 2 backend.
3. Clone the repository **inside the Linux filesystem** (`~/whizzonby`, not `/mnt/e`, for file-watching and speed).

## Option B: a disposable Linux VM or CI runner (Ubuntu 24.04, 4 GB RAM)

Install Docker Engine and Git, then clone the repository.

## Validation steps (both options)

```bash
cp apps/backend/.env.example apps/backend/.env        # set APP_KEY via the next command
docker compose up -d --build
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate --seed
docker compose exec backend php artisan test           # full Pest suite inside the container
docker compose exec web pnpm test && docker compose exec web pnpm build
```

Then confirm, writing each result down:
- **Redis:** `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`. Submit an enquiry and see the job processed by the `queue` service (`docker compose logs queue`).
- **Mailpit:** the acknowledgement appears at http://localhost:8025.
- **MinIO:** upload a commercial document with `FILESYSTEM_DISK` set to the S3 disk, and check that the bucket is private (anonymous GET is denied).
- **Scheduler:** `docker compose logs scheduler` shows `procurement:reminders` and `crm:refresh --notify-only` running.
- **ClamAV (optional sidecar):** add `clamav/clamav` to Compose, set `FILE_SCANNER=clamd`, `CLAMD_ADDRESS=tcp://clamav:3310`, upload the EICAR test file: it must be rejected.
- Playwright: `pnpm exec playwright test` against the container web service.

Record the date, commit and outcome in the next sprint report. Until then, these components remain unverified.

## Sprint 6 status

Docker is still unavailable on this machine (no WSL distribution), so no container validation was possible this sprint. Add to the staging procedure: run `php artisan schedule:list` to confirm `insights:publish-scheduled` and `analytics:aggregate`; start ClamAV (`clamd`) and run `CLAMD_TEST_ADDRESS=tcp://127.0.0.1:3310 php artisan test --filter=ClamdProtocol` to verify real EICAR detection; confirm the SES webhook with the SNS test notification. None of these has been run.
