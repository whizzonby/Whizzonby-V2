# API Conventions

Base path: **`/api/v1`**. A breaking change means a new version prefix (`/api/v2`), with the old one kept until its consumers migrate. Specification: [OPENAPI.yaml](OPENAPI.yaml).

## Consumers

In Sprint 1 the only consumer is the Next.js server (server-to-server). Browsers don't call the API, so there is no CORS configuration.

## Envelopes

All responses are JSON. Every response carries a correlation ID in both `meta.request_id` and the `X-Request-Id` header.

**Success**
```json
{ "data": { "status": "ok" }, "meta": { "request_id": "7c6b…" } }
```

**Paginated** (convention for future list endpoints; query `?page=2&per_page=20`, `per_page` capped at 100)
```json
{
  "data": [ … ],
  "meta": { "request_id": "…", "pagination": { "current_page": 2, "per_page": 20, "total": 87, "last_page": 5 } },
  "links": { "first": "…", "prev": "…", "next": "…", "last": "…" }
}
```

**Error**
```json
{ "error": { "code": "validation_failed", "message": "The given data was invalid.", "details": { "email": ["…"] } }, "meta": { "request_id": "…" } }
```
`details` appears only for validation errors. Messages are generic. Stack traces, SQL and exception text are never returned; they are logged with the `request_id`.

## Status codes and error codes

| HTTP | `error.code` | When |
|---|---|---|
| 200 | | Success |
| 201 | | Created (future write endpoints) |
| 401 | `unauthenticated` | Authentication required |
| 403 | `forbidden` | Authenticated but not permitted |
| 404 | `not_found` | Unknown route or record |
| 405 | `method_not_allowed` | Wrong method |
| 422 | `validation_failed` | Validation failed (`details` per field) |
| 429 | `rate_limited` | Rate limit exceeded (`Retry-After` header) |
| 4xx | `http_error` | Other client errors |
| 500 | `server_error` | Unexpected error |
| 503 | | Health check `degraded` |

## Request correlation

Send `X-Request-Id` (8–64 characters of `[A-Za-z0-9-_.]`) to propagate an ID. Otherwise the API generates a UUID. The ID is attached to log context and to every audit record written during the request.

## Rate limiting

`throttle:public-api`: `RATE_LIMIT_PUBLIC_API` per minute per client IP (default 120). Behind a proxy, set `TRUSTED_PROXIES` correctly or every client will share the proxy's limit.

## Caching

Public site endpoints send `Cache-Control: public, max-age=60, stale-while-revalidate=300`. Server-side payloads are cached for 10 minutes and **invalidated immediately** on any change to their source data. The health endpoint is `no-store`.

## Validation and resources

Future write endpoints use Form Request classes for validation and API Resources for output. Controllers never return Eloquent models directly. Public read models (`PublicSettings`, `PublicNavigation`) apply the publication rules.

## Field naming

`snake_case` keys. Timestamps are ISO-8601 UTC (`2026-12-14T19:45:55Z`). Unpublished optional fields are **omitted**, not `null`.
