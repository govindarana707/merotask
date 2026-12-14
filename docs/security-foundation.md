# Authentication and authorization foundation

## Trust boundary and scope

Current implementation: [authentication](authentication.md) supersedes the historical Phase 1.5 scope below. Login/register/logout are implemented, application pages require authentication, and expiring tokens refresh server-side. Explicit loopback `APP_ENV=development` permits HTTP browser sessions with either backend; production requires HTTPS. Metadata names are displayed only and never used for authorization.

Phase 1.5 adds security primitives, not login/register/recovery/refresh/logout endpoints. Static pages remain public fictional previews; only GET CSRF is registered. No real user records, application tables or migrations are introduced.

`AuthenticatedUser` has a private constructor. Its factory checks RFC UUID versions 1–8 (excluding nil/max and invalid variants), expiry, issuer, audience, role and session-ID claims, then verifies the access token through the configured Supabase Auth `GET /auth/v1/user`. The response UUID must match the token subject; anonymous users are excluded. JWT decoding is a rejection check, never proof of authentication. Supabase verifies signatures; PHP normalizes IDs to lowercase UUID text. After login verification, the resulting principal is stored only in the private server-side PHP session and bound to a SHA-256 fingerprint of that exact access token. Protected requests reuse it only while both token fingerprint and expiry match; it is cleared on rejection, refresh replacement, or session invalidation.

Legacy `$_SESSION['user_id']`, query/body owner fields, Authorization headers, editable `user_metadata` and verification booleans cannot establish identity. Login and every successful token refresh perform remote user verification; a still-valid verified server session does not repeat it on every page or API request. An expiring access token is refreshed and the replacement is verified before use. Handlers receive `$request->user()->id`; context JSON contains only that ID. Future data handlers must enforce ownership with it and use the same user's access token for RLS.

The server-configured HTTP client is a trusted dependency, never constructed from request input. Unit tests use isolated HTTP transport fixtures; production has no mock-auth mode, seeded login, UUID-only session setter or verification bypass.

## Session lifecycle and storage

`SessionSecurity` rejects incompatible pre-started sessions and enforces strict mode, cookie-only IDs, disabled URL IDs, host-only HttpOnly `SameSite=Lax` cookies and a session-cookie lifetime. Names are environment-specific: `MEROTASK_LOCAL_SESSION` / `MEROTASK_HOSTED_SESSION`; paths follow the front controller's base path.

Hosted HTTP session operations return `HTTPS_REQUIRED` (403); Secure cookies are required. Explicit local development mode permits HTTP only from loopback. Actual HTTPS also sets Secure locally. Client `X-Forwarded-Proto` is not trusted. TLS-terminating deployments must configure the trusted web server's HTTPS indication. CLI-only tests are not HTTP transport.

UTC epoch timestamps enforce 30-minute idle expiry, 8-hour absolute expiry and ID regeneration every 15 minutes of activity. Expired/corrupt lifecycle records erase credentials and replace the ID. Explicit regeneration deletes the old ID and rotates CSRF. `SessionSecurity::invalidate()` clears server state, destroys the session and expires the matching cookie. Access-token expiry is independently enforced.

`ApiSecurity::establishSession()` is a future callback integration point accepting a server-received token pair. It verifies identity before storing anything, regenerates ID/CSRF and stores `SessionTokens` server-side. It does not authenticate passwords or expose an endpoint. Token objects expose explicit server-only accessors, return empty JSON and redact debug output. Never log session serialization or manually return token accessor values.

The file handler uses Git-ignored `.runtime/sessions`, outside `public/`, created with mode 0700 where POSIX modes apply. On Windows, use PowerShell 7 to provision private ACLs before Auth use:

```powershell
.\scripts\secure-session-storage.ps1
# When PHP runs under another account, supply that account's SID:
# .\scripts\secure-session-storage.ps1 -PhpAccountSid '<PHP-service-account-SID>'
```

The script restricts only the session directory to the PHP/deploying account, SYSTEM and Administrators. Directory/file ACL checks and subsequent session tests passed locally. Do not serve the repository root or publish session backups. Other handlers and multi-instance shared storage require a separate review rather than an implicit configuration change.

Refresh tokens are stored server-side. Near access-token expiry, the server refreshes the pair and remotely verifies the new access token; successful rotation replaces both token state and the cached principal. Transient verifier failures return 503 while retaining server-held refresh credentials; explicit upstream rejection erases the pair and rotates ID/CSRF. Logout attempts remote revocation and always clears the local session. There is no separate remember-me or MFA flow.

Supabase JWTs can remain valid until expiry after remote sign-out. Online user verification is not a guarantee that its `session_id` still exists. Strict revocation will require reviewed session-liveness checks and remote refresh-session revocation. Email ownership confirmation is also separate from verifying token identity and belongs to the future login policy.

## CSRF, guards and errors

Routes are authenticated by default. Registered mutations require `X-CSRF-Token`; body-only `_csrf` is rejected. `Sec-Fetch-Site: cross-site` mutations are rejected even with a token. CSRF values are 32 random bytes encoded as 64 lowercase hex characters, session-bound, checked with `hash_equals`, and rotated after 30 minutes, regeneration or explicit rotation. Future login/refresh/logout integrations must use these lifecycle primitives.

Missing, malformed, expired or unverified credentials return `AUTHENTICATION_REQUIRED` (401); provider/network failures return generic `AUTH_VERIFICATION_UNAVAILABLE` (503), never a context. CSRF remains `CSRF_INVALID` (403). Errors preserve the JSON contract/no-store behavior. Unexpected failures use fixed 500 output and a constant log message, without upstream bodies, tokens or traces.

MeroApi already clears its cached CSRF value after a rejection and obtains a new one on the next explicit request. Mutations are not retried automatically. No frontend code or visual behavior changed.

## Mandatory future migration conventions

- UUID ownership referencing `auth.users(id)`, indexed owner columns, and explicit deletion/history-retention decisions.
- RLS on every exposed application table; anonymous access denied unless a concrete public-data requirement is reviewed.
- Explicit least-privilege grants for implemented operations. No GRANT ALL or unrelated TRUNCATE/TRIGGER/MAINTAIN permissions; review default function EXECUTE grants too.
- Policies `TO authenticated` combined with `(select auth.uid()) = user_id` or equivalent parent ownership. Role membership alone is insufficient. Enforce ownership in server queries as well.

| Operation | Required policy condition |
| --- | --- |
| SELECT | Owner `USING` |
| INSERT | Owner `WITH CHECK` |
| UPDATE | Existing owner `USING`, resulting owner `WITH CHECK`, plus SELECT policy |
| DELETE | Owner `USING` |

- Child references, joins, views, Storage and RPCs must preserve ownership. Views should use `security_invoker`; functions should use invoker privileges unless a reviewed definer design is required.
- Cross-user tests must cover anonymous denial; A/B isolation for each CRUD operation; owner reassignment; cross-owner references; permitted owner behavior; and RPC/view isolation. Check grants and policies together, including operations that deny access by affecting zero rows.
- Ordinary operations use publishable keys and the verified user's token. No service-role/secret-key bypass, editable metadata authorization or client-authoritative balance. Review JWT freshness before future app-metadata role decisions.

This document installs no policy. Follow [migration workflow](supabase-migrations.md) and review [existing advisor findings](supabase-advisor-review.md) before business data routes.

## Verification

```powershell
php tests/php/security-foundation-test.php
.\tests\php\security-http-test.ps1
php tests/php/api-foundation-test.php
php tests/php/reports-ui-test.php
php tests/php/supabase-environment-test.php
php tests/php/supabase-transport-test.php
node --test tests/js/api-client.test.js
```

The HTTP test uses PowerShell 7, briefly owns loopback port 59430, stops only its PHP processes and writes ignored runtime logs. Tests cover UUIDs, verifier rejection, spoofing, persisted private credentials, expiry/regeneration/invalidation, ACLs, CSRF, error privacy and unchanged previews. No live sign-in or hosted mutation is performed.

Official references: [Auth sessions](https://supabase.com/docs/guides/auth/sessions), [server-side Auth](https://supabase.com/docs/guides/auth/server-side/advanced-guide), [RLS guidance](https://supabase.com/docs/guides/database/postgres/row-level-security).
