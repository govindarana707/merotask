# Loyalty points

The owner-approved rules are implemented: negative balances are allowed; completion earns the configured reward once, only by the Kathmandu due date; each overdue task incurs one penalty; deleting tasks preserves past transactions; configuration edits do not rewrite prior events. Zero-value events are retained to prevent later edits/reopening from retrospectively awarding or deducting points for the same event.

PostgreSQL task triggers record ledger events atomically with task changes. Timestamps are supplied by the database, not request input. An immutable owner identity, per-owner advisory transaction lock and unique `(user_id,task_id,kind)` key prevent duplicate events. Task deletion retains its name/ID in the ledger without a task foreign key. User-account deletion still cascades normally.

Ordinary users can SELECT only their own ledger rows; they have no INSERT, UPDATE or DELETE grant on transactions. Definer functions are in the unexposed `merotask_private` schema, use an empty search path and verify `auth.uid()`. The public sync RPC is an invoker wrapper with explicit authenticated-only execution. No service-role key is used.

Overdue penalties settle through the CSRF-protected sync handlers, and also before editing, completing or deleting an overdue task. Dashboard's existing `POST recurring/sync` generates due occurrences and then settles penalties before the read-only Dashboard request loads its balance. The loyalty page opts into shared-shell synchronization: one `POST loyalty/sync` generates due occurrences, settles missed penalties and returns current totals/history. It updates the header and reloads when new ledger events arrive. General background sync remains disabled; Dashboard does not gain another browser request or fetch full transaction history. No cron is required, and missed eligible penalties catch up on the next sync without duplicate deductions.

The existing loyalty screen shows actual totals and chronological transaction balances calculated from ledger order. No browser storage or client-authoritative points exist. A zero-point completion/penalty can appear in history.

Verified local workflows: on-time reward, repeated completion without duplicate reward, overdue penalty applied once across repeated sync, negative balance, no reward for late completion, persistence after deletion and cross-user zero balance. Auth/category/task regressions, syntax and transaction-isolation checks accompany the feature. Existing unrelated advisor warnings remain deferred.
