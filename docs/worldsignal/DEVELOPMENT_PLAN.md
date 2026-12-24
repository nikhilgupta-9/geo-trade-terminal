# WorldSignal: Development plan

**Status:** proposal for review, 24 Dec 2026. Nothing will be implemented until Nike approves.

This covers items 9 and 10 of the initial task (phased roadmap; risks, unknowns and decisions) and the recommended first milestone.

## 1. Working method (every phase)

1. State the objective and the files to create or change.
2. Implement only that phase, on a branch, as small PRs.
3. Add tests (PHPUnit for backend: unit + integration against a real MySQL; Vitest for frontend; recorded HTTP fixtures for adapters, clearly labelled).
4. Run the tests and report the results in the PR.
5. Update the docs in `docs/`.
6. List remaining issues.
7. Wait for approval before the next major phase. Nothing is merged or deployed without Nike's yes.

Mock data lives only in `backend/database/fixtures/` and `backend/tests/fixtures/`, each file headed "DEVELOPMENT FIXTURE – NOT REAL DATA". Production seeders contain only reference data with a source.

Size labels: S (a few days of focused work), M (one to two weeks), L (more than two weeks). These are rough sizes, not promises.

## 2. Phased roadmap

| Phase | Objective | Main deliverables | Exit test | Size |
|---|---|---|---|---|
| **0. Foundation** | A deployable, secure skeleton on Hostinger | repo layout; `public/index.php` router; Request/Response; central error handler; env loader; PDO; CLI migrations; logger; `scheduler.php` with lock + time budget + checkpoint helper; rate limiter; security headers; PHPUnit + Vitest + GitHub Actions CI; deploy branch build; staging subdomain; React shell with Tailwind, routing, API client | CI green; staging serves `/api/v1/health` and the SPA shell; cron run logged in `ingestion_runs` with a no-op job; hPanel limits recorded (U1–U5) | M |
| **1. Accounts, workspaces, catalog, countries** | Users can sign up, create a company and define products with HS codes | auth (register, verify, login, reset), companies/members/roles, CSRF, company scope; country master + crosswalks seeded from provider reference lists; HS2017/HS2022 codes + correspondences; products + HS mappings with confirm step; PHPMailer email outbox job | cross-company access tests pass; a user maps a product to HS6 codes and sees parents/children | M |
| **2. Trade statistics + market opportunity v1** | Answer "which markets import my product, growing, from whom" with sources | Comtrade adapter + annual job (checkpointed, budgeted); validation rules; `market_metrics` + opportunity score v1 (without tariff/risk inputs); World Bank country context; Market Explorer page (table + Recharts trends + top suppliers + source/period panel); 3-market comparison (trade side); admin ingestion runs + validation issues screens | adapter tested against the real API from the server and against recorded fixtures; one real HS6 code end-to-end with numbers checked by hand against the Comtrade website | L |
| **3. Market access and tariffs** | Show the tariff and barriers an exporter faces | tariff adapter for the cleared source (D3); agreements; curated measures with admin UI; tariff input added to the score; comparison shows tariffs | rates checked by hand for 3 markets × 3 codes against the official source | M |
| **4. Geopolitical events + geographic exposure** | Show relevant developments and route exposure | GDELT adapter + jobs, clustering, claim status, admin review; chokepoints, ports, curated routes; MapLibre map with layers; exposure per market; risk input added to the score | events appear for a watched chokepoint within one cron cycle; no event shown as verified without review | L |
| **5. Reports + AI research assistant** | Shareable, source-backed reports and Q&A | report builder job with frozen snapshot, evidence list, assumptions and limitations; download through authorized endpoint; Gemini adapter with evidence packs, schema output, validator; assistant UI with the five sections | validator test suite (invented numbers and unknown ids are rejected); a 3-market report reviewed by hand | L |
| **6. Watchlists and alerts** | Notify users when something changes | watchlists, rules (new data, tariff change, measure, event at chokepoint), in-app alerts, email digests; WhatsApp Cloud API later | alert fired once (dedupe) for a staged change | M |
| **7. Admin data-quality dashboard (complete)** | Operate the data safely | source status, freshness per dataset, coverage gaps, AI usage/cost, user management | admin can see and act on every failed run | S–M |
| Later | Billing, WhatsApp, India import-duty layer from GTT, monthly Comtrade data, more sources | | | |

Admin visibility of ingestion starts in Phase 2, not at the end.

## 3. Recommended first milestone

**Milestone 1 = Phase 0 + a thin slice of Phase 1 and 2, on staging only:**

> "Sign in, add one product with a confirmed HS6 code, and see a Market Explorer table of the top importing countries for that code (latest 5 years from UN Comtrade), with growth, top suppliers, India's share where reported, and a sources-and-periods panel. Every number traceable to a stored raw payload; missing years shown as missing."

Why this first:
- It is the core commercial question ("which markets should I investigate?") and can be demonstrated to real exporters.
- Its data source (Comtrade Basic key) is free and its licence allows derived indicators in a paid product; it does not depend on the unresolved WTO permission.
- It proves every hard platform piece early: shared-hosting cron with checkpoints, provenance, validation, company isolation, CI and deploy.
- It avoids the two riskiest parts (AI and news) until the data foundation is trustworthy.

Out of scope for Milestone 1: tariffs, events, maps, reports, AI, alerts, billing.

Before Milestone 1 starts, Nike needs to: decide D1, D2, D7, D10, D12; get a free UN Comtrade Basic key; create the staging subdomain + MySQL database (or approve doing it); confirm SSH access in hPanel.

## 4. Risks

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | Data licences: WTO tariffs need permission for commercial use; Comtrade raw re-dissemination is capped | Can't show tariffs; legal exposure | Permission requests early (D3); show derived indicators; attribution everywhere; licence fields in `data_sources` |
| R2 | Shared hosting limits (execution time, memory, cron interval, CPU shared with ~28 sites on the same account) | Jobs time out; client sites slow down | Small batches, time budget, checkpoints, off-peak schedules, measured tuning; move WorldSignal to its own plan if needed |
| R3 | Trade data lag and gaps (annual data for many countries arrives one to two years late; some never report) | Users see old or partial data | Show period and coverage on every view; mirror estimates labelled; never fill gaps with zero |
| R4 | HS nomenclature changes (HS2017 → HS2022 → next edition) | Broken time series | Explicit nomenclature ids and correspondences; "approximate" labels |
| R5 | AI produces wrong or invented content | Trust and liability | Evidence packs, schema output, number/id validator, labels, logs |
| R6 | GDELT noise and unverified news | False alarms | Claim status, clustering, admin review, "reported" labels |
| R7 | Database growth on shared MySQL | Slow queries, quota | Scope limited to mapped HS codes; pruning raw payloads; indexes; monitor size |
| R8 | Placeholder/invented content already published on GTT (example.com sources) | Reputation; conflicts with WorldSignal's own rules | Unpublish or label before any marketing (D9) |
| R9 | Focus: WorldSignal (exporters, global) vs the confirmed 22 Dec plan (CHA duty alerts + risk layer, calls from 28 Dec) | Two half-built products | Nike chooses the primary product for the next weeks (D2) |
| R10 | Provider outages or API changes | Stale data | Adapters behind interfaces, circuit breaker, freshness labels, contract tests with recorded fixtures |
| R11 | Single developer, single hosting account | Bus factor, outages | Docs, CI, backups, staging |

## 5. Unknowns (to confirm)

| # | Unknown | How to resolve |
|---|---|---|
| U1 | PHP CLI `max_execution_time`, `memory_limit`, minimum cron interval on this Business plan | read in hPanel / `php -i` over SSH in Phase 0 |
| U2 | SSH and Composer availability | hPanel → Advanced → SSH |
| U3 | Whether a subdomain's document root can point to `public/` | hPanel subdomain settings |
| U4 | Outbound HTTPS from cron to provider hosts | first real job run in Phase 0/2 |
| U5 | Hostinger MySQL version and limits (JSON functions, generated columns, max DB size) | `SELECT VERSION()` + plan page |
| U6 | Comtrade Premium price | shop.un.org / subscriptions@un.org |
| U7 | WTO permission outcome; WITS TRAINS commercial terms | emails (D3) |
| U8 | GDELT rate limits, DOC API time window today | Phase 4 test |
| U9 | Target customer and price for WorldSignal (Indian SME exporters? export councils? CHAs?) | Nike + customer calls |
| U10 | Domain/brand availability for "WorldSignal" | Nike |

## 6. Decisions needing Nike's approval

| # | Decision | Recommendation |
|---|---|---|
| D1 | New repo `worldsignal` (+ new subdomain + new DB) or grow inside `geo-trade-terminal` | New repo; GTT stays live as the free India duty calculator |
| D2 | Primary product for the next 4–6 weeks: WorldSignal for exporters, or the CHA duty-alert plan from 22 Dec | Nike's call; building both at once is the main schedule risk |
| D3 | Tariff source route: ask WTO for commercial permission and/or confirm WITS TRAINS terms; or a paid source | Send both emails now; tariffs show official links only until cleared |
| D4 | Comtrade tier | Free Basic key for Milestone 1–2; Premium when paying users need more |
| D5 | Gemini paid tier before any customer data is sent | Yes, paid tier with a monthly budget cap |
| D6 | Map tiles provider for MapLibre | Decide in Phase 4 after checking terms |
| D7 | Frontend build in GitHub Actions → `deploy` branch that Hostinger pulls | Yes |
| D8 | Migrations from CLI over SSH (not on page load) | Yes |
| D9 | What to do with GTT's seeded reports that cite placeholder sources | Unpublish now; rebuild only from real sources |
| D10 | Session cookies (not JWT) for the SPA | Sessions |
| D11 | JavaScript (not TypeScript) for the frontend, per the spec | JavaScript |
| D12 | Domain/subdomain for WorldSignal and staging | Nike to choose |
| D13 | PDF generation approach for reports | Decide in Phase 5 (browser print first) |
