# Recurring tasks

The existing routine editor, filters and pause/delete actions now persist through authenticated, CSRF-protected `recurring/save`, `recurring/toggle`, `recurring/delete` and `recurring/sync` handlers. `recurring/list` is a protected GET. Templates have UUID ownership, explicit CRUD grants, owner RLS and a composite owned-category reference.

Catch-up runs when the app is used, and once per minute while an authenticated page is visible. It uses the account's configured timezone, default Asia/Kathmandu; the existing timezone choices are Asia/Kathmandu, UTC and Asia/Kolkata. The settings record is ready for the scheduled settings UI integration. No worker or cron is required.

Daily, selected-weekday weekly, monthly and custom day/week/month intervals are supported. Monthly dates clamp to the month's end without changing their original anchor: January 31, February 28/29, March 31. Custom monthly intervals retain the start-date anchor. End dates are inclusive; occurrence limits count generated tasks, including subsequently deleted tasks, rather than completions.

Every missed scheduled date generates an independent task with its original scheduled date, due date/time, timezone, category and point settings. No due time means the end of that local calendar day. A configured due time is stored as a UTC instant for reward/penalty decisions. Future preference changes affect newly generated tasks; existing task deadlines retain their captured timezone. UTC storage and configured-zone display are retained.

Generation uses a database row lock, a persisted scan cursor and unique `(user_id,source_routine_id,scheduled_date)` constraint. Concurrent requests, reloads and subsequent logins cannot duplicate normal generation. The source identity remains on tasks after routine deletion. Existing loyalty triggers apply to each occurrence, including missed-date penalties and late-completion rejection.

Pausing first catches up occurrences scheduled before the pause. Paused dates are skipped; resuming starts at the next scheduled day after the resume date, with no backfill of the paused period. Edits first catch up the old schedule, then affect only future dates. Already generated tasks are never rewritten by template edits, pauses or deletion.

Verification: schedule unit cases for leap/non-leap monthly clamping, custom months, weekdays, end dates/counts and cursors; local create/catch-up/repeated sync, UTC due-time conversion, pause/resume, edits/deletion, cross-user denial and generated penalties; two simultaneous direct local RPCs produced exactly three unique occurrences. Hosted disposable routine/task workflows verify the deployed migration and ordinary-user access. Disposable Auth/ledger test records remain; task/routine fixtures are removed.
