# Bulk task import preview

Implemented: [bulk import backend](import-backend.md) supersedes the preview-only behavior below. The explicit sample remains non-persistent; uploaded files now receive real validation and confirmed task creation.

Tasks has an Import Tasks button beside Add Task. The native modal supports local file picking or dropping, filename/size display, removal, replacement, cancellation and Escape. The preview accepts one nonempty file with a `.xlsx` or `.csv` extension up to 5 MB; extension/size checks alone do not establish format validity. Only name and size are retained in memory. No file content is read, parsed, uploaded, stored or transmitted.

The static workbook at `public/assets/templates/merotask-task-import.xlsx` contains the Tasks sheet with eight required column headers in row 1, three fictional sample task rows and an Instructions sheet for monthly schedules. Replace the samples with one row per planned task occurrence. Keep the exact headers, use YYYY-MM-DD and optional 24-hour HH:MM Kathmandu time, and export only the Tasks sheet for CSV. The template can be downloaded without an application API or runtime spreadsheet dependency.

Preview Import requires an accepted selection. View Sample Preview also permits reviewing the illustrative workflow without a file. Both show the same six server-rendered sample rows: three valid, one duplicate and two invalid, unrelated to the selected file. Import Valid Tasks is disabled and explained; no tasks or Loyalty Points change and no application events are emitted. Closing the dialog clears the selection.

## Future backend requirements

- Authenticate and authorize the account owner, validate CSRF for mutations, enforce server-side file size/type/row limits and use an appropriate safe spreadsheet parser. Reject malformed files, unexpected headers and formulas/macros; treat cell contents as data only.
- Require a nonblank Task Name, existing owner-scoped Category, valid Due Date and supported Priority (Low, Medium, High). Description and Due Time are optional. Validate real calendar dates, strict time and timezone conversion to UTC for timestamps; never silently normalize impossible dates.
- Require non-negative whole LP Reward and LP Penalty within server policy bounds. Imported tasks begin Pending and must not earn or deduct points merely because they are imported.
- Confirm duplicate-prevention policy before implementation. Proposed key: owner, normalized task name, category, due date and optional due time, checked both within the file and against stored tasks. Enforce concurrency and retries transactionally with idempotency per `ajax-architecture.md`.
- Provide real row-level validation results and counts from server-verified data, preview the exact batch, revalidate on confirmation and import only valid rows with explicit results. No partial or simulated success; emit events only when the server confirms committed mutations.
