# WorldSignal: Development plan

**Status:** proposal for review, updated 24 Dec 2026 to follow Nike's 10-phase roadmap (Phase 0 to Phase 9). Nothing will be implemented until Nike approves each phase.

This covers items 9 and 10 of the initial task (phased roadmap; risks, unknowns and decisions), the Phase 0 audit results and the recommended next step.

## 1. Working method (every phase)

1. State the objective and the files to create or change.
2. Implement only that phase, on a branch, as small PRs.
3. Add tests (PHPUnit for backend: unit + integration against a real MySQL/MariaDB; Vitest for frontend; recorded HTTP fixtures for adapters, clearly labelled).
4. Run the tests and report the results in the PR.
5. Update the docs in `docs/`.
6. List remaining issues.
7. Wait for approval before the next phase. Nothing is merged or deployed without Nike's yes.

Mock data lives only in `backend/database/fixtures/` and `backend/tests/fixtures/`, each file headed "DEVELOPMENT FIXTURE – NOT REAL DATA". Production seeders contain only reference data with a source.

Size labels: S (a few days of focused work), M (one to two weeks), L (more than two weeks). Rough sizes, not promises.

## 2. Phase 0 audit results (24 Dec 2026)

Read-only checks of the Hostinger account through the Hostinger connector, plus the repository review in [ARCHITECTURE.md §1](ARCHITECTURE.md#1-existing-repository-assessment). Nothing was changed on the server.

### 2.1 PHP (website `tradeterminal.nikhilworks.com`)

| Item | Found | Meaning for WorldSignal |
|---|---|---|
| PHP version (web) | **8.3.38**; 7.3 to 8.5 selectable | Target PHP 8.3 (spec says 8.2+). Code stays 8.2-compatible. |
| `max_execution_time` | default 300 s, plan maximum 360 s | Cron jobs can run longer than first assumed; keep a 45–120 s budget anyway so runs stay polite to the ~28 other sites on the account. |
| `memory_limit` | default 512M, maximum 2048M | Enough for batch JSON parsing; stream large payloads anyway. |
| `disable_functions` | `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `symlink`, `link`, … | No shelling out from PHP (no `pdftotext`, no `wkhtmltopdf`). PDF generation must be pure PHP (Phase 7). |
| Enabled extensions | `pdo` + `nd_pdo_mysql`, `mysqlnd`, `curl`, `openssl`, `mbstring`, `intl`, `bcmath`, `gmp`, `json`, `dom`, `xmlreader`/`xmlwriter`, `zip`, `zlib`, `gd`, `imagick`, `fileinfo`, `sqlite3`, `soap`, `sockets`, `opcache`, `igbinary`, `msgpack`, `timezonedb` | Everything the design needs is there: PDO MySQL, cURL for adapters, bcmath for money, intl for formatting, zlib for gzipped raw payloads, gd/imagick for charts in PDFs. |
| Disabled extensions | `sodium`, `apcu`, `memcache`, `pgsql`, `mongodb`, `swoole` (Redis not offered) | No in-memory cache: use the MySQL cache table (already planned). `sodium` is off: use `password_hash()` with bcrypt by default; Argon2id only if `PASSWORD_ARGON2ID` is defined on the server (check in Phase 2). |
| `session.cookie_httponly`, `cookie_secure`, `samesite` | Off / Off / None by default | Set them in code (`session_set_cookie_params`), as planned. |
| `expose_php` | On | Turn off for the WorldSignal site in Phase 9 hardening (changes a hosting setting, so it needs Nike's yes). |
| `allow_url_fopen` | On | Adapters use cURL anyway. |

### 2.2 Database

| Item | Found |
|---|---|
| Existing GTT database | `u950539402_geo_trade_db`, 2 MB used, **3,072 MB maximum per database** |
| Privileges | full DDL/DML, triggers, events, routines, and `DELETE HISTORY` |
| Engine / version | **Not shown by the connector.** The `DELETE HISTORY` privilege exists only in MariaDB, so the server is very likely **MariaDB**, not Oracle MySQL. Exact version to read with `SELECT VERSION()` at the start of Phase 1. |

MariaDB affects the design in small ways: `JSON` is an alias for `LONGTEXT` with a `JSON_VALID` check (fine, the design never relies on native JSON indexing); generated columns and unique indexes with NULLs work as planned; window functions need MariaDB 10.2+ (to confirm). The 3 GB per-database cap is the real limit for trade data (see DATABASE.md "Size and retention"): budget about 1.5 GB for `trade_flows` and prune raw payloads.

### 2.3 Access and deployment

| Item | Found |
|---|---|
| SSH | **Enabled** on account `u950539402` |
| Git deployment | GTT uses Hostinger's **GitHub auto-deployment**: repo `nikhilgupta-9/geo-trade-terminal`, branch `main`, target = document root. The settings have both a `branch` and a `source_directory` field. |
| Composer | Hostinger's Git deployment runs `composer install` when the repository root has a `composer.json` (connector documentation). |
| Cron jobs | None configured on the account. Minimum interval not visible through the connector (check in hPanel). |
| Account sharing | ~28 websites on this one hosting account (most are client sites). |

### 2.4 Deployment strategy (proposed, pending Nike's yes)

**Frontend:** React + Vite + Tailwind source in `frontend/`. GitHub Actions runs tests and `vite build`, and writes the output to `public/app/`. The server never runs Node.

**Backend:** PHP 8.3, plain PHP with a small router, PDO, PSR-4 autoload. Runtime dependencies (PHPMailer, later a pure-PHP PDF library) installed by `composer install --no-dev` **in GitHub Actions**, so the deploy is reproducible and does not depend on the server's Composer.

**Delivery:** GitHub Actions pushes the built result (code + `public/app/` + `backend/vendor/`) to a **`deploy` branch** with no `composer.json` at its root. Hostinger's GitHub auto-deployment for the new WorldSignal subdomain tracks `deploy` (the branch field confirmed in 2.3). Merging to `main` therefore never deploys unbuilt code, and production can be pinned to a known `deploy` commit.

**Web root:** Hostinger deploys into the subdomain's `public_html`. A root `.htaccess` sends `/api/*` to `public/index.php`, serves `public/app/` for everything else, and denies `backend/`, `docs/` and dotfiles. `.env` and `storage/` live outside `public_html` in `/home/u950539402/worldsignal-private/`. (Whether `source_directory` can deploy only `public/` is to be tested; the plan does not depend on it.)

**Migrations:** run over SSH with `php backend/bin/migrate.php` (SSH is on). Never on page load.

**Cron:** one entry every 5 minutes (or the hPanel minimum) running `backend/bin/scheduler.php` with the PHP 8.3 CLI binary (the server's PHP lives under `/opt/alt/php83/`; the exact CLI path is confirmed when the cron entry is created).

**Environments:** a staging subdomain + its own database from Phase 1; production only in Phase 9.

## 3. Roadmap (Nike's phases)

Each phase ends with its deliverable demonstrated on staging and Nike's approval.

| Phase | Scope | Deliverable | Notes from the architecture | Size |
|---|---|---|---|---|
| **0. Existing environment audit** | Hostinger PHP/MySQL versions and extensions; repo and folder structure; frontend/backend deployment strategy; architecture and development documents | Architecture approved, no application features | Done in this PR except the DB engine version, the cron minimum interval and the `PASSWORD_ARGON2ID` check, which need SSH or hPanel and move to the start of Phase 1 | S |
| **1. Project foundation** | React + Vite + Tailwind; PHP API router and PDO; environment config; standard API response format; error handling and logging | React frontend talks to the PHP API | Also: repo layout, CI (tests + build), `deploy` branch, staging subdomain + DB, CLI migration runner, `scheduler.php` skeleton with lock + time budget, security headers, `/api/v1/health` | M |
| **2. Database and authentication** | migrations and seed data; register/login/logout; password hashing; secure sessions; company workspace and roles; protected API middleware | A user can securely create and access a workspace | CSRF tokens, rate limits on auth, email verification + reset via PHPMailer outbox, cross-company access tests | M |
| **3. Product and HS code module** | product CRUD; HS master data; HS versions and hierarchy; product-to-HS mapping; country master | Exporter can create a product profile | HS2017 + HS2022 with correspondences; country crosswalk seeded from provider reference lists; mapping needs user confirmation | M |
| **4. Trade data integration** | UN Comtrade adapter; validation and normalisation; quota management; caching and MySQL upsert; ingestion logs and retries | Real, source-attributed trade statistics in the dashboard | Raw payload storage, checkpoints, NULL-not-zero, nomenclature kept per row; first real API test from the server | L |
| **5. Market Opportunity Explorer** | import demand and growth; major suppliers; market size and competition; country comparison; charts and tables | Exporter can investigate destination markets | Recharts; opportunity score v1 without tariff and risk inputs (shown as excluded); World Bank context | M |
| **6. Market access and geopolitical intelligence** | tariff integration; agreements and restriction records; GDELT discovery; official-source verification workflow; event classification and impact review | Market barriers and country events visible with evidence | Tariffs need the licence route cleared first (D3); measures curated with source URL; events start as "reported" | L |
| **7. Geographic exposure and reports** | country map and layers; ports and chokepoints; three-market comparison report; citations and confidence labels; PDF generation | Complete export intelligence report | MapLibre + tile provider (D6); curated routes labelled as assumptions; pure-PHP PDF (shell is disabled) | L |
| **8. AI, alerts and admin** | Gemini summaries from verified data; PHPMailer notifications; optional WhatsApp; watchlists and preferences; admin data review and ingestion monitoring | Users can monitor selected products and markets | Evidence packs + output validator; Gemini paid tier (D5) | L |
| **9. Production deployment and pilot** | security audit; backup and restore test; production deploy; real exporter testing; fixes and performance | MVP ready for 3–5 pilot exporters | `expose_php` off, final headers, DPDP privacy notice | M |

### 3.1 Where this differs from the first draft of this plan

| Topic | First draft (earlier today) | Now, following Nike's roadmap | Recommendation |
|---|---|---|---|
| First milestone | Foundation + thin slices of auth, catalog and Comtrade bundled together | Separate Phases 1, 2, 3 and 4, each approved on its own | Follow Nike's phases: smaller approvals, same end point. |
| Admin ingestion screens | Started together with the Comtrade work | Admin monitoring in Phase 8 | Keep a **minimal** read-only ingestion log page in Phase 4, because checking that real trade numbers loaded correctly needs it. The full admin dashboard stays in Phase 8. |
| Tariffs | Own phase right after trade data | Together with GDELT in Phase 6 | Fine. Send the WTO/WITS licence emails now so Phase 6 is not blocked. |
| Geographic exposure | Together with events | Together with reports in Phase 7 | Fine. |
| AI | Together with reports | After reports, in Phase 8 | Better: reports are built from data first, AI summaries are added on top. |
| Staging | From the first phase | Production deploy in Phase 9 | Same: staging from Phase 1, production only in Phase 9. |

## 4. Recommended next step

**Approve Phase 0 and start Phase 1 (Project foundation) on staging.**

Phase 1 objective: a React + Vite + Tailwind app on a staging subdomain that calls `GET /api/v1/health` and one sample endpoint on the PHP router and shows the standard JSON response, with central error handling, logging to private storage, CLI migrations and CI. No product features, no external data.

Files Phase 1 would create (in a new repo, if D1 is approved): `public/index.php` front controller, `backend/src/Core/*`, `backend/bin/migrate.php`, `backend/bin/scheduler.php`, `backend/tests/*`, `frontend/*` (Vite, Tailwind, API client, layout), `.github/workflows/ci.yml` and `deploy.yml`, `.env.example`, `.htaccess`, `docs/*`.

What Phase 1 needs from Nike before it starts:
1. D1: new `worldsignal` repo (recommended) or a folder inside `geo-trade-terminal`.
2. D12: the staging subdomain name, and a yes for creating that subdomain and its database on the Hostinger account.
3. D2: confirmation that WorldSignal goes ahead of the CHA duty-alert plan for now.

Not needed until later: UN Comtrade key (Phase 4), tariff licence emails (before Phase 6), map tiles (Phase 7), Gemini paid tier (Phase 8).

## 5. Risks

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | Data licences: WTO tariffs need permission for commercial use; Comtrade raw re-dissemination is capped | Can't show tariffs; legal exposure | Permission requests early (D3); show derived indicators; attribution; licence fields in `data_sources` |
| R2 | Shared hosting: CPU shared with ~28 sites; 3 GB per database | Jobs slow client sites; trade table outgrows the DB | Small batches, time budget, off-peak schedules; scope trade data to mapped HS codes; prune raw payloads; move WorldSignal to its own plan if it grows |
| R3 | Trade data lag and gaps | Old or partial data | Period and coverage on every view; mirror estimates labelled; never fill gaps with zero |
| R4 | HS nomenclature changes | Broken time series | Explicit nomenclature ids and correspondences; "approximate" labels |
| R5 | AI invents content | Trust and liability | Evidence packs, schema output, number/id validator, labels, logs |
| R6 | GDELT noise and unverified news | False alarms | Claim status, clustering, verification workflow |
| R7 | Database engine is probably MariaDB, version unknown | Small SQL differences | Confirm the version first in Phase 1; run CI tests on the same engine |
| R8 | Placeholder content published on GTT (example.com sources) | Reputation | Unpublish or label (D9) |
| R9 | Focus: WorldSignal vs the 22 Dec CHA plan | Two half-built products | Nike chooses (D2) |
| R10 | Provider outages or API changes | Stale data | Adapters behind interfaces, circuit breaker, freshness labels, contract tests |
| R11 | Single developer, single hosting account | Outages | Docs, CI, backups, staging |

## 6. Unknowns (to confirm)

| # | Unknown | Status / how to resolve |
|---|---|---|
| U1 | PHP limits | **Resolved:** 300 s default (360 max), 512M default (2048M max), shell functions disabled |
| U1b | Minimum cron interval; PHP CLI binary path and version | hPanel cron page, start of Phase 1 |
| U2 | SSH and Composer | **Resolved:** SSH on; Hostinger Git deploy can run Composer, but the plan builds `vendor/` in CI |
| U3 | Whether the subdomain document root can be `public/`, or `source_directory` deploys only `public/` | Test on staging in Phase 1; the plan works either way |
| U4 | Outbound HTTPS from cron to provider hosts | First real run, Phase 4 |
| U5 | DB engine and version | **Partly resolved:** very likely MariaDB (privilege list); `SELECT VERSION()` in Phase 1 |
| U6 | Comtrade Premium price | shop.un.org, before scaling |
| U7 | WTO permission; WITS TRAINS commercial terms | Emails (D3) |
| U8 | GDELT rate limits and time window | Phase 6 test |
| U9 | Target customer and price | Nike + exporter calls |
| U10 | Domain/brand availability for "WorldSignal" | Nike |

## 7. Decisions needing Nike's approval

| # | Decision | Recommendation | Needed by |
|---|---|---|---|
| D1 | New repo `worldsignal` (+ new subdomain + DB) or inside `geo-trade-terminal` | New repo; GTT stays live | Phase 1 |
| D2 | WorldSignal ahead of the 22 Dec CHA duty-alert plan? | Nike's call | Phase 1 |
| D3 | Tariff source route (WTO permission, WITS terms, or paid) | Send both emails now | Phase 6 |
| D4 | Comtrade tier | Free Basic key first | Phase 4 |
| D5 | Gemini paid tier before customer data | Yes, with a budget cap | Phase 8 |
| D6 | Map tiles provider | Decide after checking terms | Phase 7 |
| D7 | Build in GitHub Actions → `deploy` branch | Yes | Phase 1 |
| D8 | Migrations over SSH, never on page load | Yes | Phase 1 |
| D9 | GTT's placeholder reports | Unpublish now | Any time |
| D10 | Session cookies (not JWT) | Sessions | Phase 2 |
| D11 | JavaScript frontend (no TypeScript) | JavaScript | Phase 1 |
| D12 | Staging and production subdomain/domain; creating them on Hostinger | Nike to choose | Phase 1 |
| D13 | PDF library (pure PHP, since shell is disabled) | Decide in Phase 7 | Phase 7 |
