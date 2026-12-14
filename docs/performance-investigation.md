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

The browser permission gate denied the local origin; per the user's direction no browser-policy workaround was attempted. The hosted measurements below use the configured hosted Supabase origin and a valid server-side session in a read-only PHP profile. Browser rendering and post-change DevTools timings remain unverified.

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
| User-reported dashboard TTFB after sync requests were disabled | 1.38 s | Chrome DevTools, hosted configuration, before Dashboard shell change |
| Independent hosted dashboard HTTP profile before shell change | 1.489 s total / 1.482 s PHP | One authenticated request; category read 1,008 ms (DNS 35 ms, TCP 16 ms, TLS 720 ms, post-connect wait 237 ms), points balance 203 ms, tasks 205 ms; response body download was negligible |
| Hosted Dashboard data endpoint after shell change | 2.849 s without cached timezone; 14,623-byte rendered fragment | Authenticated in-process HTTP-client route profile against hosted Supabase; one task, zero categories, fresh balance and timezone returned. The missing session preference incurred a 1,479 ms settings request; subsequent setting reads in the same probe were 173–225 ms. This is data-ready latency, not initial document TTFB. |
| Hosted Dashboard data endpoint with cached timezone | 4 requests: 1.535–2.042 s; warm median 1.551 s | Authenticated in-process route profiles against hosted Supabase; task, category, live balance and timezone returned. First run was 2.042 s; following three runs were 1.614 / 1.535 / 1.551 s. |
| Hosted query profile after shell change | Settings 1,479 ms initially, then 173–225 ms; categories 182–225 ms; points balance 176–214 ms; tasks 278–379 ms | Three read-only rounds against hosted Supabase using one PHP client, so cURL reused its connection inside each profile process |
| Authenticated Dashboard shell with local Supabase | 5 warm requests: 9.0–10.0 ms total; median 9.8 ms, PHP 3.7 ms, Supabase 0 ms, session 0.5 ms | Local authenticated HTTP workflow with application data enabled; not a hosted latency measurement |

All protected page requests were made six times each in the local HTTP workflow: one initial request and five warm samples. The hosted profile confirms that remote data, not response-body transfer, dominated the prior Dashboard TTFB. The new hosted shell moves the three required live data reads (plus a timezone lookup on a new session) to a separate same-origin request; the authenticated local workflow measured a 9.8 ms warm shell median. The hosted data endpoint's warm median with a cached timezone was 1.551 s, and the first uncached run was 2.849 s. The complete dashboard data is therefore not ready in under 200 ms. Hosted Supabase response time is the main remaining bottleneck. The 1.38 s pre-change document TTFB and post-change asynchronous data latency are different stages and measurement paths, so they are not a direct like-for-like comparison.

The development-only `Server-Timing` instrumentation records total PHP time, session-open wait, Supabase request duration, and cURL DNS/TCP/TLS/first-byte/transfer phases when `APP_ENV=development`, `APP_TIMINGS=1`, and the request comes from loopback. It is disabled otherwise. Local server-side phases are measured; browser rendering and client-side JavaScript behavior still need manual browser verification.

## Changes and limits

- The Dashboard controller sends a read-only `GET dashboard/data` after rendering its authenticated shell. The endpoint returns freshly queried task, category, points, and timezone data and the existing server-rendered data fragment; it does not put stale financial or loyalty values in placeholders. Other pages retain their existing server-rendered data behavior.
- The page controller reuses the verified timezone preference for the current authenticated session and closes the lock before fetching page data. A first Dashboard data request resolves and stores a missing preference after its remote read, then confirms the session still belongs to the same user. It reuses one client for authentication and all data reads.
- API routing shares one client across authentication and handlers, releasing the session lock before ordinary handlers but retaining it for import preview/confirmation, which write to session state.
- The controller continues serving account data. It avoids unused category and loyalty-ledger reads while keeping the displayed balance live. Automatic synchronization is off until an unfinished workflow opts in.
- Supabase transport telemetry and per-request cURL handle reuse help separate local DNS/TCP/TLS costs from provider response time. Per-request pooling does not survive PHP request teardown.

Authenticated local HTTP login, session persistence, page navigation, application data workflows, logout and signed-out redirect are verified. The hosted endpoint returned successful authenticated reads and rendered data. Browser cold loads, rendered UI behavior, and actual DevTools Network timings remain unverified due to the browser permission restriction. Manual verification: sign in at the authorized app origin, open DevTools Network, enable Preserve log and Disable cache, reload Dashboard, and compare the document TTFB with the `dashboard/data` request's completion time. Confirm the task summary and live LP balance appear after the data response, no recurring/loyalty sync requests occur during navigation, and logout redirects to login.
