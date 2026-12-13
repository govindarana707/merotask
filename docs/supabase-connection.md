# Supabase connection architecture

## Scope and configuration

Core PHP remains server-rendered. The connection foundation adds no application tables, authentication flow, business handlers or UI persistence. The legacy MySQL connector and schema remain separate and unchanged.

`config/supabase.php` reads only the explicitly selected environment file and returns `SupabaseHttpClient`, without changing process settings. `MEROTASK_ENV=hosted` (the backward-compatible default) reads `.env`; `MEROTASK_ENV=local` reads `.env.local`. Process settings take precedence, and there is no fallback between files. The existing MySQL bootstrap remains separate. It requires `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY`; missing settings raise `CONFIG_MISSING`, invalid settings raise `CONFIG_INVALID`, and invalid/unsafe environment selection raises `ENVIRONMENT_INVALID`, without echoing values. Hosted config requires the exact MeroTask HTTPS origin. The key must have the modern `sb_publishable_` prefix and a 20–200 character URL-safe suffix. This validates format, not validity or project membership; connectivity checks confirm acceptance. Legacy JWT API keys and secret keys are rejected.

The configured origin and environment selection are trusted deployment configuration, never request input. Hosted mode enforces HTTPS. Only explicitly selected local mode with `APP_ENV=development` permits literal `http://127.0.0.1:59421`; alternate ports, host aliases, other loopback addresses and hosted URLs are rejected there. Keep `.env`, `.env.local` and `.env.cli` out of Git, use deployment secret/environment management, restrict filesystem access and serve only `public/`. See [migration/environment workflow](supabase-migrations.md).

## Request boundary

```php
$supabase = require __DIR__ . '/../config/supabase.php';
$response = $supabase->request('GET', '/auth/v1/settings');
// $response->status is the HTTP status; $response->data is decoded JSON.
```

`request($method, $path, $body = null, $accessToken = null, $query = [])` supports GET, HEAD, POST, PUT, PATCH and DELETE. Paths must be literal absolute paths under the configured origin; full URLs, scheme-relative URLs, encoded path characters, traversal, backslashes, embedded query strings and control characters are rejected. Pass query values through `$query` for RFC 3986 encoding. Application repositories must select paths and enforce ownership; do not expose this client as an unrestricted browser proxy.

Non-null request bodies are JSON encoded and cannot accompany GET/HEAD. The publishable key is sent only as `apikey`; an optional user JWT is sent as `Authorization: Bearer ...`. JWT syntax checking here prevents header injection; it does not validate identity or claims. The token applies only to that request. No service-role or secret-key path exists.

cURL verifies certificates and hostnames, permits HTTPS only in hosted mode (HTTP only at the validated local development origin), disables redirects and verbose output, and uses fixed 5-second connection/15-second total timeouts. Redirects fail without following Location, so credentials cannot be forwarded to a different origin. TLS verification flags remain enabled in both modes. Requests are not retried; future mutations must implement server-side idempotency. The transport interface is a trusted test seam, not an application input.

Successful JSON responses retain HTTP status and decoded data (objects as associative arrays). JSON media types, including `application/*+json`, are accepted. HEAD, 204 and 205 return null data. Other empty, malformed or non-JSON success responses raise `INVALID_RESPONSE`. JSON null is a valid response.

## Failures and logs

`SupabaseException::details()` returns locally defined `code`, generic `message` and nullable `http_status`. Codes include `CURL_UNAVAILABLE`, `REQUEST_INVALID`, `TIMEOUT`, `NETWORK_ERROR`, `REDIRECT_BLOCKED`, `HTTP_ERROR` and `INVALID_RESPONSE`, plus configuration errors. Non-2xx responses retain status but discard all upstream bodies, including validation details. A future endpoint must map these failures into the existing `ApiResponse` contract and provide its own safe field validation; do not return arbitrary upstream errors or raw exception traces.

Request failures log only the local error code and numeric HTTP status. No URLs, queries, keys, tokens, cURL error strings, upstream headers or request/response bodies are logged. Debug output redacts configuration keys. Successful decoded data can contain tokens when future Auth endpoints are used: callers must never log or blindly forward it. Configuration loading does not log credential values. Keep PHP `display_errors` disabled in deployment and do not enable verbose HTTP tracing.

## Future authentication and persistence

Keep browser requests on the same origin through `MeroApi` and implemented PHP handlers. Retain mutation CSRF checks and the documented JSON/event contract in [AJAX architecture](ajax-architecture.md). The [security foundation](security-foundation.md) now supplies verified UUID contexts, a private token/session lifecycle and fail-closed guards; no business data or login flow is connected.

A future Auth service must integrate the verified session-establishment primitive, refresh/revoke safely and implement confirmation/recovery callbacks with allowlisted redirects. Token storage and lifecycle primitives exist, but no Auth endpoints or refresh flow are implemented. Configure and verify hosted Auth URLs, email/provider settings and rate limits before enabling forms.

Ordinary user requests should use the publishable key plus the verified user's access token so PostgreSQL RLS applies. Future migrations must define UUID ownership referencing `auth.users`, explicit grants, indexed owner columns and per-user policies (`USING` and `WITH CHECK`); include parent ownership for child rows and test cross-user denial. Transactions/idempotency for points and redemptions belong in reviewed database operations. Never use user-editable metadata for authorization or privileged keys to bypass ownership.

## Verification and official references

`php tests/php/supabase-transport-test.php` runs deterministic tests with a fake transport, including TLS/redirect/timeouts option checks, JSON handling, status mapping, injected timeout/network failures and log redaction. `php tests/php/supabase-environment-test.php` verifies environment selection, production/loopback guards, hosted identity and no fallback. They make no network requests. `php tests/php/supabase-connection-check.php --environment=hosted` (or `--environment=local`) is an explicit CLI-only check that makes exactly one read-only request and prints no response body. Fake transport tests verify timeout classification; hosted checks exercise real cURL/TLS, not a live timeout scenario.

- [Supabase API keys](https://supabase.com/docs/guides/getting-started/api-keys)
- [Server-side authentication](https://supabase.com/docs/guides/auth/server-side)
- [Row Level Security](https://supabase.com/docs/guides/database/postgres/row-level-security)
- [Changelog](https://supabase.com/changelog)
