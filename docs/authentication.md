# Authentication

Login, registration and logout use the existing UI and same-origin CSRF-protected `POST auth/login`, `auth/register` and `auth/logout` handlers. `app/Support/Auth.php` calls Supabase Auth using the configured publishable key. Passwords and token pairs are never returned to the browser or logged. Full name is display metadata only; authorization uses the Supabase-verified UUID.

Application pages require a verified server-held session. Login remotely verifies the access token, then stores the verified principal with a fingerprint of that exact token in the private PHP session. Warm protected requests reuse this context without repeating `/auth/v1/user`; PHP still refreshes expiring tokens server-side and verifies each replacement token before use, retaining the existing CSRF token during refresh. Login rotates the session ID and CSRF token. Logout attempts to revoke the current Supabase refresh session and always clears the local session; its response reports whether remote revocation succeeded. Existing access JWTs can remain valid until expiry. No browser storage is used.

Hosted MeroTask email confirmation was disabled on 2026-12-14 by explicit owner choice so registration works without SMTP. Registration is open to anyone who can reach the application; this is not an invite-only restriction. Before public deployment, revisit signup access, email confirmation, SMTP and recovery. Password recovery and persistent remember-me are not implemented. Sessions expire after 30 minutes idle or 8 hours absolute.

HTTPS remains mandatory for the hosted Supabase API. Browser cookies may use HTTP only with explicit `APP_ENV=development` on loopback, independently of the selected Supabase backend. Production requires HTTPS/Secure cookies. The MeroTask-only Apache sample sets this development flag; reload Apache after installing it. Keep the repository deny rule and `public/` document root. Existing hosted `.env` is unchanged.

For isolated local testing:

```powershell
$env:MEROTASK_ENV='local'
$env:APP_ENV='development'
php -S 127.0.0.1:59431 -t public
```

`tests/php/auth-workflow-test.ps1` starts/stops its own loopback server, registers a uniquely named local disposable Auth account, checks protected SSR, logout, invalid password, login, CSRF rejection and response privacy. It retains the test account and creates no application records. Local Auth confirmations must be disabled for this test.

Other application screens still contain fictional fixtures until their feature is connected. A successful login does not imply those controls save data. The potentially exposed administrative CLI token is an owner-accepted temporary risk; revoke/rotate it before production. It is not used by application Auth.

References: [password Auth](https://supabase.com/docs/guides/auth/passwords), [sessions](https://supabase.com/docs/guides/auth/sessions), [sign-out](https://supabase.com/docs/reference/javascript/auth-signout).
