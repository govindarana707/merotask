# Performance investigation

Date: 2026-12-14

## Findings

- The supplied browser waterfall showed a 4.69 s dashboard document, 2.89 s recurring sync, 3.07 s loyalty sync, and cached CSS/JavaScript at 0 ms. This points to server work and unnecessary background requests rather than static asset download time.
- A protected session now reuses the server-held `AuthenticatedUser` only while its token fingerprint and expiry match the stored access token. Login establishes the verified context; token refresh still calls Supabase Auth and verifies the replacement token. Session idle/absolute expiry and logout invalidation remain in effect. This removed the per-navigation `/auth/v1/user` request without trusting browser state or editable user metadata.
- Page data remains enabled (`config/features.php` has `application_data=true`). Category data is fetched only on dashboard, task, category, and recurring-task pages that use it. Other pages fetch only the current points column for the top-bar balance; the full transaction ledger is fetched on the Loyalty page. The balance remains queried on each rendered page and is not served from a stale cache.
- Automatic recurring and loyalty synchronization stays available through its existing handlers but is disabled in the rendered shell (`automatic_sync=false`). The shell requires an explicit page opt-in, and the current server pages do not opt in. The HTTP test confirms that rendered opt-in is false; it does not execute JavaScript, so an actual browser Network confirmation remains outstanding.
- API requests reuse the request's single Supabase client. `SupabaseCurlTransport` reuses a small set of cURL handles by method/body mode, allowing libcurl keep-alive reuse across multiple upstream calls in the same PHP request. The experiment showed a first call with DNS/TCP/TLS setup, followed by calls with those phases at 0 ms. PHP request teardown closes handles, so this cannot reuse TLS connections across separate page requests without longer-lived workers or infrastructure changes.
- Protected API handlers release the PHP file-session lock after authentication and CSRF checks, except the two-step import handlers that mutate session state. SSR also closes the lock before application-data reads. Local session-open wait measured about 0.4–0.6 ms in warm page runs.
- No Laragon/Apache bottleneck was found in configuration: `httpd.exe -t` reports `Syntax OK`, and the MeroTask vhost points to `public/`.

## Measurements

The user's initial browser measurements are the only browser baseline available. The browser permission gate denied the local origin; per the user's direction no browser-policy workaround was attempted. The post-change timings below are authenticated local HTTP measurements against the local Supabase stack, not browser measurements against the hosted endpoint, so they are not strictly apples-to-apples.

| Measurement | Result | Conditions |
| --- | ---: | --- |
| Supplied dashboard document | 4.69 s | Authenticated browser, before changes |
| Supplied recurring sync | 2.89 s | Authenticated browser, before changes |
| Supplied loyalty sync | 3.07 s | Authenticated browser, before changes |
| Warm authenticated dashboard | 5 requests: 23.7–24.5 ms total; median 24.1 ms, PHP 19.3 ms, Supabase calls 15.8 ms | Local authenticated HTTP workflow; `APP_TIMINGS=1`; application data enabled |
| Warm authenticated tasks | 5 requests: 21.8–27.7 ms total; median 22.8 ms, PHP 18.3 ms, Supabase calls 14.7 ms | Same workflow and session |
| Warm authenticated loyalty page | 5 requests: 13.0–18.3 ms total; median 13.4 ms, PHP 10.0 ms, Supabase calls 6.8 ms | Full ledger page |
| Warm authenticated categories / recurring / reports / settings / shop | Median totals 17.6 / 26.7 / 18.8 / 14.0 / 20.6 ms | Five warm requests per page; each median PHP 9.4–22.5 ms |
| Warm authenticated navigation auth checks | 40 warm page requests, zero `/auth/v1/user` checks | Login was already established; session token had not reached refresh window |
| Local auth workflow | Registration, login, session persistence, protected reads/mutations, logout and signed-out redirect passed | Auth workflow script exercised local Supabase Auth and app data; browser JavaScript is not executed |
| cURL connection reuse | First request: DNS 39.6 ms, TCP 14.3 ms, TLS 579.3 ms; following same-request calls: DNS/TCP/TLS 0 ms, about 207 ms total each | Three read-only Supabase settings requests through one client/transport; upstream response time varied |

All protected page requests were made six times each in the local HTTP workflow: one initial request and five warm samples. The post-change warm dashboard median is about 195 times faster than the supplied 4.69 s browser document when comparing raw duration, but this ratio is only directional because the environments and measurement tools differ. Warm local server timings show remaining application-data work: dashboard and recurring pages have the largest observed Supabase time (15.8 ms and 19.2 ms respectively). The local settings cURL experiment is separate and is not an authenticated page or either sync route.

The development-only `Server-Timing` instrumentation records total PHP time, session-open wait, Supabase request duration, and cURL DNS/TCP/TLS/first-byte/transfer phases when `APP_ENV=development`, `APP_TIMINGS=1`, and the request comes from loopback. It is disabled otherwise. Local server-side phases are measured; browser rendering and client-side JavaScript behavior still need manual browser verification.

## Changes and limits

- The page controller caches the verified timezone preference for the current authenticated session and closes the lock before fetching page data. It reuses one client for authentication and all data reads.
- API routing shares one client across authentication and handlers, releasing the session lock before ordinary handlers but retaining it for import preview/confirmation, which write to session state.
- The controller continues serving account data. It avoids unused category and loyalty-ledger reads while keeping the displayed balance live. Automatic synchronization is off until an unfinished workflow opts in.
- Supabase transport telemetry and per-request cURL handle reuse help separate local DNS/TCP/TLS costs from provider response time. Per-request pooling does not survive PHP request teardown.

Authenticated local HTTP login, session persistence, page navigation, application data workflows, logout and signed-out redirect are verified. Browser cold loads, rendered UI behavior, and actual DevTools Network confirmation that the disabled sync JavaScript sends no requests remain unverified due to the browser permission restriction. Manual browser steps: open the local app after its origin is authorized; in DevTools Network enable Preserve log and Disable cache; sign in, reload, then visit Dashboard, Tasks, Categories, Loyalty, Recurring Tasks, Reports, Settings, and Shop; confirm no recurring/loyalty sync requests occur during navigation; finally sign out and confirm the dashboard redirects to login.
