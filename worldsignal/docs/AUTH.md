# Authentication, sessions and company isolation (Phase 2)

## Data model

| Table | Purpose |
|---|---|
| `users` | one row per person; email unique (stored lower-case); `password_hash`; `status` active/disabled |
| `companies` | a company workspace; unique `slug`; `status` active/suspended |
| `company_users` | membership of a user in a company with one role: `owner`, `admin`, `member`, `viewer` |
| `user_sessions` | one row per sign-in; stores only `SHA-256(token)`, the session's CSRF token, active company, timestamps |
| `rate_limits` | fixed-window counters for login and sign-up attempts |
| `audit_logs` | security events: sign-up, login success/failure/limit, logout, company switch, member added/changed/removed, rename |

Migrations: `backend/database/migrations/0001_create_identity_tables.sql`, `0002_create_sessions_rate_limits_audit.sql`, applied with `php backend/bin/migrate.php` (CLI only).

## Passwords

- `password_hash()` with **Argon2id** when the PHP build supports it, otherwise **bcrypt cost 12** (Hostinger has `sodium` disabled, so bcrypt may be what runs there). `password_verify()` accepts both; old hashes are upgraded on the next successful login.
- Policy: at least 10 characters, at most 72 bytes (bcrypt's limit), not a very common password, not the email.
- Passwords never reach logs, the audit log or any API response.

## Sign-in and sessions

- `POST /api/v1/auth/login` checks the password; an unknown email runs a dummy hash check so both cases take similar time and return the same `401 INVALID_CREDENTIALS` message.
- **Rate limits:** 5 failed attempts per email + IP per 15 minutes, 30 per IP per 15 minutes; when hit, even the right password gets `429` until the window ends. A successful login resets the email + IP counter. Sign-up: 5 per IP per hour.
- Every sign-in creates a **new** random 256-bit token (no session fixation). The cookie `ws_session` is `HttpOnly`, `SameSite=Lax`, `Path=/`, and `Secure` on staging/production (the app refuses to start there without it).
- Only `SHA-256(token)` is stored, so a database copy does not contain usable sessions.
- A session ends after `SESSION_IDLE_MINUTES` (default 120) without use, `SESSION_ABSOLUTE_HOURS` (default 168 = 7 days) after sign-in, on logout, on "log out everywhere", or when the user is disabled.

## Request protection

| Layer | Rule |
|---|---|
| `OriginCheckMiddleware` | On POST/PUT/PATCH/DELETE, a browser's `Origin` (or `Referer`) must be `APP_URL`; blocks login CSRF and cross-site posts (`403 ORIGIN_NOT_ALLOWED`). |
| `RequireAuthMiddleware` | Valid, unexpired session of an active user, else `401`. |
| `CsrfMiddleware` | Signed-in state-changing requests need `X-CSRF-Token` equal to the session's token, else `419`. |
| `CompanyScopeMiddleware` | Active company comes from the **session**, never from the request. Membership and company status are re-checked on every request, so removing someone or suspending a company works at once. |
| `RequireRoleMiddleware` | Minimum role for a route (e.g. admin for member management). |
| `WorkspaceService` | Business rules: only owners grant/change/remove the owner role; a company keeps at least one owner. |

## Company-level data isolation

- Every repository method that serves a request takes a `CompanyContext` and filters with `company_id = :company_id`. There is no request-facing "find company by id".
- No company endpoint accepts a company id in the URL or body; unknown fields are rejected (`422`).
- A membership id that belongs to another company returns `404`, the same as one that does not exist, so other companies' ids cannot be probed. Switching to a company you are not in also returns `404`.

## Endpoints

| Method | Path | Who |
|---|---|---|
| POST | `/api/v1/auth/register` | anyone (creates user + company + owner membership, signs in) |
| POST | `/api/v1/auth/login` | anyone |
| GET | `/api/v1/auth/session` | signed in: user, companies, active company, CSRF token |
| POST | `/api/v1/auth/logout` | signed in |
| POST | `/api/v1/auth/logout-all` | signed in: ends every session of the user |
| POST | `/api/v1/me/active-company` `{company_id}` | signed in, member of that company |
| GET | `/api/v1/company` | any role in the active company |
| PATCH | `/api/v1/company` `{name}` | owner, admin |
| GET | `/api/v1/company/members` | any role |
| POST | `/api/v1/company/members` `{email, role}` | owner, admin (owner role: owner only); the person must already have an account |
| PATCH | `/api/v1/company/members/{id}` `{role}` | owner, admin (owner changes: owner only) |
| DELETE | `/api/v1/company/members/{id}` | owner, admin (owners: owner only; never the last owner) |

Not in Phase 2: email verification, password reset and email invitations (they need outgoing email, planned with PHPMailer), platform-admin screens, two-factor sign-in.

## Test coverage

`backend/tests/Integration` runs the real app against MariaDB, rebuilt from the migrations before every test:

- **AuthenticationTest:** sign-up creates user, company and owner; cookie flags; only the token hash stored; validation and unknown fields; weak passwords; duplicate email; unique slugs; new token per login; wrong password and unknown email look the same; disabled user; login limits per account+IP and per IP, unblocked after the window; counter reset on success; sign-up limit; audit entries without passwords; hash upgrade on login.
- **SessionTest:** missing, malformed and forged cookies; session payload and 7-day expiry; idle expiry; activity keeps it alive until the absolute limit; logout (other devices stay signed in); logout everywhere; disabled user loses sessions; CSRF missing, wrong or from another session; cross-site Origin and Referer blocked, even with a valid CSRF token.
- **AccessControlTest:** every role reads the company and members; member and viewer cannot change the company or members; admin manages non-owners but not owners; last owner protected; role changes and removals take effect in the same session; add-member checks; suspended company closed; audit of role changes.
- **CompanyIsolationTest:** each owner sees only their company; another company's membership ids are 404 for PATCH and DELETE and its data stays unchanged; cannot switch into a company you are not in (and existing and missing companies look the same); company ids in body or query are ignored or rejected; a user in two companies acts only in the active one with that company's role; malformed route ids; every protected endpoint needs sign-in.
- **MigrationAndSeedTest:** migrations apply once and are recorded; an edited applied migration is refused; a failing migration names the statement and is not recorded; bad file names rejected; development seeder is idempotent, labelled, uses `.test` emails, and refuses staging and production.
- **HttpAuthTest:** over real HTTP on `staging`: `Secure; HttpOnly; SameSite=Lax` cookie, session works, cross-site Origin blocked.
