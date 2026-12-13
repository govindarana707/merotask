# Tasks page UI preview

The dedicated Tasks route uses the shared shell, category selector, icons, summary cards and Add Task dialog (also used for editing on this page). The owner-provided Tasks reference explicitly requests a completion checkbox; its behavior is limited to this preview. The dashboard is unchanged.

Twelve illustrative tasks use Kathmandu calendar dates relative to today. Counts are derived from the current page state: pending excludes overdue, completed includes all completed tasks, today includes all tasks due today, and upcoming/overdue include incomplete tasks. Search, category, priority, date and view filters combine, and pagination displays four matching tasks per page. View counts describe the entire current fixture rather than a filtered subset.

Add, edit, delete with confirmation and completion toggles change page memory only. Required inputs, category selection and non-negative whole LP fields are validated. Reload discards changes. No real task CRUD, points transactions, API calls, browser storage, database or Supabase integration exists. The sample fixture is independent from the dashboard fixture. Future backend work requires authenticated owners, CSRF, authoritative completion rules and idempotent LP operations per `ajax-architecture.md`.

Bulk import is available as a separate preview dialog. The Excel template is downloadable, but spreadsheet parsing and task creation are not connected. See `task-import-ui.md` for the proposed backend rules.
