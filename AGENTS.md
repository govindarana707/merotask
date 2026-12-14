# Project guidance

- Prioritize working personal-use features and focused primary-workflow checks. Follow `docs/development-strategy.md`; defer non-blocking advisor, Edge Runtime and CLI wrapper work. Do not repeat broad foundation audits for routine feature changes.

- Keep this project in Core PHP with Supabase/PostgreSQL, HTML, CSS, and vanilla JavaScript. Preserve legacy MySQL files until explicitly reconciled.
- Avoid frameworks and dependencies unless a concrete requirement needs them.
- Read relevant files before changing them and keep changes focused.
- Keep database timestamps in UTC; use the user's configured timezone (default `Asia/Kathmandu`) for schedule boundaries and display. Preserve each generated task's original scheduled date and captured deadline timezone.
- Use the PHP Supabase HTTP client with publishable keys and user access tokens for ordinary requests. Use PDO prepared statements for any direct database queries. Keep credentials out of version control and never use privileged keys for ordinary user operations.
- Run PHP syntax checks and the narrowest relevant verification after PHP changes.
- Read and comply with `UI-UX.md` for every frontend task. Treat it as the visual source of truth and do not modify it without owner approval.
- Keep pages server-rendered; use the shared `MeroApi` Fetch client only for implemented same-origin handlers.
- Require authenticated ownership checks for data routes and CSRF verification for every state-changing API request. Never simulate successful persistence or store application data in browser storage.
- Use the Supabase-verified UUID request context for authorization; never trust bare session/user IDs or editable metadata. Follow `docs/security-foundation.md` for session/token handling and migration security conventions.
- Return the documented JSON response contract and emit application update events only after a server-confirmed mutation.
- Follow `docs/ajax-architecture.md` for API integration and idempotency conventions.
