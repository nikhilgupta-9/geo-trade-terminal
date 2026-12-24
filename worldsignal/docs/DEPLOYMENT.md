# Deployment (Hostinger Business shared hosting)

**Status:** Phase 1 has **not** been deployed anywhere. This document is the plan for putting it on a staging subdomain once Nike approves the subdomain, the database and the repository choice. Production comes only in Phase 9.

Facts used here were read from the Hostinger account on 24 Dec 2026 (read-only): PHP 8.3.38 on the web side, `max_execution_time` 300 s, `memory_limit` 512M, shell functions (`exec`, `proc_open`, …) disabled, SSH enabled, Hostinger GitHub auto-deployment available with a branch setting, 3 GB per database, database server most likely MariaDB.

## 1. What runs where

| Part | On the server | Built where |
|---|---|---|
| PHP API (`backend/`, `public/index.php`) | PHP 8.2+ (8.3 on Hostinger) | nothing to build; `backend/vendor/` only needed for dev tools in Phase 1 (the API has a built-in autoloader) |
| React app (`public/app/`) | static files | `npm run build` in CI (Hostinger has no Node build for this site) |
| `.env`, logs, storage | `/home/<user>/worldsignal-private/` | created once by hand, never in Git |

## 2. One-time staging setup (needs Nike's yes)

1. **Subdomain:** create the staging subdomain in hPanel (name to be chosen, e.g. `staging-worldsignal.nikhilworks.com`). Enable SSL.
2. **Database:** create a MySQL database and user for it in hPanel (the account prefix `u950539402_` is added automatically). Note the name, user and password.
3. **Private folder** over SSH or File Manager, outside `public_html`:
   ```
   /home/u950539402/worldsignal-private/.env
   /home/u950539402/worldsignal-private/storage/logs/
   ```
   `.env` from `.env.example` with `APP_ENV=staging`, `APP_DEBUG=false`, the `DB_*` values and `STORAGE_PATH=/home/u950539402/worldsignal-private/storage`. Permissions: `chmod 600 .env`, `chmod 750 storage`.
4. **Code** (pick one, both keep `.env` outside the web root):
   - **A. Document root = `public/`** (preferred, if hPanel lets the subdomain point at a subfolder): deploy the repo next to `public_html` and point the subdomain at its `public/` folder.
   - **B. Whole repository in `public_html`** (Hostinger Git deployment default): copy `deploy/public_html.htaccess` to `public_html/.htaccess`. It sends every request into `public/`, and blocks `backend/`, `docs/`, `deploy/`, dotfiles and config files.
5. **Create the tables** over SSH (SSH is enabled on the account):
   ```
   cd ~/domains/<staging-domain>/public_html
   WORLDSIGNAL_ENV_FILE=/home/u950539402/worldsignal-private/.env php backend/bin/migrate.php status
   WORLDSIGNAL_ENV_FILE=/home/u950539402/worldsignal-private/.env php backend/bin/migrate.php
   ```
   Use the PHP 8.3 CLI binary if `php` is a different version. Never run `bin/seed.php` on staging or production; it refuses anyway.
6. **Tell PHP where `.env` is**: add to the `.htaccess` that serves the site
   ```
   SetEnv WORLDSIGNAL_ENV_FILE /home/u950539402/worldsignal-private/.env
   ```
7. **Check**: `https://<staging>/api/v1/health` → `{"success":true,"data":{"status":"ok","checks":{"database":"ok"}…}}` and `https://<staging>/` opens the app, which shows "Reachable" and "Connected". Then confirm that `https://<staging>/backend/composer.json` and `https://<staging>/.env` both return 403 or 404.

## 3. How code gets there (from Phase 1 approval on)

```
feature branch → PR → CI (PHPUnit on PHP 8.2/8.3 + MariaDB, Vitest, vite build) → merge to main
main → CI build job → `deploy` branch (code + public/app + backend/vendor --no-dev)
deploy branch → Hostinger GitHub auto-deployment for the staging subdomain
```

- The `deploy` branch has no `composer.json` at its root, so Hostinger does not run Composer on the server.
- The build-and-push job is **not** added yet: it creates a branch and needs the staging site to exist. It will be added once Nike approves staging.
- Rollback: re-point the auto-deployment to an earlier `deploy` commit, or revert on `deploy`.

Until WorldSignal moves to its own repository, **this folder must not be served by the GTT site**: `worldsignal/.htaccess` denies all web access to it, so merging into `geo-trade-terminal`'s `main` (which auto-deploys to tradeterminal.nikhilworks.com) exposes nothing.

## 4. Settings checklist for staging and production

| Setting | Value |
|---|---|
| `APP_ENV` | `staging` / `production` |
| `APP_DEBUG` | `false` (the app refuses to boot with `true` on staging/production) |
| `APP_URL` | the site's own origin, e.g. `https://staging-worldsignal.nikhilworks.com` (cross-site POSTs are blocked against it) |
| `SESSION_SECURE_COOKIE` | `true` (refused otherwise on staging/production) |
| `SESSION_IDLE_MINUTES` / `SESSION_ABSOLUTE_HOURS` | 120 / 168 unless Nike decides otherwise |
| PHP version | 8.3 (8.2 minimum) |
| HTTPS | on; the API sends HSTS on staging and production |
| `expose_php` | off (Phase 9, hosting setting) |
| Logs | `storage/logs/app-YYYY-MM-DD.log`, JSON lines, outside the web root |

## 5. Not in place yet

Cron jobs and the scheduler (Phase 4) and outgoing email (planned with PHPMailer) are not in place yet. A daily clean-up of old sessions and rate-limit rows (`SessionRepository::prune`, `RateLimiter::prune`) will run from that scheduler; until then the tables only grow slowly (one row per sign-in).
