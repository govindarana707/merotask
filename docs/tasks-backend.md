# Saved tasks

The Tasks page and dashboard now create, edit, start, complete, reopen and delete account-owned tasks through `tasks/list`, `tasks/save`, `tasks/status` and `tasks/delete`. GET is used for list; mutations are POST with session CSRF. The existing layout, filters, pagination and dialogs are retained. JavaScript updates data or emits events only after a server-confirmed response.

PHP validates titles/descriptions, calendar dates, priorities, category ownership and whole reward/penalty values (0–10,000,000). Server time supplies status timestamps in UTC. Ownership comes exclusively from the Supabase-verified context and user token. UUID ownership, explicit CRUD grants and RLS enforce isolation independently. Composite category ownership prevents foreign references. Unassigned tasks use the synthetic Uncategorized selector option; it is not a database category.

Revision checks reject stale edits/status changes/deletions with 409 instead of silently overwriting another tab. Mutation handlers select only the current user's task and apply the revision condition to the database write. Double submission is disabled while requests are pending. Failed requests retain forms and display errors. Create requests are not automatically retried; after an uncertain network result, reload the list before creating again.

Reward/penalty settings are saved, but transactions are pending the loyalty feature. Existing detail timestamps show creation, first start and current completion; a complete append-only task history is not implemented. Bulk import remains a preview until its scheduled feature.

Verification: local HTTP workflow checks create/edit/start/complete/reopen/delete, stale rejection, cross-user read/delete denial, actual SSR rows, category preservation, Auth and CSRF. Hosted opt-in check creates/completes/deletes a disposable task with an ordinary user token and verifies server-side token refresh. PHP/JavaScript syntax, transport and security regressions pass. Applied migration: `20261214051506_enable_task_management.sql`.
