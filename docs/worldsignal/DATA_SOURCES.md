# WorldSignal: External data sources and integration plan

**Status:** proposal for review, 24 Dec 2026. **No integration has been built or tested yet.** The build environment used to write this plan cannot reach the provider APIs (its network policy blocks `comtradeapi.un.org`, `api.wto.org`, `api.worldbank.org` and `api.gdeltproject.org`), so every "works" claim waits for Phase 2 tests run from the Hostinger server or a developer machine.

This covers item 7 of the initial task. Facts below were read on the providers' own pages on 24 Dec 2026 unless marked **unverified**.

## 1. Summary

| Source | Used for | Access | Commercial use | Status |
|---|---|---|---|---|
| UN Comtrade | trade flows (imports, exports, suppliers, growth) | free Basic key: 500 calls/day, up to 100,000 records per call; Premium: 5,000 calls/day, 250,000 records, 5 calls/s (price via shop.un.org) | allowed with limits: raw records may be shown in a paid product only if the database holds fewer than 100,000 original Comtrade records and not through a commercial API; derived indicators (growth, shares) count as transformed data; attribution "Source: UN Comtrade" | **core**, MVP |
| WTO Timeseries API / Tariff & Trade Data | MFN applied/bound and preferential tariffs | free API key from apiportal.wto.org; no rate limit stated | **non-commercial only** without permission; commercial use and redistribution need prior permission from the WTO Secretariat (idb@wto.org); bulk download not allowed without permission | **blocked for commercial use until permission** (decision D3) |
| WITS (World Bank/UNCTAD TRAINS) | alternative source for HS6 MFN and preferential tariffs | free, "unlimited" access to TRAINS; API with SDMX/URL queries, no key mentioned | TRAINS commercial terms **not stated** on the WITS terms page (unverified); Comtrade data via WITS is internal use only | candidate, terms to confirm |
| World Bank Indicators API | country context (GDP, population, income group, logistics indicators) | `https://api.worldbank.org/v2/`, no key needed | World Development Indicators licence: CC BY 4.0 | MVP, low risk |
| GDELT DOC 2.0 API | news monitoring for geopolitical events | `https://api.gdeltproject.org/api/v2/doc/doc`, no key; max 250 records per call; searches a rolling 3-month window | "unlimited and unrestricted use for any academic, commercial, or governmental use" with a citation and link to gdeltproject.org | Phase 4 |
| Gemini API | summarising evidence, HS suggestions | API key, server-side only | free tier: Google uses content to improve its products and humans may review it; paid tier: not used to improve products; users must be 18+; for EEA/UK/Switzerland users only paid services may be used | Phase 5; paid tier for customer data (decision D5) |
| PHPMailer + SMTP | alert and account emails | Hostinger mailbox SMTP or a transactional provider | n/a | Phase 1 |
| Meta WhatsApp Cloud API | alerts | later phase | per-message pricing by Meta | later |
| Curated reference data | chokepoints, typical routes, ports, trade measures | maintained by admins with a source URL per row | per source | Phase 4 |

Sources read: Comtrade subscription tiers (comtradewiki.azurewebsites.net/?p=78), Comtrade re-dissemination FAQ (comtradewiki.azurewebsites.net/?p=893), WTO API portal (apiportal.wto.org), WTO Tariff & Trade Data terms (ttd.wto.org/docs/Terms_of_Use_WTO_Tariff_and_Trade_Data.pdf), WITS terms and API intro (wits.worldbank.org), World Bank Indicators API (datahelpdesk.worldbank.org article 889392) and WDI dataset page (datacatalog.worldbank.org dataset 0037712), GDELT DOC 2.0 launch post (blog.gdeltproject.org) and About page (gdeltproject.org/about.html), Gemini pricing (aistudio.google.com/docs/pricing) and Gemini API Additional Terms (ai.google.dev terms archive, 7 Oct 2025 version; the current version should be re-read before launch).

## 2. UN Comtrade

### 2.1 What we take
Annual (and later monthly) merchandise trade by reporter, partner, flow (import/export/re-export), HS code, with value (primary, CIF, FOB where given), net weight, quantity and unit, plus estimation flags.

### 2.2 Adapter
- `Integrations/Comtrade/ComtradeClient` (HTTP, key header, timeouts) and `ComtradeMapper` (JSON → `TradeFlowRecord`, keeps NULLs, maps reporter/partner via the `comtrade` country crosswalk, maps `clCode` to nomenclature).
- Endpoint family as documented by UN Comtrade (`comtradeapi.un.org/data/v1/get/{type}/{freq}/{classification}` with the key in a request header) — **to be confirmed against the live docs in Phase 2**; the adapter keeps the path in config.
- Reference lists (reporters, partners, HS codes per classification, quantity units) are pulled from Comtrade's own reference files to seed the crosswalk, never typed by hand.

### 2.3 Job design (cron-safe)
- Job `comtrade_annual`: scope = HS6 codes mapped by any workspace (plus HS4 parents) × last 6 years, imports by all reporters from World and from the home country, plus the home country's exports by partner.
- One API call per batch; checkpoint key `comtrade:A:{cl}:{period}:{hs_batch}`; stop when the run budget is near.
- Daily call budget enforced from the subscription limit (Basic: 500/day), with a safety margin (use 400).
- Duplicate prevention: payload SHA-256 (`raw_payloads`) + the natural unique key on `trade_flows`; a changed value supersedes the old row instead of overwriting it.
- Retries: 3 with exponential backoff for 429/5xx; 4xx (bad params) goes to `validation_issues`, not retried.

### 2.4 Data integrity rules
- Nomenclature: request a fixed HS classification per job (HS2022 by default for recent years, HS2017 for older ones); never merge HS2017 and HS2022 rows unless through `hs_correspondences`, and label converted series "approximate" when the relation is not 1:1.
- Missing years stay missing; "no report" is different from "zero trade".
- Mirror data: when an importer has not reported, the UI may show the partner-reported (mirror) figure, labelled "mirror estimate", never silently.
- Validation rules at load: negative values, unknown country/HS codes, unit inconsistencies, implausible unit values (outliers vs the code's median), mirror gaps above 50%.

### 2.5 Licence compliance
Show derived indicators (totals, growth, shares, ranks) freely with attribution; show raw records only in limited tables; no bulk export of raw Comtrade rows; no public API re-serving raw rows. If WorldSignal grows past the small-database exemption, buy the appropriate Comtrade arrangement (decision D4).

## 3. Tariffs and market access (WTO / WITS / others)

The problem: an Indian exporter needs the **destination country's** applied MFN and preferential tariff for an HS6 code. The WTO source is the most authoritative public one, but its terms restrict commercial use without permission.

Options (decision D3):

| Option | Pros | Cons |
|---|---|---|
| A. Ask WTO for permission (idb@wto.org) and use the Timeseries API | authoritative, one API | wait time and outcome unknown |
| B. WITS TRAINS via the WITS API | free, HS6 MFN + preferential | commercial terms not stated; confirm in writing first |
| C. Official national tariff publications for the top 10–20 target markets | primary source | manual, many formats, slower |
| D. Paid aggregator (e.g. ITC Market Access Map or a commercial tariff API) | coverage, support | cost |

Recommendation: send the WTO permission request and the WITS terms question at the start of Phase 1 (Nike's emails, decision D3); build Phase 3 against whichever is cleared first. Until then the Tariffs module shows **links to the official source** and no numbers. Tariff rows always store year, regime, agreement, rate text as published and an `is_estimate_ave` flag; specific/compound duties are never converted silently.

Trade measures (anti-dumping, SPS/TBT, sanctions) are **curated** by an admin with a source URL and verification status; AI may suggest candidates from news but never writes a measure.

## 4. World Bank

- `Integrations/WorldBank/WdiClient`, no key. JSON format, paged. Indicators for country context (for example GDP, GDP growth, population, imports of goods and services, Logistics Performance Index where available). Exact indicator codes chosen in Phase 2 and stored in config with their definitions.
- Job `wdi_refresh` monthly; each value stored with indicator code, year, retrieved_at; latest-available year shown, never back-filled.
- Attribution: CC BY 4.0 (World Bank, World Development Indicators).

## 5. GDELT

- `Integrations/Gdelt/GdeltDocClient`, mode `artlist`, `format=json`, `maxrecords` ≤ 250, `timespan` short (e.g. 60–180 minutes) per run so each call is small.
- Saved queries per topic: chokepoints (each by name), sanctions/export controls, port strikes, shipping attacks, trade-policy changes for countries on any watchlist. Queries live in DB/config, versioned.
- Pipeline: fetch → dedupe by URL hash → store article metadata (title, URL, domain, source country, language, date, tone) → match countries and chokepoints by keyword/gazetteer → cluster similar titles → mark `claim_status = reported`. **Nothing from GDELT is shown as a verified fact.** Clusters reported by several independent outlets become `corroborated`; only an admin (or an official source link) makes something `verified`.
- Rate limits are not documented on the pages read (**unverified**); the adapter self-limits to one call every few seconds and backs off on errors or empty/HTML responses.
- Attribution: citation + link to gdeltproject.org on every events screen and report.

## 6. Gemini

### 6.1 Rules
- Backend only; key in `.env`; model name in config (current Flash models listed on the pricing page on 24 Dec 2026 include `gemini-3.8-flash`, `gemini-3.6-flash`, `gemini-3.5-flash-lite`, `gemini-2.5-flash-lite`; the GTT config still names `gemini-2.5-flash`, which should be re-checked).
- Paid tier for anything containing customer data (free-tier content may be used by Google to improve products and read by human reviewers).
- Price note from the pricing page: `gemini-3.6-flash` $0.75 input / $3.75 output per 1M tokens through 31 Dec 2026, rising to $1.50 / $7.50 from 1 Jan 2027; `gemini-3.5-flash-lite` $0.30 / $2.50. A per-company daily token budget is enforced in code.

### 6.2 Evidence-bound generation
1. The service builds an **evidence pack** from the database only: each item has an id (`mm:…` market metric, `tl:…` tariff line, `ev:…` event cluster, `wdi:…` indicator), the value, period, source and status.
2. Prompt template (versioned) says: use only the evidence; put each statement in one of `verified_facts` (only from items whose status is verified/official data), `reported_claims` (news items), `analysis`, `business_implications`, `unknowns`; cite evidence ids; never introduce numbers, tariffs, sanctions or events that are not in the pack; say "unknown" when evidence is missing.
3. Gemini is asked for JSON matching a schema.
4. **Validator** rejects or strips: unknown evidence ids, numbers that do not appear in the cited evidence (string/number match with tolerance for formatting), facts citing news items, empty sources. Rejections are logged in `ai_runs` and the user sees the evidence table without the AI text rather than unchecked text.
5. Every AI output shown in the UI carries an "AI summary of the evidence below" label.

## 7. Geography reference data

- **Chokepoints**: a small curated list (Hormuz, Bab el-Mandeb, Suez, Malacca, Panama, Bosporus/Turkish Straits, Gibraltar, Cape of Good Hope route, Taiwan Strait, …) with coordinates and a source URL per row.
- **Ports**: a public port dataset (for example the US NGA World Port Index, believed to be public domain — **unverified**, check licence before import) plus UN/LOCODE codes.
- **Typical routes**: curated India→destination sea routes with their chokepoints, always flagged `is_assumption = 1` and explained in the UI. Exposure = "your candidate markets are usually reached via X and Y; recent events at X: …". No route is presented as the exporter's actual shipping route.
- **Map tiles** for MapLibre: decision D6 (a hosted vector tile service with a free tier and key, a free no-key community service, or self-hosted PMTiles on Hostinger). Terms and attribution of the chosen provider to be checked.

## 8. Opportunity score (v1, transparent)

For one HS6 code and a candidate importing market, the score (0–100) combines, each normalised across markets for that code:

| Input | Weight (initial) | Source |
|---|---|---|
| Import size (latest complete year, USD) | 25% | Comtrade |
| Import growth (3-year CAGR) | 25% | Comtrade |
| Home-country current share (lower share + large market = headroom; very low share with zero history flagged) | 15% | Comtrade (reported or mirror, labelled) |
| Tariff faced by home country vs main competitors | 15% | tariff source (excluded until Phase 3; weight redistributed and shown) |
| Supplier concentration (HHI of top suppliers) | 10% | Comtrade |
| Recent risk events for the market and its typical route | 10% | GDELT clusters + curated routes (Phase 4) |

Rules: if an input is missing it is **excluded and listed**, not set to zero; if fewer than 3 inputs exist the score is NULL ("not enough data"). Weights and method version are shown next to every score. The score is a screening aid, not advice.

## 9. What is not verified yet

1. Live behaviour of all five APIs from Hostinger (outbound HTTPS from cron, latency, real response shapes).
2. Comtrade Premium prices; whether the Basic key is enough for the MVP scope (estimate: yes for a pilot of up to about 100 HS6 codes).
3. WTO permission outcome; WITS TRAINS commercial terms.
4. GDELT current rate limits and whether the DOC API still covers only 3 months.
5. Which Gemini model and tier is best for this workload, and the current Additional Terms version.
6. Port dataset licence and the map tile provider's terms.
7. The date the next HS edition (HS 2028) takes effect, and correspondence tables for it.
