# Live dashboard

The dashboard reads `public.tasks` through the PHP Supabase client with the verified user's access token and an explicit UUID owner filter. Database RLS independently restricts reads to the same owner. Anonymous users have no table grant. No administrative key is used.

Migration `20261214050728_create_tasks.sql` creates the minimal task store, owner/due-date index and owner SELECT policy. CLI local dry-run/application and exact linked hosted dry-run/application passed. Both environments use the same migration version. CRUD grants and policies will be added with task management.

Existing SSR calculations now receive database rows: today's progress/pending/completed, all overdue incomplete tasks, and future incomplete tasks. Due dates are calendar dates interpreted in Kathmandu; event timestamps are UTC `timestamptz`. No tasks produces the existing empty state. Read failures produce a sanitized 503 rather than fictional fallback data. Reads paginate in batches of 1,000.

Categories and recurrence are not yet connected; tasks display Uncategorized until category integration. Dashboard task controls explicitly report that editing is not connected. Other pages still use their existing previews until their feature is implemented. Loyalty balance remains explicitly labeled a preview.

Verification: PHP/JavaScript syntax; local Auth/HTTP workflow with two real task fixtures (then fixture cleanup); hosted newly registered user's empty task read; local owner/cross-user/anonymous SQL checks in a rolled-back transaction. The SQL test requires two disposable local workflow accounts. No hosted task data is seeded.
