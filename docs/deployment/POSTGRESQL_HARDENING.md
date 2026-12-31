# Local PostgreSQL Hardening Procedure (owner action)

> **Sprint 5 re-inspection (31 Dec 2026, read-only):** the hardening has been applied by the owner. `pg_hba.conf` now uses `scram-sha-256` for every local, IPv4-loopback, IPv6-loopback and replication entry (no `trust`), and `listen_addresses = 'localhost'`. The platform connects with its own `whizzonby` role and password. No settings were changed by the development work. Remaining owner actions: (1) confirm the other applications on this server (`fraud_db`, `hrms`, `queue_db` …) still connect; (2) keep `trust` out of any future edits; (3) production uses a managed or dedicated PostgreSQL with TLS, least-privilege roles and no superuser for the application (see "Production" below). Local `trust` is never acceptable for production. Creating extensions such as `pg_trgm` on this shared server also needs owner approval.


**Status: prepared, NOT applied.** Sprint 3 §3.2. Changing machine-wide PostgreSQL settings needs your authorisation and administrator rights, and could interrupt other applications on this machine. Nothing below has been run.

## Current state (read-only inspection, 16 Dec 2026)

| Item | Finding | Risk |
|---|---|---|
| Service | `postgresql-x64-18`, automatic start, data directory `C:\Program Files\PostgreSQL\18\data` | — |
| `listen_addresses` | `'*'` (all interfaces), port 5432 | Reachable from the network if the firewall rule changes. Windows Firewall currently blocks inbound 5432. |
| `pg_hba.conf` | `trust` for every local and loopback connection, including replication | **Any local process can connect as any role, including `postgres` (superuser), without a password.** |
| `password_encryption` | `scram-sha-256` (good: new passwords are stored as SCRAM) | — |
| Login roles | `postgres` (superuser), `queue_user`, `whizzonby` | Under `trust`, nobody knows whether `postgres` and `queue_user` have working passwords. |
| Databases | `whizzonby`, `whizzonby_test` **and other projects'**: `fraud_db`, `hrms`, `test_hrms`, `queue_db`, `queue_dev` | **Other applications depend on this server.** Switching to password authentication will break any of them that connect without a password. |

## Procedure

Run in an **elevated** PowerShell. Allow about 15 minutes. Do it when the other applications (HRMS, queue, fraud detection) can be briefly unavailable.

### 1. Back up configuration (and data, if wanted)
```powershell
$d = "C:\Program Files\PostgreSQL\18\data"
$stamp = Get-Date -Format "yyyyMMdd-HHmm"
Copy-Item "$d\pg_hba.conf"       "$d\pg_hba.conf.bak-$stamp"
Copy-Item "$d\postgresql.conf"   "$d\postgresql.conf.bak-$stamp"
# Optional full logical backup of every database:
& "C:\Program Files\PostgreSQL\18\bin\pg_dumpall.exe" -U postgres -h 127.0.0.1 -f "$env:USERPROFILE\pg-backup-$stamp.sql"
```

### 2. Make every login role password-ready (while `trust` is still on)
Set a strong, unique password for each role. Keep the passwords in your password manager, never in a repository.
```powershell
& "C:\Program Files\PostgreSQL\18\bin\psql.exe" -U postgres -h 127.0.0.1
```
```sql
\password postgres
\password queue_user
\password whizzonby
-- Confirm: every login role now has a SCRAM verifier.
SELECT rolname, left(rolpassword, 13) AS scheme FROM pg_authid WHERE rolcanlogin;  -- expect SCRAM-SHA-256
```

### 3. Update application credentials (before switching)
- **Whizzonby:** `apps/backend/.env` → `DB_PASSWORD=<new whizzonby password>` (the file is git-ignored). Check with `php artisan migrate:status`.
- **Other projects** (HRMS, queue, fraud detection): update their database passwords in their own configuration. If you don't know where they connect from, do **not** continue past this step.

### 4. Restrict listening and require SCRAM
In `postgresql.conf`:
```
listen_addresses = 'localhost'
```
In `pg_hba.conf`, replace every `trust` with `scram-sha-256`:
```
local   all             all                                     scram-sha-256
host    all             all             127.0.0.1/32            scram-sha-256
host    all             all             ::1/128                 scram-sha-256
local   replication     all                                     scram-sha-256
host    replication     all             127.0.0.1/32            scram-sha-256
host    replication     all             ::1/128                 scram-sha-256
```

### 5. Restart the service
```powershell
Restart-Service postgresql-x64-18
```

### 6. Verify
```powershell
# Must FAIL without a password:
& "C:\Program Files\PostgreSQL\18\bin\psql.exe" -U postgres -h 127.0.0.1 -w -c "select 1"
# Must SUCCEED with the password (prompted):
& "C:\Program Files\PostgreSQL\18\bin\psql.exe" -U whizzonby -h 127.0.0.1 -d whizzonby -c "select 1"
# Listening only on loopback:
Get-NetTCPConnection -LocalPort 5432 -State Listen | Select-Object LocalAddress   # expect 127.0.0.1 / ::1 only
```
Then run the Whizzonby tests (`vendor/bin/pest`) and open each other application once.

### 7. Rollback (if anything breaks)
```powershell
$d = "C:\Program Files\PostgreSQL\18\data"
Copy-Item "$d\pg_hba.conf.bak-<stamp>"     "$d\pg_hba.conf" -Force
Copy-Item "$d\postgresql.conf.bak-<stamp>" "$d\postgresql.conf" -Force
Restart-Service postgresql-x64-18
```
Passwords set in step 2 stay in place; that is harmless under `trust`.

## Production

Production uses managed PostgreSQL (see `PRODUCTION_ARCHITECTURE.md`): private networking only, TLS, SCRAM, a least-privilege application role and no superuser access from the application.
