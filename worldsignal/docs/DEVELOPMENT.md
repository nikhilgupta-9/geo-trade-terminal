# Local development

Requirements: PHP 8.2+ with `pdo_mysql`, `mbstring`, `curl`; Composer 2; Node 20+; MySQL or MariaDB (optional for Phase 1).

## 1. Backend

```bash
cd worldsignal
cp .env.example .env          # edit DB_* if you have a local database
cd backend
composer install
composer serve                # PHP built-in server on http://127.0.0.1:8080
```

Create the tables and (optionally) demo data:

```bash
php bin/migrate.php status     # what is applied
php bin/migrate.php            # apply pending migrations
SEED_PASSWORD='choose-a-demo-password' php bin/seed.php   # DEVELOPMENT FIXTURE users, local/testing only
```

The seeder creates two demo companies and five `.test` users (owner, admin, member, viewer of "Demo Exports", owner of "Sample Traders"). It refuses to run when `APP_ENV` is staging or production.

Check it: `curl http://127.0.0.1:8080/api/v1/health`

Without a database the health check reports `"database": "not_configured"` and still answers 200 in `local`/`testing`. On `staging`/`production` a missing or broken database makes it answer 503.

## 2. Frontend

```bash
cd worldsignal/frontend
npm install
npm run dev                   # http://localhost:5173/app/ , proxies /api to :8080
```

`VITE_API_PROXY` changes the API address used by the dev proxy.

## 3. Tests

```bash
cd worldsignal/backend
vendor/bin/phpunit                         # unit + integration (DB tests skipped)
WS_TEST_DB_DATABASE=ws_test WS_TEST_DB_USERNAME=ws WS_TEST_DB_PASSWORD=… vendor/bin/phpunit   # with a real DB

cd ../frontend
npm test
```

Integration tests start PHP's built-in server on `public/index.php` and call it over HTTP, so they cover the front controller, headers and the bootstrap error path.

## 4. Conventions

- `declare(strict_types=1)` everywhere; code must run on PHP 8.2 (CI tests 8.2 and 8.3).
- Controllers parse input and return `JsonResponse`; business logic goes into services (from Phase 2).
- SQL only through `Database::run()` with bound parameters. Never build SQL from request values.
- Throw an `HttpException` subclass for errors the user should see; anything else becomes a generic 500.
- Configuration only through `Config`; nothing reads `getenv()` directly (except the front controller locating the `.env` file).
- Missing data is `null`, never `0`.
- Schema changes are new numbered files in `database/migrations/`; never edit an applied migration (the runner refuses).
- Company data: repository methods take a `CompanyContext`; never read a company id from the request.
