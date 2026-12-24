# WorldSignal: API design

**Status:** proposal for review, 24 Dec 2026. No endpoint exists yet.

This covers item 5 of the initial task: API module design. Base path: `/api/v1`. JSON only. Same origin as the SPA.

## 1. Conventions

### 1.1 Response envelope

Success:

```json
{
  "success": true,
  "data": { },
  "meta": {
    "request_id": "01JF...",
    "pagination": { "page": 1, "per_page": 25, "total": 312 },
    "sources": [
      { "source": "UN Comtrade", "period": "2019-2024 annual", "retrieved_at": "2026-12-20T03:10:00Z", "attribution": "Source: UN Comtrade" }
    ],
    "freshness": { "stale": false, "as_of": "2026-12-20T03:10:00Z" }
  }
}
```

Error:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Some fields are invalid.",
    "details": { "hs_code": ["Must be 6 digits for HS2022."] }
  },
  "meta": { "request_id": "01JF..." }
}
```

Every data endpoint fills `meta.sources` so the UI can always show where a number came from and for which period.

### 1.2 Error codes and status

| HTTP | code | When |
|---|---|---|
| 400 | BAD_REQUEST | malformed JSON |
| 401 | UNAUTHENTICATED | no session |
| 403 | FORBIDDEN | wrong role / not a member of this company |
| 404 | NOT_FOUND | also used for another company's resource (no existence leak) |
| 409 | CONFLICT | duplicate, state conflict |
| 419 | CSRF_MISMATCH | missing/invalid `X-CSRF-Token` |
| 422 | VALIDATION_ERROR | field errors in `details` |
| 429 | RATE_LIMITED | with `Retry-After` |
| 503 | DATA_UNAVAILABLE / PROVIDER_UNAVAILABLE | data not ingested yet or AI provider down |
| 500 | INTERNAL_ERROR | generic message + request_id only |

### 1.3 Other rules

- Pagination: `?page=&per_page=` (max 100). Sorting only on allow-listed fields: `?sort=-import_value`.
- Dates ISO 8601 UTC. Money as strings with currency (`"value_usd": "1234567.00"`), never floats; `null` when not reported.
- HS codes always come with their nomenclature: `{"code":"090111","nomenclature":"HS2022"}`.
- Countries are returned as `{ "id": 76, "iso3": "IND", "name": "India" }`.
- Write requests need the session cookie and `X-CSRF-Token`.
- Company context comes from the session (`active_company_id`), switched with `POST /me/active-company`. It is never taken from a request body or query.

## 2. Middleware chain

`RequestId → SecurityHeaders → JsonBody → RateLimit → Session → Auth (if required) → Csrf (non-GET) → CompanyScope (tenant routes) → Role (where needed) → Controller`

## 3. Modules and endpoints

Legend: 🔓 public, 👤 signed in, 🏢 company member (role in brackets), 🛠 platform admin.

### Auth and account
| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | /auth/csrf | 🔓 | issue CSRF token |
| POST | /auth/register | 🔓 | create user + first company (rate limited) |
| POST | /auth/login | 🔓 | session login |
| POST | /auth/logout | 👤 | |
| POST | /auth/verify-email | 🔓 | token from email |
| POST | /auth/forgot-password, /auth/reset-password | 🔓 | always 200 on forgot |
| GET | /me | 👤 | profile, memberships, active company |
| POST | /me/active-company | 👤 | switch company (must be a member) |

### Workspace
| GET/PATCH | /company | 🏢 (admin to edit) | company profile, home country |
| GET | /company/members | 🏢 | |
| POST | /company/invitations | 🏢 admin | invite by email |
| PATCH/DELETE | /company/members/{id} | 🏢 owner/admin | role change, remove |

### Catalog (products and HS)
| GET/POST | /products | 🏢 | list/create |
| GET/PATCH/DELETE | /products/{id} | 🏢 | |
| GET/POST | /products/{id}/hs-mappings | 🏢 | list/add mapping |
| PATCH/DELETE | /products/{id}/hs-mappings/{mid} | 🏢 | confirm, set primary, remove |
| GET | /hs/search?q=&nomenclature= | 👤 | code or text search |
| GET | /hs/{nomenclature}/{code} | 👤 | detail, parents, children |
| GET | /hs/correspondences?from=HS2017&code=… | 👤 | explicit conversions with relation type |
| POST | /hs/suggest | 🏢 | AI/search suggestions from a product description; returns `suggested` mappings only |

### Countries
| GET | /countries | 👤 | list with groups |
| GET | /countries/{iso3} | 👤 | profile: World Bank indicators with year + source |

### Trade statistics
| GET | /trade/flows?hs=&reporter=&partner=&flow=&years= | 👤 | aggregated rows with provenance (limited volume to respect the Comtrade licence) |
| GET | /trade/coverage?hs=&years= | 👤 | which reporters reported which years (for "missing" display) |

### Markets
| GET | /markets/opportunities?product_id=&year= | 🏢 | ranked importing markets with score, components and missing inputs |
| GET | /markets/{iso3}?hs= | 👤 | market detail: imports trend, growth, top suppliers, home-country share, mirror gap |
| GET | /markets/compare?hs=&countries=AAA,BBB,CCC | 👤 | 3-market side-by-side (exactly 2–3 countries) |

### Tariffs and market access
| GET | /tariffs?importer=&hs=&beneficiary= | 👤 | MFN + preferential lines with year and source |
| GET | /agreements, /agreements/{code} | 👤 | |
| GET | /measures?importer=&hs= | 👤 | curated measures with verification status |
| POST | /admin/measures (and PATCH) | 🛠 | curate measures (source URL required) |

### Geopolitical events
| GET | /events?country=&chokepoint=&type=&since= | 👤 | clustered events, each with claim_status and sources |
| GET | /events/{id} | 👤 | articles in the cluster, matched countries/chokepoints |
| PATCH | /admin/events/{id} | 🛠 | set claim status, type, relevance |

### Geographic exposure
| GET | /exposure?product_id=&markets= | 🏢 | for each market: assumed routes, chokepoints, recent events per chokepoint, with "assumption" labels |
| GET | /geo/chokepoints, /geo/ports?country= | 👤 | map layers (GeoJSON FeatureCollection in `data`) |

### Reports
| GET/POST | /reports | 🏢 | list / request a report (built by a job) |
| GET | /reports/{id} | 🏢 | status, snapshot, evidence, limitations |
| GET | /reports/{id}/download | 🏢 | streams the private file after an ownership check |

### Watchlists and alerts
| GET/POST | /watchlists | 🏢 | |
| GET/PATCH/DELETE | /watchlists/{id} | 🏢 | |
| POST/DELETE | /watchlists/{id}/items | 🏢 | |
| GET/POST | /watchlists/{id}/rules | 🏢 | |
| GET | /alerts?status= | 🏢 | |
| PATCH | /alerts/{id} | 🏢 | read / dismiss |

### AI research assistant
| POST | /assistant/ask | 🏢 | body: question + optional scope (product, countries, years). Server builds the evidence pack, calls Gemini, validates, returns structured answer (below). Rate limited. |
| GET | /assistant/conversations, /assistant/conversations/{id} | 🏢 | history |

Answer shape (always these sections, some may be empty):

```json
{
  "verified_facts":        [{ "text": "...", "evidence": ["mm:090111:USA:2024"] }],
  "reported_claims":       [{ "text": "...", "evidence": ["ev:8812"], "status": "reported" }],
  "analysis":              [{ "text": "...", "based_on": ["mm:...", "tl:..."] }],
  "business_implications": [{ "text": "..." }],
  "unknowns":              [{ "text": "No 2025 data reported by ..." }],
  "sources":               [{ "ref": "mm:090111:USA:2024", "source": "UN Comtrade", "period": "2024" }],
  "model": "…", "ai_run_id": 1234
}
```

### Admin and data quality (🛠)
| GET | /admin/sources | sources, licence notes, provider status |
| GET | /admin/ingestion/runs?job=&status= | run history with counts |
| GET | /admin/ingestion/checkpoints | where each job is |
| POST | /admin/ingestion/jobs/{name}/run-now | marks a job due (the cron run executes it; nothing heavy in the request) |
| GET/PATCH | /admin/validation-issues | review queue |
| GET | /admin/ai-runs | AI usage, cost, rejected outputs |
| GET | /admin/health | private health (DB, last runs, queue lag) |

### Public
| GET | /health | 🔓 | `{"status":"ok"}` only, no internals |

## 4. Rate limits (initial)

| Group | Limit |
|---|---|
| /auth/login | 5/min per IP, 20/hour per account |
| /auth/register, /auth/forgot-password | 5/hour per IP |
| /assistant/ask, /hs/suggest | 20/hour per user, 200/day per company |
| /reports (POST) | 10/day per company |
| everything else | 120/min per user |
