# Backend foundation verification — Phase 1.6

Historical report: the owner's subsequent [functionality-first decision](development-strategy.md) supersedes the broad readiness gate below. Optional Edge Runtime, advisor and CLI wrapper issues are deferred. The private-root exposure has since been contained; the owner accepts pending CLI token rotation as a temporary risk and has deferred it to pre-production; it does not block Auth development.

**Decision: BLOCKED — do not begin Phase 2 until the critical HTTP exposure is contained and verified.**

Checkpoint: `0e0ddb8c04fb3490d173a9f1422991446f02a2ba`. Evidence was collected on 2026-12-13 and rechecked on 2026-12-14, Asia/Kathmandu. This verification changes documentation only. No application table, hosted migration, permission repair, database reset, dependency installation or application feature was introduced.

## Milestones and repository review

The complete 24-commit history preceding this report was inspected. Relevant foundation milestones:

| Milestone | Commit/evidence |
| --- | --- |
| Initial PHP/MySQL/UTC groundwork | `afdf1ff`; MySQL files now explicitly retained as legacy |
| Server-rendered static UI, branding and module previews | `4d9aaf4` through `a9ec1a0`; includes the existing login/register previews |
| Shared AJAX/JSON/CSRF architecture | `cff47ae` |
| Phase 1.1 readiness audit | Read-only audit; no implementation commit |
| Phase 1.2 Supabase HTTP connection | `7604dea` |
| Phase 1.3 isolated local environment | `f44e721` |
| Phase 1.4 linking and migration workflow | `5cffedb` |
| Phase 1.5 identity/session/API security | `0e0ddb8` |

AGENTS.md, README, configuration, API/migration/security documentation and current code agree on Core PHP, Supabase/PostgreSQL, server-rendered pages, UTC storage and Kathmandu display. The only implemented API route remains GET CSRF; authentication forms remain previews. README's basic HTTP command is for static previews; API session work requires explicit local development selection or HTTPS.

Remaining MySQL references are `config/database.php`, `config/bootstrap.php`, `database/schema.sql`, the `DB_*` example settings and explanatory documentation. They are not used by the Supabase connector. The integer users/password-hash schema and MySQL triggers must not be imported into PostgreSQL. Future Auth must use Supabase `auth.users`, not that legacy users table. No reconciliation was attempted.

Four pre-existing edits were preserved and excluded from this commit: `app/Views/auth.php`, `app/Views/partials/public-header.php`, `docs/auth-ui.md`, `public/assets/css/auth.css`.

## Verification status

PASS means the specified check passed, not that an unimplemented feature is production-ready.

| Area | Status | Evidence/qualification |
| --- | --- | --- |
| Repository, milestones and documented architecture | PASS | Reviewed history/current files; only this report is committed |
| PHP/JavaScript syntax | PASS | 50 PHP files and 15 JavaScript files; zero failures |
| PHP and JavaScript regression suites | PASS | Five PHP assertion scripts, HTTP security suite, 19 Node tests |
| Local/hosted PHP connectivity and isolation | PASS | Both read-only settings requests HTTP 200; environment/HTTPS tests pass |
| Hosted project through MCP | PASS | Exact `merotask / esjbiigkmoumlgyuylcs`, ACTIVE_HEALTHY; zero application tables, zero Auth users, UTC |
| Local configured stack health | FAIL | Initially 10 running; final recheck has 9 running and Edge Runtime exited 255 (D03) |
| Hosted link and migration histories | PASS | Exact stored ref and Management API identity verified; Git/local/hosted histories have zero SQL migrations |
| Direct CLI migration dry-runs | PASS | Explicit local and linked dry-runs with `--skip-vault`; no application SQL applied |
| Guarded CLI workflow scripts | FAIL | Exact pinned CLI rejected when its update notice appears (D04) |
| UUID/context/session/CSRF/unauthorized-request primitives | PASS | Negative and positive transport-fixture tests plus real HTTP cookie/security tests |
| Git, private session storage and application error privacy | PASS | No configured credentials in tracked files/history/runtime logs; private session ACLs; guarded API errors sanitized |
| Sensitive files through every active web entry point | FAIL | Laragon repository URLs downloaded private files (D01); final listener is offline, not proven repaired |
| Error privacy for non-public PHP entry points | FAIL | Direct legacy configuration URL exposed a detailed exception (D02) |
| Static pages, navigation and Auth previews | PASS | Browser checks across 11 pages; preview-only submission feedback verified |
| Browser/public-root server logs | PASS | Zero console warnings/errors and zero unexpected PHP warnings/fatals on the isolated public-root server |
| Existing advisor review | PASS | Read-only check completed; two existing warnings remain, no remediation performed |
| SanIE preservation | PASS | Original seven container IDs, named network and volume retained; all seven running on final inspection |
| Live Auth delivery/confirmation/refresh and production configuration | BLOCKED | No actual Auth flow exists; required settings and end-to-end tests belong to Phase 2 |
| Final Phase 2 readiness gate | BLOCKED | D01 is critical; D02–D04 also require resolution/reverification |

## Test evidence and counts

Rechecked with PHP 8.3.30, Node 24.18.0, Supabase CLI 2.122.0 and Docker client/server 29.10.1. The CLI binary's SHA-256 matches the Phase 1.3 recorded pin; it was not upgraded.

- **Five PHP assertion scripts passed:** `api-foundation-test.php`, `reports-ui-test.php`, `supabase-environment-test.php`, `supabase-transport-test.php`, `security-foundation-test.php`.
- **Two live PHP checks passed:** `supabase-connection-check.php --environment=local` and `--environment=hosted`, each HTTP 200.
- **One HTTP integration suite passed:** `tests/php/security-http-test.ps1` covers strict-ID rejection, cookie flags, CSRF binding, malformed JSON, unknown routes, production HTTP/forwarded-header rejection and static pages.
- **19 JavaScript tests passed, zero failed:** `node --test tests/js/api-client.test.js tests/js/task-import.test.js`.
- **65 source syntax checks passed:** 50 `php -l` checks and 15 `node --check` checks. Four existing PowerShell scripts also parsed successfully.
- **11 browser pages checked:** home, login, register, dashboard, tasks, recurring tasks, categories, shop, reports, loyalty points and settings. Menu navigation and profile-to-settings navigation worked.
- Login/register required-field validation, password visibility, strength/confirmation feedback, forgot-password preview and valid-form preview messages worked with fictional input. No account was created and no real credentials were submitted. Browser warning/error log was empty.

The PHP scripts report suite outcomes, not individual assertion totals; no per-assertion count is invented. There were **zero automated regression failures**, but the independent HTTP/environment checks found the defects below.

The isolated public-root server on loopback port 59431 returned 404 for all nine private-path probes: `/.env`, `/.env.local`, `/.env.cli`, `/.git/HEAD`, `/config/supabase.php`, `/config/database.php`, `/supabase/.temp/project-ref`, `/.runtime/sessions/`, `/%2e%2e/.env`. No sensitive markers or detailed exceptions were returned. Its log contained 107 successful responses and nine expected probe 404s, with no unexpected PHP errors. Only this audit-owned PHP server was stopped afterward.

Configured credential values were absent from tracked contents, the pre-report Git history and six runtime log files. Environment files, CLI metadata and runtime session files are Git-ignored. Session directory and file ACLs had no broad-user grants. These protections do **not** compensate for D01's HTTP access.

## Environment verification and changes during the audit

Local project ID is `merotask-local`, API port 59421, PostgreSQL port 59422, Studio 59423 and mail UI 59424. Local PostgreSQL reports 17.11/UTC and zero application tables. Auth health, REST root, Storage status, Studio and mail UI returned HTTP 200 in the initial run. Optional analytics remains intentionally disabled; no Docker settings were changed.

Hosted MCP verifies `esjbiigkmoumlgyuylcs`, Tokyo region, PostgreSQL 17.12, ACTIVE_HEALTHY. MCP reports zero migrations, zero application tables and zero Auth users. Explicit Management API identity/ref checks preceded hosted CLI operations. Direct pinned-CLI local/linked histories and `db push --local|--linked --dry-run --skip-vault` checks succeeded without deploying SQL. The normal wrapper failure is separately recorded as D04 rather than concealed by those direct checks.

On resumption on December 14, Docker containers had restarted independently of audit commands: nine MeroTask containers and all seven original SanIE containers were running; MeroTask Edge Runtime was exited. SanIE's original IDs remained `2e7d707ff85e`, `1f1ad5196ca6`, `87915e08c61c`, `d757e81c5858`, `0ba4a7a85dab`, `e8e6641f7833`, `016db2196a2c`; its original network and database volume remained present. Restarted uptime must not be described as unchanged start times. The audit did not start/stop SanIE, prune Docker, remove volumes or restart local services to hide the failure.

Laragon's port 80 was reachable during the initial probes but refused connections on resumption. It was not restarted. An offline listener contains access temporarily but does not establish that its web-root configuration is secure.

## Discovered defects — reported, not repaired

### D01 — CRITICAL: repository files downloadable through Laragon

Unauthenticated GET requests to these existing listener paths returned **HTTP 200 and byte-identical file contents**:

| URL path under `http://127.0.0.1` | Result |
| --- | --- |
| `/merotask/.env` | Actual hosted configuration downloaded |
| `/merotask/.env.local` | Actual local configuration downloaded |
| `/merotask/.env.cli` | Actual CLI token file downloaded |
| `/merotask/.git/HEAD` | Actual Git metadata downloaded |

Contents were compared in memory and never displayed or included in this report. Publishable keys alone are not privileged secrets; the downloadable CLI access token is the critical exposure. Reachability beyond loopback and prior unauthorized access were not established.

Required follow-up: configure the dedicated MeroTask site to serve only `public/`, and close access to the repository's private files through **every** parent-site alias/host, including the legacy localhost path. A new virtual host alone is insufficient if the parent path remains exposed. Do not change SanIE's configuration as a workaround. Review relevant access logs and treat the CLI token as potentially exposed; arrange its revocation/rotation after containment in a separately authorized remediation task. Re-test unauthenticated access before bringing the site back into use. The final offline state is not a PASS.

### D02 — MEDIUM, related to D01: private PHP configuration exposes exception details

`/merotask/config/database.php` returned HTTP 200 with detailed PHP exception output for a missing database setting. It bypasses `public/api.php`'s sanitized handler because the repository is web-routable. The shared `C:/laragon/tmp/php_errors.log` had matching legacy database-configuration entries; no session-warning matches appeared in its most recent MeroTask matches. Do not refactor the preserved MySQL connector in this verification: remove the private web entry point and re-test error privacy.

### D03 — MEDIUM: local Edge Runtime not running after environment restart

Final Docker inspection reports `supabase_edge_runtime_merotask-local` exited with code 255, OOMKilled false and restart count zero. Its recent log did not establish a root cause. It was running during the initial check. Core PHP/Auth connectivity still passes, but the configured stack is not fully healthy. Diagnose this MeroTask container separately and re-run health checks; do not reset databases or touch SanIE.

### D04 — MEDIUM: update notice breaks exact-version guards

`scripts/supabase-local.ps1` and `scripts/supabase-migrations.ps1` capture `--version` with stderr and compare the concatenated output with `2.122.0`. The unchanged pinned binary now emits an additional update advisory for v3.6.0, causing both wrappers to reject a compatible CLI. Initial wrapper checks passed before the notice appeared; final checks fail. Correct the parsing in a separate narrow change while retaining the exact version requirement. Do not upgrade the CLI or weaken hosted-target verification merely to bypass the error.

## Outstanding risks and technical decisions

Both existing advisor warnings concerning `public.rls_auto_enable()` remain unchanged. Effective PUBLIC EXECUTE is real; event-trigger context limits ordinary invocation. Provenance and network RPC visibility are not fully established. See [the advisor investigation](supabase-advisor-review.md); any hosted ACL/function change still requires separate approval.

There are no live business tables, RLS policies or two-user database isolation tests yet. Successful authenticated-user verification is covered with isolated transport fixtures, not a real sign-in session. Refresh, remote revocation, strict session-liveness checks, MFA, remember-me and recovery remain unimplemented. Production TLS/proxy reporting, deployment-account ACLs, rate limits and safe Auth error mapping need integration verification.

Business decisions still pending include LP negative balances/late completion/cancellation/reward edits; recurrence timezone/missed occurrences/pause/edit/month-end rules and idempotency; reward refund/expiry/history rules; and secure uploads/report storage/sharing. Their existing requirements documents remain authoritative. They do not justify inventing application schema during this audit.

## Phase 2 Auth configuration requirements

Read-only hosted Management API inspection found:

| Setting | Observed | Required decision/work |
| --- | --- | --- |
| Site URL | `http://localhost:3000` | Approve real development/production PHP origins |
| Redirect allowlist | Empty | Define exact confirmation/recovery/PKCE callback URLs; avoid broad production wildcards |
| Email/password and signup | Enabled | Decide registration and duplicate-account/enumeration behavior |
| Email confirmation | Enabled (`mailer_autoconfirm=false`) | Implement confirmation-without-session and callback/expired-link states |
| Password minimum | 6; no required-character policy | Align backend/UI policy; preview currently requires 8 characters |
| Breached-password protection | Disabled | Decide supported protection/policy before production |
| Custom SMTP | Host/user/secret not configured | Configure approved provider, sender/domain verification and delivery tests |
| Email rate limit | 2/hour | Default service is restricted; approve delivery/rate-limit plan |
| JWT expiry | 3600 seconds | Confirm access-token/session lifetime policy |
| Refresh rotation | Enabled, reuse interval 10 seconds | Implement safe server-side refresh/concurrency handling |

Local `supabase/config.toml` still has site URL `http://127.0.0.1:3000`, an HTTPS-3000 redirect, six-character minimum and email confirmations disabled. Those scaffolding defaults must be deliberately aligned with PHP endpoints and confirmation tests using Mailpit. No Auth settings were changed in this verification.

Official references: [password Auth](https://supabase.com/docs/guides/auth/passwords), [redirect URLs](https://supabase.com/docs/guides/auth/redirect-urls), [SMTP requirements](https://supabase.com/docs/guides/auth/auth-smtp). Default hosted mail is not a production SMTP substitute; SMTP credentials must remain outside Git/logs/responses.

## Concise Phase 2 roadmap and exact integration surfaces

1. **Clear the gate first:** contain D01/D02, evaluate token exposure, repair D03/D04 and repeat failed checks. Commit those remediation changes separately from this report.
2. **Approve Auth policy/configuration:** actual origins, callbacks, confirmation, password/abuse policy, SMTP and session/revocation behavior; configure local/hosted settings explicitly.
3. **Add server Auth orchestration:** proposed `app/Services/AuthService.php`, reusing `config/supabase.php`, `app/Support/Supabase.php` and `app/Support/Security.php`. Handle token/signup/confirmation/refresh/revoke responses and safe error codes; never return token pairs to the browser. Review whether transport error classification needs a narrow safe extension.
4. **Register real same-origin handlers:** `app/Api/routes.php`, using `app/Support/Api.php` guards/contracts and `public/api.php`. Implement login/register/session/logout first; confirmation/recovery callbacks and refresh must have explicit validation, redirect and CSRF rules. Decide public-demo retention before gating real application pages in `public/index.php`.
5. **Wire the existing preview UI:** `app/Views/auth.php` and `public/assets/js/auth.js` through MeroApi only after authoritative handlers exist. Preserve UI-UX.md and the unrelated layout work. Update `docs/auth-ui.md`, API/security docs and add proposed `tests/php/auth-service-test.php` / `tests/js/auth.test.js` with approved local end-to-end accounts.
6. **Verify before release:** confirmation, invalid credentials, enumeration resistance, expired/replayed links, CSRF/session fixation, refresh races, logout/revocation, private configuration denial, sanitization and actual hosted/local integration. Any profile/business schema requires its own approved UUID/RLS migration and isolation tests.

**Final readiness remains BLOCKED. Passing unit tests and a correctly configured temporary public-root server do not override the independently demonstrated deployment exposure or the failed final environment/workflow checks.**
