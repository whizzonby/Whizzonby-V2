# System Architecture

Status: **Sprint 1 foundation, as implemented.** Nothing in this document describes functionality that does not exist yet, unless it is explicitly labelled *future*.

## Overview

Whizzonby is a **modular monolith** with a separately structured frontend:

| Part | Technology | Responsibility |
|---|---|---|
| `apps/web` | Next.js 16 (App Router), React 19, TypeScript (strict), Tailwind CSS 4, shadcn/ui on Radix UI | Public website. Server-rendered and prerendered, with no direct browser→API calls. |
| `apps/backend` | Laravel 13 (PHP 8.3) | REST API (`/api/v1`), domain logic, persistence, queues and scheduler |
| `apps/backend` (Filament 5) | Filament admin panel at `/admin` | Internal administration only. Never used for the public site. |
| PostgreSQL | 17 (Docker/CI), 18 (author's local machine) | System of record |
| Redis | 7 | Cache, queues and rate limiting (Docker/production). Local Herd setups can use the database drivers. |
| S3-compatible storage | MinIO (dev), Amazon S3 (future production) | Private media and documents. The bucket is never public. |

```mermaid
flowchart LR
    subgraph Browser
      V[Visitor]
      A[Administrator]
    end

    subgraph Edge["Single origin (whizzonby.com) – Nginx / CloudFront (future)"]
      N[Reverse proxy]
    end

    subgraph Web["apps/web – Next.js"]
      RSC[Server Components<br/>'use cache' + cacheLife]
    end

    subgraph Backend["apps/backend – Laravel"]
      API["/api/v1<br/>public read-only"]
      ADM["/admin<br/>Filament + MFA"]
      Q[Queue worker]
      S[Scheduler]
    end

    PG[(PostgreSQL)]
    R[(Redis)]
    S3[(S3 / MinIO<br/>private)]

    V --> N --> RSC
    A --> N --> ADM
    RSC -- server-to-server<br/>API_INTERNAL_URL --> API
    API --> PG
    API --> R
    ADM --> PG
    ADM --> R
    Q --> PG
    S --> PG
    ADM -. future: signed URLs .-> S3
```

## Request flows

### Public page

```mermaid
sequenceDiagram
    participant B as Browser
    participant W as Next.js server
    participant L as Laravel API
    participant DB as PostgreSQL
    B->>W: GET /
    alt cached ('use cache', cacheLife "minutes")
      W-->>B: prerendered HTML
    else stale / first request
      W->>L: GET /api/v1/site/settings, /site/navigation (X-Request-Id)
      L->>L: AssignRequestId → throttle:public-api
      L->>DB: published + verified rows only (Laravel cache, 10 min, invalidated on write)
      L-->>W: { data, meta.request_id }
      W-->>B: HTML (security headers from next.config.ts)
    end
    Note over W,L: If the API is unreachable, the site renders with<br/>NO published settings or navigation (fail closed).
```

### Administrator sign-in

```mermaid
sequenceDiagram
    participant A as Administrator
    participant F as Filament (/admin)
    participant DB as PostgreSQL
    A->>F: email + password
    F->>F: rate limit (5/min), bcrypt verify
    alt invalid
      F->>DB: audit auth.failed (email hashed, never stored in clear)
      F-->>A: generic error
    else valid, account active, has a role
      alt MFA not set up
        F-->>A: forced to /admin/multi-factor-authentication/set-up
        A->>F: TOTP code + current password
        F->>DB: secret + recovery codes (encrypted); audit auth.mfa_enabled
      else MFA enabled
        F-->>A: challenge
        A->>F: TOTP or recovery code (rate limited)
      end
      F->>F: session regenerated
      F->>DB: audit auth.login; last_login_at
      F-->>A: dashboard (permission-filtered navigation)
    end
```

Every authenticated request then passes through `Authenticate`, then `EnsureAdminIsActive` (which signs out deactivated accounts mid-session), then policies and permissions.

## Key properties

- **Fail-closed publishing.** A company fact reaches the public site only if it is publishable in code (`SettingsRegistry`), verified, and marked public. Navigation links appear only for published pages and safe URLs. If the API is down, the site publishes *nothing* rather than guessing.
- **Server-side authorisation everywhere.** Filament hides UI, but policies, model `saving` guards and the post-save role checks enforce the rules even when a request is crafted by hand.
- **Same-origin by design.** Next.js fetches from Laravel server-to-server. In production, one Nginx origin serves both apps (see `infrastructure/nginx/whizzonby.conf`), so no CORS configuration exists or is needed.
- **Append-only audit trail.** See [DATABASE_ARCHITECTURE.md](DATABASE_ARCHITECTURE.md) and [../security/ACCESS_CONTROL.md](../security/ACCESS_CONTROL.md).

## Related

- [ARCHITECTURE_DECISIONS.md](ARCHITECTURE_DECISIONS.md): why each choice was made
- [MODULE_BOUNDARIES.md](MODULE_BOUNDARIES.md): modules now and later
- [../deployment/PRODUCTION_ARCHITECTURE.md](../deployment/PRODUCTION_ARCHITECTURE.md): future AWS topology
