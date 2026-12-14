# Functionality-first development

Owner decision, 2026-12-14: MeroTask is a small personal application for its owner and a few trusted friends. Prioritize completed user workflows using the existing Core PHP, Supabase and frontend. Keep authentication, per-user ownership/RLS, CSRF and essential input validation; avoid new infrastructure or broad refactoring.

Private configuration exposure is contained. The owner accepts the potentially exposed CLI token as a temporary security risk; revocation or rotation is a pre-production checklist item and does not block development. Other advisor warnings, optional Edge Runtime health and CLI wrapper improvements are deferred unless they block a feature. The Phase 1.6 verification report is historical evidence, not a requirement to repeat its complete audit for each change.

Implement and commit/push each working feature in order: authentication; real dashboard; categories; task CRUD/completion; loyalty points; recurring tasks; shop/redemptions; reports; task import; settings. Use focused syntax checks and primary-workflow tests. Preserve existing visual layouts and unrelated work. Ask only about destructive changes, genuine blockers or decisions that materially change behavior.

## Local document root

The existing `merotask.test` virtual host points to `C:/laragon/www/merotask/public`. Install `config/apache-merotask.conf` as `C:/laragon/etc/apache2/sites-enabled/merotask-private.conf` to deny the repository root through every parent-site URL while allowing the public directory. This applies only to MeroTask and does not change SanIE's site or Docker resources.

Check Apache configuration with its `httpd.exe -t` before starting/reloading. Verify `.env`, `.env.local`, `.env.cli`, `.git/HEAD` and private PHP configuration return 403/404 through the old localhost path; verify the public homepage still loads. No credentials belong in Apache configuration or tracked files.

Before production, revoke the potentially exposed personal access token on the Supabase account Access Tokens page. Deleting its local file or running CLI logout does not revoke it. The application uses its publishable key and does not need this administrative token. Continue using the existing MCP connection for project work; do not create a replacement token unless a concrete CLI operation needs one.

On 2026-12-14 the MeroTask-only Apache configuration was installed and passed `httpd -t`. All six checked private localhost paths returned 403; the dedicated public-root homepage and public-only legacy URL returned 200. SanIE's existing containers were retained. The exposed token still returned HTTP 200 for project access, so the owner has explicitly accepted this temporary risk and deferred revocation to pre-production.
