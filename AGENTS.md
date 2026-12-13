# Project guidance

- Keep this project in Core PHP with MySQL, HTML, CSS, and vanilla JavaScript.
- Avoid frameworks and dependencies unless a concrete requirement needs them.
- Read relevant files before changing them and keep changes focused.
- Keep database timestamps in UTC; convert to `Asia/Kathmandu` only for display.
- Use PDO prepared statements for database queries and keep credentials out of version control.
- Run PHP syntax checks and the narrowest relevant verification after PHP changes.
- Read and comply with `UI-UX.md` for every frontend task. Treat it as the visual source of truth and do not modify it without owner approval.
- Keep pages server-rendered; use the shared `MeroApi` Fetch client only for implemented same-origin handlers.
- Require authenticated ownership checks for data routes and CSRF verification for every state-changing API request. Never simulate successful persistence or store application data in browser storage.
- Return the documented JSON response contract and emit application update events only after a server-confirmed mutation.
- Follow `docs/ajax-architecture.md` for API integration and idempotency conventions.
