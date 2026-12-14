# Loyalty points

The owner-approved rules are implemented: negative balances are allowed; completion earns the configured reward once, only by the Kathmandu due date; each overdue task incurs one penalty; deleting tasks preserves past transactions; configuration edits do not rewrite prior events. Zero-value events are retained to prevent later edits/reopening from retrospectively awarding or deducting points for the same event.

PostgreSQL task triggers record ledger events atomically with task changes. Timestamps are supplied by the database, not request input. An immutable owner identity, per-owner advisory transaction lock and unique `(user_id,task_id,kind)` key prevent duplicate events. Task deletion retains its name/ID in the ledger without a task foreign key. User-account deletion still cascades normally.

Ordinary users can SELECT only their own ledger rows; they have no INSERT, UPDATE or DELETE grant on transactions. Definer functions are in the unexposed `merotask_private` schema, use an empty search path and verify `auth.uid()`. The public sync RPC is an invoker wrapper with explicit authenticated-only execution. No service-role key is used.

Overdue penalties settle when using the app through the CSRF-protected `POST loyalty/sync`, and also before editing, completing or deleting an overdue task. No cron/infrastructure is required; penalties are not processed while nobody uses the app. SSR reads the ledger; the shared shell then syncs and updates the header balance. The loyalty page reloads only when new ledger events arrive. Task events refresh the balance after confirmed mutations.

The existing loyalty screen shows actual totals and chronological transaction balances calculated from ledger order. No browser storage or client-authoritative points exist. A zero-point completion/penalty can appear in history.

Verified local workflows: on-time reward, repeated completion without duplicate reward, overdue penalty applied once across repeated sync, negative balance, no reward for late completion, persistence after deletion and cross-user zero balance. Auth/category/task regressions, syntax and transaction-isolation checks accompany the feature. Existing unrelated advisor warnings remain deferred.
