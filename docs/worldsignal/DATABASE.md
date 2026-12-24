# WorldSignal: Database design

**Status:** proposal for review, 24 Dec 2026. No migration has been written.
**Engine:** MySQL (Hostinger), InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`, all timestamps stored in UTC (`DATETIME`), converted for display.

This covers item 4 of the initial task: ERD and table definitions.

## Ground rules

1. **Missing is NULL, never 0.** Every measured value (trade value, quantity, tariff rate) is nullable. A NULL means "not reported / not available", and the UI says so.
2. **Provenance on every imported row:** `data_source_id`, `raw_payload_id` (where the payload may be stored), `retrieved_at`, reporting period, and `validation_status`.
3. **HS nomenclature is explicit:** every HS code reference carries `nomenclature_id` (HS2012, HS2017, HS2022, …). Rows of different nomenclatures are only combined through `hs_correspondences`.
4. **Country identity is one internal id** with a crosswalk to ISO 3166 alpha-2/alpha-3, UN M49, the codes used by UN Comtrade, World Bank and WTO, and GDELT's FIPS codes. (UN Comtrade's own reporter code for India, for example, is not the ISO numeric code; the crosswalk is seeded from each provider's own reference list, not typed by hand.)
5. **Tenant data carries `company_id`** and is only read through company-scoped repositories.
6. **Money** in `DECIMAL(20,2)` with a currency column; rates in `DECIMAL(9,4)`; never `FLOAT`.
7. **Migrations are forward-only, numbered SQL files**, applied from the CLI.

## ERD (main entities)

```mermaid
erDiagram
  users ||--o{ company_members : has
  companies ||--o{ company_members : has
  companies ||--o{ products : owns
  products ||--o{ product_hs_mappings : maps
  hs_codes ||--o{ product_hs_mappings : mapped
  hs_nomenclatures ||--o{ hs_codes : defines
  hs_codes ||--o{ hs_correspondences : from_to
  countries ||--o{ country_codes : crosswalk
  countries ||--o{ country_group_members : in
  data_sources ||--o{ raw_payloads : produced
  data_sources ||--o{ ingestion_runs : ran
  raw_payloads ||--o{ trade_flows : parsed_into
  countries ||--o{ trade_flows : reporter_partner
  hs_codes ||--o{ trade_flows : product
  trade_flows ||..o{ market_metrics : derived
  market_metrics ||--o{ opportunity_scores : scored
  countries ||--o{ tariff_lines : importer
  trade_agreements ||--o{ tariff_lines : preferential
  countries ||--o{ market_access_measures : imposes
  raw_payloads ||--o{ geo_events : parsed_into
  geo_events ||--o{ geo_event_countries : involves
  geo_events ||--o{ geo_event_chokepoints : affects
  chokepoints ||--o{ route_chokepoints : on
  trade_routes ||--o{ route_chokepoints : via
  ports }o--|| countries : located_in
  companies ||--o{ reports : owns
  reports ||--o{ report_evidence : cites
  companies ||--o{ watchlists : owns
  watchlists ||--o{ watchlist_items : contains
  watchlists ||--o{ alert_rules : triggers
  alert_rules ||--o{ alerts : produced
  companies ||--o{ ai_runs : used
  validation_issues }o--|| data_sources : about
```

## Table definitions

Types are abbreviated: `PK` = `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY` (or `INT` for small reference tables), `ts` = `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`, `FK` = foreign key with the stated action.

### A. Identity and workspaces

**users**
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| email | VARCHAR(190) UNIQUE NOT NULL | lower-cased |
| name | VARCHAR(120) NOT NULL | |
| password_hash | VARCHAR(255) NOT NULL | |
| email_verified_at | DATETIME NULL | |
| is_platform_admin | TINYINT(1) NOT NULL DEFAULT 0 | |
| status | ENUM('active','disabled','deleted') NOT NULL DEFAULT 'active' | |
| last_login_at | DATETIME NULL | |
| created_at / updated_at | ts | |

**companies**: id PK, name VARCHAR(160), slug VARCHAR(80) UNIQUE, home_country_id INT FK→countries (default India), plan VARCHAR(30) DEFAULT 'trial', status ENUM('active','suspended'), created_at/updated_at.

**company_members**: id PK, company_id FK→companies CASCADE, user_id FK→users CASCADE, role ENUM('owner','admin','member','viewer'), invited_by FK→users NULL, created_at; UNIQUE(company_id, user_id).

**user_tokens**: id PK, user_id FK, purpose ENUM('verify_email','reset_password','invite'), token_hash CHAR(64) UNIQUE, expires_at, used_at NULL, created_at.

**audit_logs**: id PK, company_id NULL, user_id NULL, action VARCHAR(80), entity_type VARCHAR(60) NULL, entity_id BIGINT NULL, ip VARBINARY(16) NULL, meta JSON NULL, created_at; INDEX(company_id, created_at).

**rate_limits**: bucket_key VARCHAR(190) PK, window_start DATETIME, hits INT UNSIGNED. (Old windows deleted by a cleanup job.)

### B. Reference data

**countries**: id INT PK, name VARCHAR(120), iso2 CHAR(2) NULL UNIQUE, iso3 CHAR(3) NULL UNIQUE, m49 SMALLINT NULL, region VARCHAR(60) NULL, sub_region VARCHAR(60) NULL, income_group VARCHAR(40) NULL, is_aggregate TINYINT(1) (e.g. "World", "EU"), valid_from DATE NULL, valid_to DATE NULL (for historical entities), source_note VARCHAR(255).

**country_codes** (crosswalk): id PK, country_id FK, scheme ENUM('comtrade','worldbank','wto','gdelt_fips','unlocode','other'), code VARCHAR(12), UNIQUE(scheme, code).

**country_groups** / **country_group_members**: groups such as EU, GCC, ASEAN with valid_from/valid_to on membership and a source URL.

**hs_nomenclatures**: id INT PK, code VARCHAR(4) UNIQUE ('H4','H5','H6' as used by UN Comtrade), label VARCHAR(20) ('HS2012','HS2017','HS2022'), in_force_from DATE, in_force_to DATE NULL.

**hs_codes**: id PK, nomenclature_id FK, code VARCHAR(6) (2, 4 or 6 digits, no dots), level TINYINT (2/4/6), parent_id FK→hs_codes NULL, description VARCHAR(1000), source VARCHAR(40), UNIQUE(nomenclature_id, code).

**hs_correspondences**: id PK, from_nomenclature_id, from_code, to_nomenclature_id, to_code, relation ENUM('1:1','1:n','n:1','n:n'), source_ref VARCHAR(255), UNIQUE(from_nomenclature_id, from_code, to_nomenclature_id, to_code). Used to convert explicitly; `n:1`/`n:n` relations are shown to the user as "approximate".

**units**: code VARCHAR(10) PK (provider quantity unit code), label VARCHAR(60), source.

### C. Workspace product catalog

**products**: id PK, company_id FK CASCADE, name VARCHAR(160), description TEXT NULL, internal_ref VARCHAR(60) NULL, status ENUM('active','archived'), created_by FK→users, created_at/updated_at; INDEX(company_id, status).

**product_hs_mappings**: id PK, company_id, product_id FK CASCADE, hs_code_id FK, is_primary TINYINT(1), confidence ENUM('confirmed','suggested','uncertain'), suggested_by ENUM('user','search','ai') , note VARCHAR(500) NULL, confirmed_by FK→users NULL, confirmed_at NULL; UNIQUE(product_id, hs_code_id). An AI or search suggestion is never used for analysis until a user confirms it.

**national_tariff_lines** (optional, India 8-digit from the GTT importer): id PK, country_id, code VARCHAR(12), hs6_code_id FK→hs_codes, description, source, valid_from, valid_to.

### D. Provenance and ingestion

**data_sources**: id INT PK, code VARCHAR(30) UNIQUE ('comtrade','wto_timeseries','wits_trains','worldbank_wdi','gdelt_doc','curated','gemini'), name, homepage_url, licence_summary VARCHAR(500), attribution_text VARCHAR(255), commercial_use ENUM('allowed','restricted','permission_required','unknown'), notes TEXT.

**raw_payloads**: id PK, data_source_id FK, request_fingerprint CHAR(64) (hash of endpoint + params, key stripped), request_url_redacted VARCHAR(1000), request_params JSON, http_status SMALLINT, payload_sha256 CHAR(64), storage_path VARCHAR(255) NULL (gzipped file in private storage), payload_bytes INT, may_store TINYINT(1) (licence allows keeping it), retrieved_at DATETIME, ingestion_run_id FK NULL; INDEX(data_source_id, retrieved_at), UNIQUE(data_source_id, payload_sha256).

**job_schedules**: id PK, job_name VARCHAR(80) UNIQUE, cron_expr VARCHAR(40), enabled, priority TINYINT, max_seconds SMALLINT, last_started_at, last_finished_at, next_due_at.

**ingestion_runs**: id PK, job_name, data_source_id NULL, started_at, finished_at NULL, status ENUM('running','succeeded','partial','failed','skipped_locked'), batches INT, rows_in, rows_inserted, rows_updated, rows_unchanged, rows_rejected, error_summary VARCHAR(1000) NULL, meta JSON; INDEX(job_name, started_at).

**ingestion_checkpoints**: job_key VARCHAR(160) PK (job + scope, e.g. `comtrade:annual:H6:2023:reporter=842`), cursor JSON, attempts TINYINT, last_error VARCHAR(500) NULL, next_retry_at NULL, completed_at NULL, updated_at.

**provider_status**: data_source_id PK, state ENUM('closed','open','half_open'), consecutive_failures, opened_at NULL, last_success_at NULL.

**provider_rate_limits**: data_source_id + window key, tokens, refilled_at (outbound throttling shared by all jobs).

**validation_issues**: id PK, data_source_id, entity_type VARCHAR(40), entity_id BIGINT NULL, raw_payload_id NULL, rule_code VARCHAR(60) (e.g. `NEGATIVE_VALUE`, `UNKNOWN_COUNTRY_CODE`, `HS_NOMENCLATURE_MISMATCH`, `MIRROR_GAP_OVER_50PCT`), severity ENUM('info','warning','error'), message VARCHAR(500), status ENUM('open','accepted','fixed','ignored'), resolved_by NULL, created_at; INDEX(status, severity).

### E. Trade statistics

**trade_flows** (largest table; scope is limited on purpose, see DATA_SOURCES.md §2.4)
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| data_source_id | INT NOT NULL | |
| raw_payload_id | BIGINT NULL | |
| freq | ENUM('A','M') | annual / monthly |
| period | INT UNSIGNED | YYYY or YYYYMM |
| reporter_country_id | INT NOT NULL | who reported |
| partner_country_id | INT NOT NULL | "World" is a country row with is_aggregate=1 |
| flow | ENUM('M','X','RM','RX') | import, export, re-import, re-export |
| nomenclature_id | INT NOT NULL | |
| hs_code_id | BIGINT NOT NULL | 2/4/6-digit |
| customs_code / mot_code | VARCHAR(10) NULL | kept as reported (totals rows marked as such) |
| primary_value_usd | DECIMAL(20,2) NULL | NULL = not reported |
| cif_value_usd / fob_value_usd | DECIMAL(20,2) NULL | |
| net_weight_kg | DECIMAL(20,3) NULL | |
| qty | DECIMAL(20,3) NULL | |
| qty_unit_code | VARCHAR(10) NULL | FK→units |
| is_estimated_qty / is_estimated_weight | TINYINT(1) NULL | provider flags kept |
| validation_status | ENUM('unvalidated','valid','warning','rejected') | |
| retrieved_at | DATETIME NOT NULL | |
| superseded_at | DATETIME NULL | provider revised the figure |

A generated column `is_current TINYINT AS (IF(superseded_at IS NULL, 1, NULL))` plus UNIQUE(data_source_id, freq, period, reporter_country_id, partner_country_id, flow, nomenclature_id, hs_code_id, customs_code, mot_code, is_current) allows exactly one current row per key (MySQL unique indexes allow many NULLs), so revisions keep their history. `customs_code`/`mot_code` use the provider's "total" code rather than NULL so the key stays strict. INDEX(hs_code_id, flow, period, reporter_country_id).

### F. Market analytics (derived, recomputable)

**market_metrics**: id PK, hs_code_id, nomenclature_id, importer_country_id, year SMALLINT, import_value_usd DECIMAL NULL, import_growth_1y / cagr_3y / cagr_5y DECIMAL(9,4) NULL, world_import_rank SMALLINT NULL, home_country_exports_usd NULL (e.g. India→importer, mirror or reported, labelled), home_country_share DECIMAL(9,4) NULL, top_suppliers JSON (ranked list with values and shares), mirror_gap_pct NULL, data_coverage JSON (which years were reported), method_version VARCHAR(20), inputs_hash CHAR(64), computed_at; UNIQUE(hs_code_id, importer_country_id, year, method_version).

**opportunity_scores**: id PK, hs_code_id, importer_country_id, home_country_id, year, method_version, score DECIMAL(5,2) NULL (NULL when inputs are insufficient), components JSON (each input, its value, weight, normalisation and source period), missing_inputs JSON, computed_at. Weights live in code + `method_version`, documented in DATA_SOURCES.md.

### G. Market access

**trade_agreements**: id PK, code VARCHAR(40) UNIQUE, name, type ENUM('FTA','CEPA','PTA','CU','GSP','other'), in_force_from DATE NULL, source_url, notes.

**trade_agreement_members**: agreement_id, country_id, joined_on, left_on.

**tariff_lines**
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| data_source_id, raw_payload_id | | |
| importer_country_id | INT | the market applying the duty |
| beneficiary_country_id | INT NULL | NULL for MFN; set for preferential |
| agreement_id | INT NULL | |
| regime | ENUM('mfn_applied','mfn_bound','preferential') | |
| nomenclature_id, hs_code_id | | HS6 (national lines optional later) |
| year | SMALLINT | tariff year as published |
| ad_valorem_pct | DECIMAL(9,4) NULL | NULL when not ad valorem or not reported |
| rate_text | VARCHAR(255) NULL | specific/compound duty as published |
| rate_type | ENUM('ad_valorem','specific','compound','mixed','free','unknown') | |
| is_estimate_ave | TINYINT(1) | ad-valorem equivalent estimated by the source |
| validation_status, retrieved_at | | |

UNIQUE(data_source_id, importer_country_id, beneficiary_country_id, regime, agreement_id, nomenclature_id, hs_code_id, year).

**market_access_measures** (curated, never AI-generated): id PK, importer_country_id, affected_country_id NULL, hs_code_id NULL (NULL = all goods), measure_type ENUM('anti_dumping','countervailing','safeguard','sps','tbt','quota','licensing','sanction','embargo','other'), title, description TEXT, source_url VARCHAR(1000) NOT NULL, source_published_on DATE NULL, valid_from NULL, valid_to NULL, verification ENUM('verified','reported','unverified'), verified_by NULL, verified_at NULL.

### H. Geopolitics and geography

**geo_events**: id PK, data_source_id, raw_payload_id NULL, external_id_hash CHAR(64) UNIQUE (URL hash for GDELT), url VARCHAR(1000), title VARCHAR(500), domain VARCHAR(190), source_country_id NULL, language VARCHAR(10), published_at DATETIME NULL, first_seen_at, tone DECIMAL(6,2) NULL, themes JSON NULL, event_type ENUM('conflict','sanction','trade_policy','shipping_disruption','port_disruption','political','natural_disaster','other') NULL, claim_status ENUM('reported','corroborated','verified','disputed') NOT NULL DEFAULT 'reported', cluster_id BIGINT NULL (same story, several outlets), relevance_score DECIMAL(5,2) NULL, reviewed_by NULL, reviewed_at NULL; INDEX(published_at), INDEX(event_type, published_at).

**geo_event_clusters**: id PK, headline, first_seen_at, last_seen_at, article_count, countries JSON, claim_status, summary_ai_run_id NULL.

**geo_event_countries**: event_id, country_id, role ENUM('mentioned','location','actor'); PK(event_id, country_id, role).

**geo_event_chokepoints**: event_id, chokepoint_id, matched_by ENUM('keyword','geo','manual'); PK(event_id, chokepoint_id).

**ports**: id PK, unlocode CHAR(5) NULL UNIQUE, name, country_id, lat DECIMAL(9,6), lon DECIMAL(9,6), port_size VARCHAR(20) NULL, source VARCHAR(60), source_ref VARCHAR(255).

**chokepoints**: id PK, name (e.g. Strait of Hormuz, Bab el-Mandeb, Suez Canal, Strait of Malacca, Panama Canal, Bosporus), lat, lon, geometry JSON NULL (GeoJSON), description, source_url NOT NULL.

**trade_routes**: id PK, origin_country_id, destination_country_id, mode ENUM('sea','air','land'), description, is_assumption TINYINT(1) NOT NULL DEFAULT 1, source_url NULL, notes. **route_chokepoints**: route_id, chokepoint_id, sequence. Routes are curated assumptions ("typical sea route India→Rotterdam via Bab el-Mandeb and Suez") and are always labelled as such.

### I. Reports, watchlists, alerts

**reports**: id PK, company_id, created_by, type ENUM('market_brief','three_market_comparison','risk_brief'), title, params JSON (product, HS codes, countries, years), status ENUM('queued','building','ready','failed'), snapshot JSON (all figures used, frozen at build time), limitations JSON, ai_run_id NULL, file_path VARCHAR(255) NULL (private), built_at NULL, created_at; INDEX(company_id, created_at).

**report_evidence**: report_id, evidence_type ENUM('trade_flow_agg','market_metric','tariff_line','measure','geo_event','wdi_indicator'), evidence_ref VARCHAR(120), data_source_id, period_label VARCHAR(40), retrieved_at; every number in a report traces to one of these rows.

**watchlists**: id PK, company_id, name, created_by, created_at.
**watchlist_items**: id PK, watchlist_id, item_type ENUM('product','hs_code','country','chokepoint'), item_id BIGINT; UNIQUE(watchlist_id, item_type, item_id).
**alert_rules**: id PK, company_id, watchlist_id, rule_type ENUM('new_trade_data','tariff_change','new_measure','event_mention','chokepoint_event'), params JSON, channel ENUM('in_app','email','whatsapp'), enabled, created_by.
**alerts**: id PK, company_id, alert_rule_id, dedupe_key CHAR(64), title, body TEXT, evidence JSON, status ENUM('unread','read','dismissed'), created_at; UNIQUE(alert_rule_id, dedupe_key).
**email_outbox**: id PK, company_id NULL, to_email, subject, body_html, body_text, status ENUM('queued','sent','failed'), attempts, last_error, sent_at, created_at (sent by a job via PHPMailer, a few per run).

### J. AI

**ai_runs**: id PK, company_id NULL, user_id NULL, feature ENUM('assistant','report_summary','event_cluster_summary','hs_suggestion'), model VARCHAR(60), prompt_template VARCHAR(60), prompt_version VARCHAR(20), evidence_refs JSON, input_tokens INT NULL, output_tokens INT NULL, cost_usd DECIMAL(10,6) NULL, latency_ms INT, status ENUM('ok','rejected_validation','provider_error','timeout'), validation_notes JSON NULL, output JSON NULL, created_at; INDEX(company_id, created_at).

**ai_conversations** / **ai_messages**: company-scoped chat history; each assistant message links to its `ai_run_id`.

### K. Platform

**schema_migrations** (migration, applied_at), **cache_entries** (cache_key PK, value MEDIUMTEXT, expires_at), **settings** (key, value JSON), **feature_flags** (key, enabled, company_id NULL).

## Size and retention

- Trade data is the only large set. Scope is limited to the HS6 codes that workspaces actually map (plus their HS4 parents), partner = World + home country + top partners, last 6 years annual. Estimate per mapped HS6: about 200 importers × 6 years × a few partner rows ≈ 5–10k rows; 1,000 mapped HS6 codes ≈ 5–10 million rows worst case. That is workable on MySQL with the indexes above but is the main thing to watch on shared hosting (inode and disk quota, query time). Raw payloads are stored gzipped and pruned after 180 days unless a report references them.
- GDELT events: only articles that match trade/shipping/sanctions queries are stored; keep 18 months.
