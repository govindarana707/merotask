# Break resume generation correction

Status: locally verified; hosted migration and four-routine repair require explicit owner approval. Hosted workflow remains unverified until deployment and repair are approved and checked.

The break generator skipped covered dates but still advanced `cursor_date`. PHP then bypassed routines scanned through today, and the RPC rejected dates at or behind that cursor. The previous same-day restoration only handled existing Suspended tasks. Its insertion trigger also treated an ended break as covering the whole day, so simply replaying generation would still suspend the new task.

The forward migration adds a date and captured revision for an occurrence skipped during today's break. The durable scan cursor still advances. PHP retries only that date with the unchanged routine revision, and SQL only admits that marked current-day retry. Historical skipped dates, yesterday's markers, routine edits/pauses, occurrence caps, stale revisions, deleted tasks and unique occurrence identities retain their existing behavior. The generator acquires the owner advisory lock before the routine lock, serializing with break/LP operations.

An ended break permits a missing occurrence only while today's deadline remains unexpired. The insertion trigger uses current protection for those eligible same-day tasks; historical and expired break-covered dates remain protected. Manual resume explicitly calls generation; automatic expiry uses the existing dashboard clock's sync-before-read pipeline. No frontend change is required. Missed-task settlement and the minimum -100 LP ledger guard are unchanged. PHP can still read the old schema before deployment; recovery requires the migration.

`scripts/repairs/20261221-four-break-skipped-routines.sql` only arms retries for the reviewed owner and these four IDs/revisions:

| Routine | ID | Revision |
| --- | --- | --- |
| Morning Exercise | d23cf43e-d0ec-452f-bb08-2bab01f2be91 | 0 |
| Morning Meal | 604e15c0-052b-44b1-98a2-7991345de0bf | 0 |
| Evening Walk | 50de9a2b-df6b-463e-94eb-b5d9d5d62781 | 1 |
| Evening Meal | cd8b5413-2847-41ba-b33f-0262e07985ad | 4 |

Read-only hosted inspection found all four active daily routines scanned through December 21 with six generated occurrences and no December 21 task. The repair checks the exact date, owner, revisions, schedule, missing task and ended break, and aborts unless all four qualify. It changes neither counters nor cursors, tasks, history or ledger rows. Normal authenticated dashboard synchronization then creates the four occurrences. The repair must be reviewed again if the date or any target changes.

Verification used only the existing isolated `merotask-local` database, with no reset. SQL functions/columns were applied directly there for tests; no migration history was repaired. The pinned CLI binary remains 2.122.0, but its update notice causes the wrapper's strict combined-output version comparison to fail. Migration creation used that existing binary directly; no wrapper changes were made.

Passed SQL: break-generation-retry, break-mode, same-day-reactivation, missed-habit, recurring-subcategory-inheritance, minimum-lp, and the exact four-routine repair with disposable fixtures (all SQL fixtures roll back). Run SQL through `docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1`; run the repair verification with `tests/sql/four-routine-repair-test.ps1` on the reviewed date. The existing restoration test initially failed because it inserted tasks after an already-ended break and expected suspension. It now inserts during an active fixture break, then expires that break before settlement, preserving its original restoration assertions.

Passed PHP: syntax checks for changed PHP, schedule, break-mode (now including a missing task), dashboard-recurring, dashboard-break-mode, recurring-concurrency, recurring-subcategories and missed-habit. These verify CSRF/ownership, original dates/timezone, count/end boundaries, prior-day rollover, refresh/login idempotency, Start/Complete, reward/penalty retries and missed lifecycle. Next-day behavior is simulated by yesterday's persisted cursor/marker followed by today's synchronization; the system clock was not changed.

Passed JavaScript: dashboard-recurring, dashboard-break-mode, settings-break-mode and loyalty-shell-sync (15 tests). These include expiry, midnight rollover, ordered sync/read, duplicate click prevention and failure/retry behavior.

Actual browser verification used the unmocked PHP application at loopback port 59432 with ordinary disposable local Auth credentials. An indefinite break initially showed zero tasks. Manual Resume created the missing task; Start/Complete and refresh retained its ID and one 7 LP reward. A second missing routine was scanned during an active finite break; the existing clock automatically refreshed at expiry and displayed its Pending task without a click. Start/Complete and sign-out/login retained both task IDs, two completions and exactly 12 LP. Rendered dashboard screenshots were inspected. The finite deadline was shortened only on the disposable local fixture. Existing hosted tasks and balances were not touched.

Deployment must apply only the reviewed correction, excluding the unrelated untracked settings migration and all unrelated working-tree changes. After approval, recheck project identity/history and targets, apply the migration and repair, then verify the owner's dashboard, original dates, unique task counts, unchanged existing history/LP and subsequent refresh/login. Do not delete/rewrite occurrences to roll back; use a reviewed forward correction. Existing records and ledger entries remain the recovery baseline.
