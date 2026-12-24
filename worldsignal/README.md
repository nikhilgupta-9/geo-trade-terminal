# WorldSignal

Global Export & Geopolitical Intelligence: a SaaS for exporters, built for Hostinger Business shared hosting.

**Status: Phase 1 (project foundation).** This folder has the platform skeleton only: a PHP REST API with routing, PDO, environment loading, a standard JSON response format, logging and error handling, and a React + Vite + Tailwind frontend that talks to it. **No business modules yet** (no accounts, products, trade data, AI).

The architecture and the phased plan are in the planning documents (`docs/worldsignal/` on the planning branch, PR #6).

## Layout

```
worldsignal/
├── backend/            PHP 8.2+ API (no framework)
│   ├── bootstrap.php   autoloading
│   ├── routes/api.php  route table
│   ├── src/
│   │   ├── App.php, Bootstrap.php, Container.php
│   │   ├── Config/     Env (.env parser), Config (typed settings)
│   │   ├── Http/       Request, JsonResponse (the response envelope)
│   │   ├── Routing/    Router, Route ({param:regex} placeholders)
│   │   ├── Middleware/ request id, security headers, access log, error handling, JSON body
│   │   ├── Errors/     HttpException family, ErrorHandler
│   │   ├── Logging/    JSON-lines file logger with secret redaction
│   │   ├── Database/   PDO wrapper (prepared statements only)
│   │   └── Controllers/ HealthController, MetaController
│   └── tests/          PHPUnit: Unit/ and Integration/
├── frontend/           React 18 + Vite 6 + Tailwind 4 (JavaScript)
├── public/             the only web root: index.php front controller, .htaccess, built app in app/
├── deploy/             .htaccess for a whole-repo deploy into public_html
├── docs/               DEVELOPMENT.md, DEPLOYMENT.md
└── .env.example
```

This folder is self-contained: it can move to its own `worldsignal` repository later without code changes (only the CI workflow path changes).

While it lives inside `geo-trade-terminal`, `worldsignal/.htaccess` blocks all web access to it, because that repository auto-deploys to the live GTT site.

## Endpoints (Phase 1)

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/health` | `ok` or `unavailable` per check (database). 503 when degraded. No internals. |
| GET | `/api/v1/meta` | App name, version, API version, environment, server time. |

## Response format

```json
{ "success": true, "data": { }, "meta": { "request_id": "…" } }
{ "success": false, "error": { "code": "NOT_FOUND", "message": "…", "details": { } }, "meta": { "request_id": "…" } }
```

Every response carries `meta.request_id` and an `X-Request-Id` header; the same id is in the log line, so a user-reported error can be traced. Unexpected errors return a generic 500 message; the real exception is only in the private log.

## Quick start

See [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md). Tests:

```bash
cd backend && composer install && vendor/bin/phpunit
cd frontend && npm ci && npm test
```
