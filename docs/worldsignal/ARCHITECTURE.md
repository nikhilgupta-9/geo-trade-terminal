# WorldSignal: Architecture

**Status:** proposal for review, 24 Dec 2026. Nothing in this document has been built yet.
**Companion docs:** [DATABASE.md](DATABASE.md), [API.md](API.md), [DATA_SOURCES.md](DATA_SOURCES.md), [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md).

WorldSignal is a SaaS for exporters. It answers which markets to investigate for a product, where demand is growing, who already supplies those markets, what tariffs and barriers apply, which geopolitical developments and chokepoints create exposure, and how three candidate markets compare, always with sources, periods and limitations shown.

This document covers items 1, 2, 3, 6 and 8 of the initial task: repository assessment, folder structure, system architecture, Hostinger deployment and security.

---

## 1. Existing repository assessment

Repository inspected: `nikhilgupta-9/geo-trade-terminal` (Global Trade Terminal, "GTT"), `main` at `57c7e5a`, live at `tradeterminal.nikhilworks.com`.

### 1.1 Stack and conventions found

| Area | What exists |
|---|---|
| Backend | Plain PHP (README says 8.2+; the server runs 8.3.38), `declare(strict_types=1)`, PDO with real prepared statements (`ATTR_EMULATE_PREPARES=false`), no framework, no Composer. |
| Database | MySQL/InnoDB, utf8mb4. 5 SQL migrations in `sql/migrations/`, run automatically on every page load by `includes/migrate.php` (tracked in `schema_migrations`). |
| Frontend | Server-rendered PHP pages + vanilla JS (`assets/js/*`), plus a React 18 + Vite (JavaScript/JSX) calculator in `web/`, built into `app/` and committed. No Tailwind (CDN was removed), no Recharts, no maps. |
| API | Two styles: `ajax/*.php` (one file per endpoint) and `api/*.php` (JSON, `api/bootstrap.php`). Error shape `{error:{code,message}}`. |
| Auth | Session-based admin login (`includes/auth.php`), CSRF helper for admin POSTs. No customer accounts, no companies/workspaces. |
| Jobs | `jobs/import_cbic_tariff.php` (CLI, India customs tariff importer). `cron/` has only a README; no cron jobs are configured on the Hostinger account (checked 24 Dec 2026). |
| Tests | Plain-PHP runner `tests/run.sh` (duty calculator + tariff parser). No PHPUnit, no frontend tests, no CI. |
| Deploy | Git push to `main` → Hostinger Git deployment into `public_html` (flat: config/, includes/, sql/ sit inside the web root, protected by deny-all `.htaccess`). |
| AI | `GEMINI_API_KEY` / `GEMINI_MODEL` in config only. No Gemini code exists yet. |

### 1.2 What works today

- India customs landed-cost calculator (`includes/duty_calculator.php`, `api/calc.php`, `/app/`), with tests.
- Repeatable CBIC tariff importer with rate history and an import audit log (`tariff_imports`). **The real tariff data is not loaded yet** (CBIC was unreachable from the build environment).
- Admin review queue for AI/editorial reports.
- Asset cache-busting (`includes/asset.php`).

### 1.3 Issues that matter for WorldSignal

| # | Issue | Why it matters |
|---|---|---|
| A1 | **Seeded reports on the live site cite `example.com` sources** (migrations 0003 and 0004: Venezuela, Binance, Google antitrust, Red Sea, UP 2027 scenarios with probabilities, company "dossiers"). Several are marked `published`. | Directly conflicts with the WorldSignal rule "never invent geopolitical facts". These must not be carried into WorldSignal, and should be unpublished or clearly labelled on GTT. Needs Nike's decision (DEVELOPMENT_PLAN.md, D9). |
| A2 | Migrations run on every page load. | A slow or failed migration on a big table would take the whole site down mid-request. WorldSignal runs migrations from the CLI only. |
| A3 | Error responses include raw exception text (`ajax/*.php`, `ajax/health.php`), and the public health endpoint lists every table and migration. | Leaks internals. WorldSignal uses a central error handler with safe messages and a private health check. |
| A4 | Flat deploy: application code is inside `public_html`, protected only by `.htaccess`. | One missing `.htaccess` exposes code. WorldSignal keeps secrets and storage outside the web root and serves only `public/`. |
| A5 | No customer auth, no company isolation, no rate limiting. | Core SaaS requirements; must be designed in from the start. |
| A6 | HS data is India-specific (8-digit national lines, CBIC). | WorldSignal works internationally at HS 6-digit with explicit nomenclature versions (HS2017, HS2022). India 8-digit lines stay a separate, optional layer. |
| A7 | One Hostinger account (`u950539402`) hosts about 28 websites, most of them client sites. | Cron jobs, CPU and memory are shared with client sites. Ingestion must be small-batch and polite, or it can slow client websites. |
| A8 | Open PRs: #1 (old stage-1 foundation, stale) and #5 (report page fix, waiting). | Housekeeping before any restructuring. |

### 1.4 Reusable pieces

- Duty calculator and CBIC tariff parser/importer (as the "India import duty" layer, later).
- Migration runner idea (numbered SQL files + `schema_migrations`), moved to CLI.
- PDO connection discipline, decimal-string handling for money (`to_decimal_string`), `h()` escaping, CSRF helper, secure session cookie settings.
- React + Vite (JavaScript) convention → WorldSignal frontend stays JavaScript, as the spec requires when the repo does not use TypeScript.

### 1.5 Where should WorldSignal live? (decision D1)

| Option | Pros | Cons |
|---|---|---|
| **A. New repo `worldsignal`, new subdomain, new database (recommended)** | Clean webroot separation from day one; no risk to the live GTT site or its auto-migrations; no inherited placeholder content; clear product boundary. | Two codebases to maintain; shared pieces (HS tables, calculator) are copied or imported, not shared. |
| B. Grow inside `geo-trade-terminal` | One repo, one deploy; calculator already there. | Must restructure the flat layout while the site is live; auto-migrations hit production on every merge; GTT's India/CHA focus and WorldSignal's exporter focus blur together. |

Recommendation: **A**, keeping GTT live as the free India duty calculator. This document is written so that either option works; only the repo root changes.

---

## 2. Proposed folder structure

```
worldsignal/
├── backend/
│   ├── bin/                     # CLI entry points (never web-reachable)
│   │   ├── migrate.php          # apply / status / rollback-last
│   │   ├── seed.php             # reference data seeders (countries, HS, chokepoints)
│   │   ├── scheduler.php        # the ONE cron entry: runs due jobs within a time budget
│   │   └── job.php              # run one job by name (manual / debugging)
│   ├── config/
│   │   └── app.php              # reads env; no secrets in the repo
│   ├── database/
│   │   ├── migrations/          # 0001_xxx.sql, numbered, forward-only
│   │   ├── seeders/             # reference data with source notes
│   │   └── fixtures/            # DEV/TEST ONLY, clearly labelled mock data
│   ├── src/
│   │   ├── Core/                # Router, Request, Response, ErrorHandler, Db, Env,
│   │   │                        # Logger, Validator, Session, Csrf, RateLimiter, Clock, HttpClient
│   │   ├── Middleware/          # Auth, CompanyScope, Csrf, RateLimit, Json, RequestId, AdminOnly
│   │   ├── Modules/
│   │   │   ├── Auth/            # each module: *Controller, *Service, *Repository, *Validator, Models/
│   │   │   ├── Workspace/       # companies, members, roles
│   │   │   ├── Catalog/         # products, HS codes, HS mappings, correspondences
│   │   │   ├── Countries/
│   │   │   ├── Trade/           # trade statistics (read side)
│   │   │   ├── Markets/         # opportunity metrics, 3-market comparison
│   │   │   ├── Tariffs/         # tariffs, agreements, market-access measures
│   │   │   ├── Events/          # geopolitical events
│   │   │   ├── Exposure/        # ports, chokepoints, routes, exposure scoring
│   │   │   ├── Reports/
│   │   │   ├── Watchlists/      # watchlists, alert rules, alerts
│   │   │   ├── Assistant/       # evidence-bound AI assistant
│   │   │   └── Admin/           # data quality, ingestion runs, sources
│   │   ├── Integrations/        # one adapter per provider, behind interfaces
│   │   │   ├── Comtrade/
│   │   │   ├── Wto/
│   │   │   ├── WorldBank/
│   │   │   ├── Gdelt/
│   │   │   ├── Gemini/
│   │   │   └── Mail/            # PHPMailer wrapper
│   │   └── Jobs/                # ingestion + compute jobs (checkpointed)
│   ├── tests/
│   │   ├── Unit/
│   │   ├── Integration/         # real MySQL, recorded HTTP fixtures
│   │   └── fixtures/http/       # recorded provider responses, labelled
│   ├── composer.json            # runtime: phpmailer/phpmailer; dev: phpunit
│   └── phpunit.xml
├── frontend/
│   ├── src/
│   │   ├── app/                 # router, layout, auth guard
│   │   ├── pages/               # Dashboard, Products, MarketExplorer, Compare, Events, Exposure, Reports, Assistant, Admin
│   │   ├── features/            # feature folders (hooks + components)
│   │   ├── components/          # shared UI (SourceBadge, DataPeriod, EmptyState, ...)
│   │   ├── charts/              # Recharts wrappers
│   │   ├── maps/                # MapLibre wrappers
│   │   └── api/                 # fetch client, CSRF header, error mapping
│   ├── tests/                   # Vitest + Testing Library
│   ├── package.json
│   ├── vite.config.js
│   └── tailwind.config.js
├── public/                      # the ONLY web root
│   ├── index.php                # front controller for /api/*
│   ├── .htaccess                # /api → index.php, everything else → SPA index.html
│   └── app/                     # built frontend (produced by CI, not committed on main)
├── docs/                        # ARCHITECTURE, DATABASE, API, DATA_SOURCES, DEVELOPMENT_PLAN
├── .github/workflows/           # ci.yml (tests), deploy.yml (build → deploy branch)
├── .env.example                 # names only, no values
└── README.md
```

Outside the repository, on the server (created once, never in Git):

```
/home/<user>/worldsignal-private/
├── .env                 # secrets
├── storage/logs/        # app + ingestion logs
├── storage/raw/         # gzipped raw provider payloads
├── storage/reports/     # generated report files
├── storage/cache/
└── storage/sessions/    # PHP session files
```

---

## 3. System architecture

```mermaid
flowchart LR
  subgraph Browser
    SPA[React SPA\nTailwind, Recharts, MapLibre]
  end
  subgraph Hostinger["Hostinger Business (shared)"]
    HT[.htaccess] --> FC[public/index.php\nfront controller]
    FC --> MW[Middleware\nrequest id, JSON, rate limit,\nsession auth, CSRF, company scope]
    MW --> C[Controllers]
    C --> S[Services\nbusiness logic]
    S --> R[Repositories\nPDO prepared statements]
    R --> DB[(MySQL InnoDB)]
    S --> AD[Integration adapters]
    CRON[Hostinger cron\nevery 5 min] --> SCH[bin/scheduler.php\ntime budget, locks]
    SCH --> J[Jobs\ncheckpoint/resume]
    J --> AD
    J --> R
    AD --> FS[(private storage\nraw payloads, logs, reports)]
  end
  SPA -- HTTPS JSON /api/v1 --> HT
  AD --> CT[UN Comtrade]
  AD --> WTO[WTO / tariff source]
  AD --> WB[World Bank]
  AD --> GD[GDELT]
  AD --> GM[Gemini]
  AD --> SMTP[SMTP via PHPMailer]
```

### 3.1 Request path (interactive)

1. Apache/LiteSpeed serves `public/app/*` statically. Anything under `/api/` is rewritten to `public/index.php`.
2. The front controller loads env, registers the error handler, builds the router and runs the middleware chain.
3. Controllers only parse input, call a validator and one service method, and return a response object. No SQL and no business rules in controllers.
4. Services hold business logic and call repositories and (rarely, and with a timeout) integration adapters. **Interactive requests never call a slow external API for bulk data**; they read what jobs have already stored. The only interactive external calls are Gemini (assistant/report summaries, with a short timeout) and SMTP.
5. Repositories own SQL. Every repository method that touches company data takes a `CompanyContext` and adds `company_id = :company_id`; there is no method that reads tenant data without it.

### 3.2 Background path (cron)

- One cron entry, every 5 minutes: `php backend/bin/scheduler.php`.
- The scheduler takes a MySQL named lock (`GET_LOCK('ws_scheduler', 0)`); if another run still holds it, it exits. This prevents overlapping runs without a daemon.
- It reads due jobs from `job_schedules`, and runs them one after another until a **time budget** (default 45 s, configurable, kept below the host's limit) is used up.
- Each job processes **small batches** (for example one Comtrade request, or 50 GDELT articles), writes a **checkpoint** after each batch, and stops cleanly when the budget is near. The next run continues from the checkpoint.
- Each run writes an `ingestion_runs` row (counts in/inserted/updated/skipped/rejected, status, error summary). Errors are retried with backoff up to a limit, then parked for admin review.
- Provider rate limits are enforced per adapter with a token bucket stored in MySQL (`provider_rate_limits`), so several jobs cannot together exceed a provider's limit.

### 3.3 Module boundaries

| Module | Owns | Depends on |
|---|---|---|
| Auth, Workspace | users, companies, members, sessions | — |
| Catalog | products, HS codes, nomenclatures, correspondences, product↔HS mappings | Workspace |
| Countries | country master, crosswalk codes, groups | — |
| Trade | trade_flows (read), aggregates | Catalog, Countries |
| Markets | derived metrics, opportunity scores, 3-market comparison | Trade, Tariffs, Exposure, Events |
| Tariffs | tariff lines, agreements, market-access measures | Catalog, Countries |
| Events | geo_events, classification, review status | Countries, Exposure |
| Exposure | ports, chokepoints, routes, exposure calculation | Countries, Events |
| Reports | report requests, snapshots, rendered files | all read modules, Assistant |
| Watchlists | watchlists, alert rules, alerts, email outbox | Trade, Tariffs, Events |
| Assistant | evidence packs, AI runs, conversations | read modules, Gemini adapter |
| Admin | data sources, ingestion runs, validation issues | all |

Modules talk to each other through service interfaces, not through each other's tables.

### 3.4 Failure isolation

- Every adapter call is wrapped: timeouts (connect 5 s, total 20 s in jobs, 15 s interactive for Gemini), typed exceptions (`ProviderUnavailable`, `ProviderRateLimited`, `ProviderBadResponse`), and no adapter exception escapes a job or a request unhandled.
- A failing provider marks only its own job runs as failed and its data as stale; other modules keep serving the last good data with its retrieval date shown.
- A per-provider circuit breaker (`provider_status` table: open after N consecutive failures, half-open after a cool-down) stops hammering a provider that is down.

### 3.5 Consistent JSON responses

See [API.md](API.md). Every response has `success`, `data` or `error`, `meta`, and `request_id`. One `ErrorHandler` turns exceptions into safe messages; the full detail goes only to the private log with the same `request_id`.

---

## 6. Hostinger deployment architecture

### 6.1 Target layout

| Item | Plan |
|---|---|
| Domain | New subdomain, for example `app.<worldsignal-domain>` or `worldsignal.nikhilworks.com` (decision D12). Staging subdomain `staging-…` on the same plan. |
| Document root | Ideally the subdomain's document root points at the repo's `public/` folder. If Hostinger does not allow changing it (unknown U3), the repo deploys into `public_html` and a root `.htaccess` rewrites every request into `public/` and denies `backend/`, `docs/`, `frontend/`, dotfiles; secrets and storage still live outside `public_html`. |
| Code delivery | Hostinger GitHub auto-deployment (already used by GTT; its settings include a branch field) tracking a **`deploy` branch** (not `main`). GitHub Actions runs tests, builds the frontend (`vite build` → `public/app/`) and `composer install --no-dev` (→ `backend/vendor/`), and pushes the result to `deploy`. The server never needs Node or Composer. |
| Database | New MySQL database + user for WorldSignal (separate from GTT). Connect via `localhost` from PHP. |
| Secrets | `/home/<user>/worldsignal-private/.env`, path given by one constant in `public/index.php` / `bin/*`. Never in Git, never in `public_html`. |
| Migrations | Run by hand over SSH (SSH is enabled on the account): `php backend/bin/migrate.php`. Never on page load. |
| Cron | One entry, `*/5 * * * *  /usr/bin/php /home/<user>/…/backend/bin/scheduler.php` (exact PHP binary path and the minimum interval to be confirmed in hPanel, U1). |
| Logs | Private storage, rotated daily by a small job; admin UI shows recent ingestion errors only. |
| Backups | Hostinger's own daily backups plus a weekly `mysqldump` of reference + derived tables to private storage (job), kept 4 weeks. |

### 6.2 Shared-hosting constraints honoured

No PostgreSQL, Redis, Docker, queues, WebSockets or long-running processes. Instead:

| Need | Shared-hosting answer |
|---|---|
| Background work | cron + `scheduler.php` with time budget and checkpoints |
| Queue | `jobs`/`job_schedules` tables + named locks |
| Cache | MySQL `cache_entries` table (+ optional file cache in private storage) |
| Real-time updates | none needed; SPA refetches on focus / every few minutes |
| Rate limiting | MySQL counters per key and window |
| PDF reports | server-side HTML snapshot stored privately; PDF via the browser's print, or a pure-PHP PDF library later (decision in Phase 5) |
| Geo data | MySQL `DECIMAL(9,6)` lat/lon + small GeoJSON in JSON columns; spatial queries done in PHP (data volumes are small) |

### 6.3 What the Phase 0 audit found

Checked read-only on 24 Dec 2026 (details in [DEVELOPMENT_PLAN.md §2](DEVELOPMENT_PLAN.md#2-phase-0-audit-results-24-dec-2026)): PHP 8.3.38 on the web side, `max_execution_time` 300 s (plan max 360 s), `memory_limit` 512M (max 2048M), shell functions (`exec`, `proc_open`, …) disabled, `sodium` and `apcu` disabled, SSH enabled, GitHub auto-deployment with a configurable branch, 3 GB per database, and a database server that is very likely MariaDB. Still open: the DB version, the minimum cron interval, the CLI PHP binary path, whether the document root can be `public/`, and outbound HTTPS from cron to the provider hosts. Ingestion shares CPU with about 28 other sites on the same account, so batch sizes start small and are tuned from real run times.

---

## 8. Security plan

| Requirement | Design |
|---|---|
| Password hashing | `password_hash()` with `PASSWORD_BCRYPT` cost 12 (the `sodium` extension is disabled on this host; Argon2id is used only if `PASSWORD_ARGON2ID` turns out to be defined); `password_needs_rehash()` on login. Minimum length 10, breached-list check not in MVP. |
| Authentication | Same-origin SPA with **server-side PHP sessions** in an httpOnly, Secure, SameSite=Lax cookie; session id regenerated on login and privilege change; idle timeout 2 h, absolute 7 days; session files in private storage. No tokens in localStorage. (Decision D10.) |
| CSRF | Session-bound CSRF token returned by `GET /api/v1/auth/csrf`; SPA sends it as `X-CSRF-Token` on every non-GET request; middleware rejects mismatches with 419. |
| Email verification and reset | Single-use, hashed tokens with expiry (`user_tokens`); responses never reveal whether an email exists. |
| SQL | PDO prepared statements only (`ATTR_EMULATE_PREPARES=false`); identifiers (sort columns) only from allow-lists. |
| Input validation | Validator classes per endpoint (types, lengths, enums, HS code format, ISO codes); unknown fields rejected. |
| Authorization and tenant isolation | Every tenant table has `company_id`; `CompanyScope` middleware resolves the active company from the session (never from the request body) and checks membership + role (`owner`, `admin`, `member`, `viewer`); repositories require a `CompanyContext`; integration tests try cross-company access on every tenant endpoint. Platform admin is a separate flag with its own middleware. |
| Secrets | `.env` outside web root; adapters read keys from config; keys never sent to the frontend or logged; request URLs are logged with keys stripped. |
| Rate limiting | Per IP and per user, per route group: login 5/min/IP + 20/hour/account, assistant 20/hour/user, general API 120/min/user; provider-side buckets for outbound calls. |
| Safe errors | Generic message + `request_id` to the client; full trace only in the private log. `APP_DEBUG` off in production. |
| Private storage | Logs, raw payloads, generated reports and sessions outside `public_html`; reports downloaded through an authorized endpoint that streams the file after checking company ownership. |
| Transport and headers | HTTPS only (HSTS), `Content-Security-Policy` (self + map tile host), `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options: DENY`; CORS disabled (same origin). |
| AI | Prompts and keys server-side only; user text is passed as data inside a fixed template; output is validated against a JSON schema and against the evidence (see DATA_SOURCES.md §6). Customer data goes to Gemini only on the paid tier (decision D5). |
| Audit | `audit_logs` for logins, role changes, exports, report generation, admin data actions. |
| Dependencies | Runtime dependencies kept minimal (PHPMailer); `npm audit` and `composer audit` in CI. |
| Data protection | Minimal personal data (name, email, company); account deletion removes personal data and anonymises audit rows; privacy policy needed before public launch (India DPDP Act; not legal advice). |
