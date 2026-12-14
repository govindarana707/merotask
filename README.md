# MeroTask

A lightweight personal task manager built with Core PHP, Supabase/PostgreSQL, HTML, CSS, and vanilla JavaScript. Authentication, the dashboard, categories, task management, loyalty points and recurring tasks are connected; later features remain previews.

Development now follows the owner's [functionality-first strategy](docs/development-strategy.md): connect and verify one real feature at a time, beginning with login/registration/logout. Non-blocking foundation cleanup is deferred. The earlier verification report remains a historical record.

## Requirements

- PHP 8.1+ with cURL, OpenSSL, JSON and sessions enabled
- A Supabase project and its publishable API key for the HTTP connection foundation
- PDO PostgreSQL is not required for HTTP integration. PDO MySQL is needed only for the preserved legacy connector.

## Static dashboard preview

Run MeroTask from the `public` document root:

```powershell
php -S 127.0.0.1:8080 -t public
```

Shared asset and dashboard links are derived from the current PHP front-controller path. The public directory can therefore be served as the web root or from a project subdirectory without setting a host-, port-, or directory-specific base URL.

The root URL (or `index.php?page=home`) displays the public landing page. The authenticated live dashboard is available at `index.php?page=dashboard`; the other named application routes remain unchanged. Login and registration are connected at `index.php?page=login` and `index.php?page=register`; see [authentication](docs/authentication.md) for server sessions and verification. The landing dashboard illustration contains independent fictional sample data. See `docs/landing-ui.md`.

The dashboard reads user-owned Supabase tasks; see [live dashboard](docs/dashboard-backend.md). The preserved demo fixture is no longer used by the dashboard. Its fixture covers current-day tasks, overdue and upcoming items, including a daily recurring task. Task actions, profile actions, and Add Task are demonstrations only; changes are not saved. Recurring tasks are persisted and catch up missed occurrences on app use; see [recurring backend](docs/recurring-backend.md). Application pages now require login; their business data remains fictional pending feature integration.

Tasks (`index.php?page=tasks`) has its own static fixture, combined filters, views, pagination and temporary add/edit/delete/completion controls. Counts are derived from that fixture and changes do not propagate to the Dashboard or Loyalty Points. See `docs/tasks-ui.md`.

Tasks also includes a bulk import dialog with a downloadable Excel template, local file selection and an explicitly fictional validation preview. No spreadsheet is parsed, uploaded or imported. See `docs/task-import-ui.md`.

The Loyalty Points page and task reward/penalty settings are connected. See [loyalty backend](docs/loyalty-backend.md) for owner-approved rules, transaction guarantees and on-use overdue settlement.

The Reward Shop, reward editor, and image previews are also UI-only. Rewards, images, balances, redemptions, and usage updates are not saved; backend requirements are documented in `docs/reward-shop-backend-requirements.md`.

Categories and task category selectors use the shared static preview list. Add, edit, and delete actions are temporary, do not persist, and do not propagate between pages; category backend integration remains pending in `docs/category-management-ui.md`.

Reports (`index.php?page=reports`) provides six report types, sample previews, local search/filters and temporary preview generation. PDF generation, report storage, downloads and file sharing are not connected. Sample metrics are illustrative and unrelated to actual activity. See `docs/reports-ui.md` for behavior, verification and future secure PDF/sharing integration.

Settings (`index.php?page=settings`) is available from the profile dropdown. Its preferences and photo preview are temporary, local to the current page, and never applied to other application pages. Password changes, notifications, export, backup and restore are unavailable. See `docs/settings-ui.md`.

## Supabase connection foundation

Copy `.env.example` to the Git-ignored `.env`, then replace `SUPABASE_URL` with the HTTPS origin for the intended project and `SUPABASE_PUBLISHABLE_KEY` with its active `sb_publishable_...` key. The hosted project is restricted to `merotask` (`esjbiigkmoumlgyuylcs`). Process environment variables override selected-file values. Example placeholders intentionally fail validation until replaced. Never put credentials in tracked files or serve the repository root; use `public/` as the document root.

Requiring `config/supabase.php` returns a reusable `MeroTask\Support\SupabaseHttpClient`. It uses PHP cURL with TLS verification and no dependencies. It does not contact Supabase until `request()` is called. See [connection architecture](docs/supabase-connection.md) for requests, errors, security constraints and future authentication work.

Run the deterministic transport tests and, separately, the opt-in read-only hosted check:

```powershell
php tests/php/supabase-transport-test.php
php tests/php/supabase-connection-check.php
```

The hosted check makes one `GET /auth/v1/settings` request and prints only the outcome and HTTP status. It does not authenticate, create users or access application records. No UI has been connected to persistence.

## Preserved legacy MySQL foundation

`config/database.php`, `database/schema.sql` and the `DB_*` example settings remain for later reconciliation; they are not used by the Supabase client. The SQL contains MySQL-specific tables and triggers and must not be imported into PostgreSQL. No data migration or schema conversion has been implemented.

Database timestamps remain UTC; use `App\Support\Timezone::toKathmandu()` only for display. Versioned PostgreSQL application migrations are tracked under supabase/migrations. The hosted HTTP connection check does not require the local stack described below.

## Isolated local Supabase

The `merotask-local` development stack uses ports 59420–59429, separate from SanIE. See [local Supabase setup](docs/local-supabase.md) for the pinned CLI, startup/shutdown and service URLs. Select `MEROTASK_ENV=local` with `APP_ENV=development` in ignored `.env.local` to allow only MeroTask's loopback HTTP origin; hosted mode remains HTTPS-only and uses the preserved `.env`.

The [migration workflow](docs/supabase-migrations.md) defines exact hosted linking, explicit environment checks, history comparison, schema diffs, advisors, dry-runs and future approved deployment. `supabase/migrations/` is the source of truth for future application schema; the first task-store migration is tracked and applied.

## Security foundation

[Security documentation](docs/security-foundation.md) covers verified UUID contexts, private server-side tokens, hardened sessions, CSRF lifecycle and ownership/RLS requirements. Login/register/logout APIs are enabled; category and task APIs are also enabled. On Windows, provision private session ACLs with `scripts/secure-session-storage.ps1` before Auth use. Production sessions require HTTPS; loopback HTTP requires explicit APP_ENV=development, independently of the Supabase backend. The [advisor investigation](docs/supabase-advisor-review.md) documents the existing helper warnings and approval-dependent remediation; hosted permissions remain unchanged.
