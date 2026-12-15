# AJAX architecture

MeroTask remains a server-rendered PHP application. The shared API client uses the native Fetch API for same-origin asynchronous operations where they keep remote data reads out of the initial document response; it does not replace page navigation or create persistence for preview-only modules.

PHP now has an independent server-side [Supabase connection foundation](supabase-connection.md). No business route or authentication flow uses it yet. Future handlers must retain this document's response, CSRF, ownership and idempotency requirements.

## Request lifecycle

1. `document-head.php` provides the API URL through `meta[name="api-base-url"]` using `app_url()`, so the same setup works at the site root and from a project subdirectory.
2. `api-client.js` builds a same-origin request to `public/api.php?route=<route>`, sends same-origin cookies, and requests JSON.
3. GET query values are supplied with `MeroApi.get(route, { params })`. Mutations use `MeroApi.post`, `patch`, `put`, or `delete`. Plain object bodies are JSON encoded. `FormData` bodies keep the browser-generated content type and are suitable for future POST uploads.
4. Mutation requests first obtain a session token from the implemented `GET ?route=csrf` endpoint, then send it in `X-CSRF-Token`. Tokens are held only in JavaScript memory; there is no automatic retry.
5. PHP parses JSON and URL-encoded bodies. PHP's native multipart parsing is available for POST via `$_POST` and `$_FILES`; multipart PATCH/PUT parsing is not provided.
6. API handlers return an `ApiResponse`. The client validates the response contract and rejects HTTP, malformed-response, timeout, cancellation, and network failures as `MeroApi.ApiError`.

The client uses a 15-second timeout by default; pass `timeoutMs: 0` to disable it or an `AbortSignal` to cancel. A cancelled request is not retried. `createLatestRequest()` aborts an older read and reports a stale result so it cannot overwrite newer UI state.

## Routes and response contracts

Routes are registered in `app/Api/routes.php` and addressed as `api.php?route=<route>`. Supported methods are GET, POST, PATCH, PUT, and DELETE. Unknown routes return 404; unsupported methods return 405 and an `Allow` header. The router requires authentication for registered routes by default and checks CSRF tokens for every registered non-GET route.

Success response:

```json
{
  "success": true,
  "message": "Operation completed successfully.",
  "data": {}
}
```

Error response:

```json
{
  "success": false,
  "message": "Please correct the highlighted fields.",
  "code": "VALIDATION_ERROR",
  "errors": {
    "name": ["Task name is required."]
  }
}
```

Validation errors use HTTP 422 and field-name keys whose values are arrays of messages. Other common codes are `INVALID_JSON` and `INVALID_JSON_SHAPE` (400), `UNSUPPORTED_MEDIA_TYPE` (415), `AUTHENTICATION_REQUIRED` (401), `CSRF_INVALID` (403), `API_NOT_FOUND` (404), `METHOD_NOT_ALLOWED` (405), and `INTERNAL_ERROR` (500). Internal failures are logged without returning exception details, SQL errors, or stack traces. Responses are `no-store`; no cross-origin access is enabled.

## Security and identity

Login, registration, and logout use public (authentication-exempt), CSRF-protected POST handlers under `auth/`. Application pages require the verified session. See [authentication](authentication.md); earlier foundation-only scope statements below are historical.

The CSRF endpoint uses a dedicated project/environment session with strict cookie-only IDs, HttpOnly, SameSite=Lax and base-path cookie scope. Hosted session operations require HTTPS/Secure cookies; explicit loopback development mode permits HTTP. Private storage, expiry, regeneration and rotation are described in [security foundation](security-foundation.md). Mutations require the header token; body-only tokens and browser cross-site mutations are rejected.

The CSRF endpoint creates or reuses a token in the dedicated project/environment session. Protected routes require a server-held token verified through Supabase Auth and expose the validated UUID via `$request->user()->id`. Bare integer/UUID session identities, client owner fields and editable metadata never authenticate a request. Authentication failures return 401; temporary verification failures return generic 503. Business-data handlers must retain ownership checks and RLS. Do not register public business routes or put credentials/tokens/trusted balances in client code. Token objects redact JSON/debug output, and unexpected failures use fixed error output/log messages.

## Shared UI and events

`async-ui.js` is loaded once by the shared document head and exposes:

- `MeroUi.withFormSubmission()` and `withButtonLoading()` for duplicate submission prevention and cleanup in `finally`.
- `showFieldErrors()` / `clearFieldErrors()` for accessible field-level validation; `showRequestError()` routes validation details to fields and other failures to an announced toast.
- `showToast()` for text-only, screen-reader-announced notifications.
- `setComponentLoading()`, `renderEmptyState()`, and `renderLoadError()` for component states. Retry callbacks should only repeat safe reads.

`MeroApi.on(name, listener)` and `MeroApi.emit(name, detail)` provide in-page component events. Emit only after the server confirms a mutation; the client does not emit events automatically. Suggested event names are `task:created`, `task:updated`, `task:completed`, `task:deleted`, `recurring:updated`, `loyalty:updated`, `reward:updated`, and `reward:redeemed`.

Use `textContent` or escaped server-rendered output for user-controlled text. Keep form values intact on request failure and display validation errors without treating a failed request as success.

## Integration status

Implemented API endpoints:

| Method and route | Purpose |
| --- | --- |
| `GET api.php?route=csrf` | Create/reuse a session CSRF token for same-origin requests. |
| `GET api.php?route=dashboard/data` | Return the authenticated Dashboard's current tasks, categories, live points balance, configured timezone, and server-rendered data fragment. |

The Dashboard shell is server-rendered. Before each data load, it awaits the existing CSRF-protected `POST recurring/sync` endpoint to materialize scheduled occurrences through today in the user's configured timezone (default `Asia/Kathmandu`). The generator's cursor, row lock and unique occurrence constraint make refreshes and repeated logins safe. The clock reloads the page at the local day boundary, repeating this sequence for the next day. The authenticated `GET dashboard/data` remains read-only and returns regular tasks and generated occurrences together. Protected data continues to come from the verified session and owner-scoped Supabase queries; the shell uses loading states until current values arrive.

Reports also remains a UI-only preview. Its server-rendered fixtures, local filters and temporary sample records use no report API, persistence or mutation events. PDF generation, protected storage/downloads and user-confirmed native file sharing remain future work; see `reports-ui.md`.

Proposed endpoints, not implemented:

- `GET/POST/PATCH/DELETE tasks` for task retrieval, creation, updates, completion, and deletion.
- `GET recurring-tasks` and `POST/PATCH/DELETE recurring-tasks` for recurring templates and schedule management.
- `GET loyalty/balance` and `GET loyalty/transactions` for authoritative balances and history.
- `GET/POST/PATCH/DELETE rewards` and `POST redemptions` for catalog management and redemption requests.
- `GET/PATCH profile` and `GET/PATCH settings` for authenticated user data and preferences.

Do not wire a UI action until its authoritative handler, validation, authorization, and persistence behavior exist.

## Data integrity and idempotency

The server is authoritative for task status, user ownership, reward prices, balances, and redemption outcomes. Mutations should validate input and commit related changes transactionally. Task completion, Loyalty Points credits/debits, and reward redemptions need server-side idempotency keys or equivalent unique operation records so retries, duplicate clicks, and concurrent requests cannot apply an outcome twice. Never rely on client-provided balances, disable-only duplicate protection, or an emitted browser event for data integrity.

## Verification

Run the focused checks from the repository root:

```powershell
php tests\php\api-foundation-test.php
node --test tests\js\api-client.test.js
```

The API tests cover the router/security primitives and the client tests use controlled Fetch responses. They do not represent business endpoints or persistent module functionality.
