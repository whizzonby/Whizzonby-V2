# Production Architecture (planned, not provisioned)

> **Nothing in this document has been provisioned.** Sprint 1 created no AWS resources, changed no DNS, and did not touch the live whizzonby.com server. This is the target that the code is prepared for.

```mermaid
flowchart TB
  U((Users)) --> R53[Route 53<br/>whizzonby.com]
  R53 --> CF[CloudFront<br/>TLS (ACM) · caching · WAF]
  CF --> EC2

  subgraph EC2["EC2 (Ubuntu LTS) – single host initially"]
    NG[Nginx<br/>infrastructure/nginx/whizzonby.conf]
    NX[Next.js standalone<br/>node server.js :3000]
    FPM[PHP-FPM 8.3<br/>Laravel :9000]
    QW[queue:work<br/>systemd]
    SCH[schedule:run<br/>cron every minute]
    NG -->|/| NX
    NG -->|/admin /api /livewire| FPM
    NX -->|API_INTERNAL_URL=http://127.0.0.1| NG
  end

  FPM --> PG[(PostgreSQL 17<br/>RDS or self-managed)]
  FPM --> RD[(Redis<br/>ElastiCache or local)]
  FPM --> S3[(S3 – private bucket<br/>Block Public Access ON)]
  FPM --> SES[Amazon SES]
  EC2 --> CW[CloudWatch Logs + Alarms]
```

## Components

| Concern | Plan |
|---|---|
| TLS | ACM certificate on CloudFront; Let's Encrypt (certbot, auto-renew) on the origin if Nginx terminates TLS directly |
| Origin | One EC2 host running Nginx, Next.js (`output: "standalone"`) and PHP-FPM; images built from `infrastructure/docker/*/Dockerfile` `prod` targets, or deployed natively |
| Same origin | `/admin`, `/api`, `/livewire` and Filament assets go to Laravel; everything else to Next.js (no CORS) |
| Database | PostgreSQL 17; automated backups and point-in-time recovery; restore drill before go-live |
| Cache, queue and rate limits | Redis |
| Files | Private S3 bucket. Block Public Access enabled. Access only through short-lived pre-signed URLs issued after a policy check. Public website images are build-time assets served by Next.js and CloudFront. |
| Email | Amazon SES with SPF, DKIM and DMARC for the sending domain |
| Secrets | AWS SSM Parameter Store / Secrets Manager injected as environment variables; never in the repository or images (the prod image deletes `.env`) |
| Logs and monitoring | CloudWatch agent (Nginx, PHP-FPM, Laravel JSON logs carrying `request_id`); alarms on 5xx rate, `/api/v1/health` = 503, disk, CPU |
| Build flags | Web image built with `SITE_ENV=production`, so the showcase is excluded. `SITE_INDEXABLE=true` only once the content is approved for launch. |
| Laravel | `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` = CloudFront/LB ranges, `php artisan config:cache route:cache view:cache filament:optimize` |

## Cut-over (future)

1. Staging environment (noindex) mirroring production.
2. Content verified in the admin panel (company facts, legal pages reviewed).
3. Redirect map from [../design/INFORMATION_ARCHITECTURE.md](../design/INFORMATION_ARCHITECTURE.md) loaded.
4. DNS switch with a low TTL. The old server stays available read-only for rollback.

The CI workflows deliberately contain **no deployment job** in Sprint 1.
