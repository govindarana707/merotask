# MeroTask

A lightweight personal task manager built with Core PHP, MySQL, HTML, CSS, and vanilla JavaScript.

## Requirements

- PHP 8.1+ with PDO MySQL enabled
- MySQL 8.0+ (or a compatible MariaDB release)

## Static dashboard preview

Run MeroTask from the `public` document root:

```powershell
php -S 127.0.0.1:8080 -t public
```

Shared asset and dashboard links are derived from the current PHP front-controller path. The public directory can therefore be served as the web root or from a project subdirectory without setting a host-, port-, or directory-specific base URL.

The root URL (or `index.php?page=home`) displays the public landing page. The existing dashboard preview is available at `index.php?page=dashboard`; the other named application routes remain unchanged. Login and registration have UI-only previews at `index.php?page=login` and `index.php?page=register`; authentication is not connected. See `docs/auth-ui.md`. The landing dashboard illustration contains independent fictional sample data. See `docs/landing-ui.md`.

The dashboard uses generated demo tasks and does not connect to MySQL. Its fixture covers current-day tasks, overdue and upcoming items, including a daily recurring task. Task actions, profile actions, and Add Task are demonstrations only; changes are not saved. The Recurring Tasks page is also a UI-only preview; changes last only for the current page view. There is no authentication yet.

Tasks (`index.php?page=tasks`) has its own static fixture, combined filters, views, pagination and temporary add/edit/delete/completion controls. Counts are derived from that fixture and changes do not propagate to the Dashboard or Loyalty Points. See `docs/tasks-ui.md`.

Tasks also includes a bulk import dialog with a downloadable Excel template, local file selection and an explicitly fictional validation preview. No spreadsheet is parsed, uploaded or imported. See `docs/task-import-ui.md`.

The Loyalty Points page and Add Task reward/penalty fields are UI-only. No balances or transactions are stored; pending backend policy decisions are documented in `docs/loyalty-points-backend-decisions.md`.

The Reward Shop, reward editor, and image previews are also UI-only. Rewards, images, balances, redemptions, and usage updates are not saved; backend requirements are documented in `docs/reward-shop-backend-requirements.md`.

Categories and task category selectors use the shared static preview list. Add, edit, and delete actions are temporary, do not persist, and do not propagate between pages; category backend integration remains pending in `docs/category-management-ui.md`.

Reports (`index.php?page=reports`) provides six report types, sample previews, local search/filters and temporary preview generation. PDF generation, report storage, downloads and file sharing are not connected. Sample metrics are illustrative and unrelated to actual activity. See `docs/reports-ui.md` for behavior, verification and future secure PDF/sharing integration.

Settings (`index.php?page=settings`) is available from the profile dropdown. Its preferences and photo preview are temporary, local to the current page, and never applied to other application pages. Password changes, notifications, export, backup and restore are unavailable. See `docs/settings-ui.md`.

## Database foundation

1. Create a MySQL database named `merotask` and a database user with access to it.
2. Copy `.env.example` to `.env` and set the database connection values. The application reads these values from `.env` or the process environment; `.env` is ignored by Git.
3. Import `database/schema.sql` into the `merotask` database.
4. Include `config/database.php` from PHP code to obtain a configured PDO connection.

The connection uses `utf8mb4`, exception-based errors, native prepared statements, and a UTC MySQL session. Database timestamps are stored as UTC. Use `App\Support\Timezone::toKathmandu()` when converting a stored UTC timestamp for display.
