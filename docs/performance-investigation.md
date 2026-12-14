# Performance investigation

Date: 2026-12-14

## Findings

- The measured delay is dominated by work on the server and upstream requests, not by cached static assets. The supplied Network sample reports a 4.69 s dashboard document, recurring and loyalty syncs at 2.89 s and 3.07 s, and cached CSS/JavaScript at 0 ms.
- Protected page requests verify the stored access token against Supabase Auth. A token within 30 seconds of expiry is refreshed first and then verified, so that boundary legitimately uses two Auth requests. Warm tokens do not refresh, but each protected request still performs one online user verification. This online check is retained to preserve the current authentication contract.
- Before the existing uncommitted performance edits, the page controller loaded timezone settings, categories, the full loyalty ledger, and page-specific data in series. Some views only need a category picklist or the current top-bar balance, yet the controller loaded categories on every view and fetched every loyalty transaction to compute that balance. These sequential requests and oversized ledger responses add latency to document TTFB.
- The existing app-shell implementation invoked recurring sync immediately on page load, then loyalty sync sequentially, repeated every minute, and reloaded the document when results changed. The supplied 2.89 s and 3.07 s sync durations therefore delayed background work and caused avoidable server load/navigation. Recurring sync also reads settings and routines before making a sequential RPC for each routine; loyalty sync makes an RPC and then reads the transaction ledger. The app shell now requires an explicit `automatic-sync-enabled=true` page opt-in before it can start; the server rendered pages do not enable it by default. The sync handlers remain available for future activation.
- PHP's file-backed session lock remained held through authenticated API handlers. Slow upstream work could therefore block another request using the same session. The router now closes the session after authentication and CSRF validation, before invoking the handler. Session values remain readable for the request, while concurrent requests can proceed.
- No repeated refresh was found on the normal warm-token path. A single protected dispatch performs one user verification; the extra call occurs only when refreshing an expiring token. No Laragon/Apache bottleneck was found in configuration: `httpd.exe -t` reports `Syntax OK`, and the MeroTask vhost points to `public/`.

## Measurements

The user's initial browser measurements are the only authenticated browser baseline available. The local browser origin was subsequently denied by its permission gate, so authenticated cold/warm browser runs and login/logout flows could not be repeated. No browser-policy workaround was attempted.

| Measurement | Result | Conditions |
| --- | ---: | --- |
| Supplied dashboard document | 4.69 s | Authenticated browser, before changes |
| Supplied recurring sync | 2.89 s | Authenticated browser, before changes |
| Supplied loyalty sync | 3.07 s | Authenticated browser, before changes |
| Local public login document, first sample | 412.8 ms total; `Server-Timing: php;dur=409.13` | HTTP 200; cold local request |
| Local public login document, subsequent samples | 5.2 ms and 3.5 ms total | HTTP 200; warm Apache/PHP |
| Local CSRF API, repeated samples | 68.7 ms then 8.3 ms total | HTTP 200; first session creation then warm request |
| Local dashboard/tasks/categories/shop without a session | 7.6–8.8 ms total | HTTP 302 to login; not an authenticated-page comparison |
| Supabase settings connectivity check | 2,348.9 ms wall time | One read-only HTTP 200 request plus PHP CLI startup; no response data emitted |
| Supabase settings cURL request | 1,226 ms total: DNS 41 ms, TCP 14 ms, TLS 587 ms, post-connect wait to first byte 569 ms, transfer 0.3 ms | One additional read-only HTTP 200 request; development timing instrumentation enabled |

Local HTTP measurements used `curl.exe --resolve merotask.test:80:127.0.0.1`; sandbox DNS could not resolve the Laragon host alias directly. TCP connect was about 1.1–1.6 ms for the local requests. There is no TLS phase for the local HTTP vhost. The first Supabase CLI check includes PHP process startup; the second request's cURL timings separate connection setup from post-connect wait. This is one read-only settings endpoint sample, not an authenticated page or the sync routes.

The development-only `Server-Timing` instrumentation records total PHP time, session-open wait, Supabase request duration, and cURL DNS/TCP/TLS/first-byte/transfer phases when `APP_ENV=development`, `APP_TIMINGS=1`, and the request comes from loopback. It is disabled otherwise. Authenticated phase breakdowns still need to be captured in an approved browser session.

## Changes and limits

- `ApiRouter::dispatch()` releases the PHP session lock immediately after its security checks. Authentication still completes before any protected handler runs; mutations still complete CSRF validation first.
- `SupabaseCurlTransport` now contributes phase timings to development `Server-Timing` headers, allowing upstream connection setup to be distinguished from provider response time.
- The current worktree still contains separate uncommitted page-controller edits for application-data gating, one-per-session timezone preference caching, and session close before page data reads. They were preserved and excluded from the performance commits. In the working tree, application data is currently gated off; that temporary state is not included in the pushed changes.

Authenticated cold/warm comparisons, full browser Network inspection, working-session navigation, logout, and post-change Supabase/Auth timings remain unverified because the browser permission gate denied access to the local MeroTask tab. The local redirects cannot stand in for those checks. No performance claim for authenticated navigation is made from these unauthenticated samples.
