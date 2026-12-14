# Reports UI foundation

Current implementation: [saved reports](reports-backend.md) supersedes the preview-only behavior below. Existing visuals are retained; metrics, snapshots and PDF downloads are connected.

Open `index.php?page=reports` from the application's public root. Reports follows Shop in shared navigation and reuses the sticky header, footer, design tokens, controls, icons, native modal dialogs and dropdown handling. No design-system changes are required.

## Preview behavior

- Six cards open the same generation dialog with a selected type: Daily, Weekly, Monthly, Loyalty Points, Recurring Tasks and Custom.
- Five server-rendered sample records are explicitly marked as preview-only. Search by title, type and reporting month combine without navigation. Period filters include every month overlapped by a report.
- Daily reports select a date; weekly reports select any date in a Monday–Sunday week; monthly, LP and recurring reports select a month; custom reports require ordered start/end dates.
- Generate Report adds an in-memory sample record and opens its preview. Navigation or reload discards it. It creates no PDF, database entry, local/session storage or application mutation event, and makes no API requests.
- Each report type has its own illustrative metrics and detail rows. These fixtures are unrelated to actual application activity and are not calculations for the selected period.
- View opens an A4-style, responsive sample document. Download and WhatsApp Share announce that they are unavailable. Overflow exposes a reserved secondary-actions notice.
- Dialogs support Escape, constrained Tab navigation and focus restoration. All timestamps are ISO UTC in fixtures/state and displayed in Asia/Kathmandu. Reporting dates represent Kathmandu calendar dates.
- Empty and no-results states are distinct. JavaScript is required for interactions; the sample table remains server-rendered.

## Future backend and sharing requirements (not implemented)

1. Generate PDFs server-side from verified application records, with authoritative reporting periods and calculations. Select a PDF dependency only in that implementation task.
2. Require authentication and ownership for every report generation, listing, storage, retrieval and download operation. Verify CSRF for mutations and follow `ajax-architecture.md` response/idempotency conventions. No public report URLs or private data in public assets.
3. Store reports securely with owner-scoped metadata and access-controlled file retrieval. Downloads should return PDF content with meaningful, sanitized filenames such as `merotask-weekly-2026-12-07-to-2026-12-13.pdf`.
4. Before any sharing, show the report scope and obtain explicit user confirmation to share personal data. Detect `navigator.share` and `navigator.canShare({ files })` in a secure context and invoke file sharing from a user gesture.
5. Offer WhatsApp through the native share sheet when the device supports PDF file sharing and has a compatible app. The browser cannot guarantee a WhatsApp target or delivery; do not report delivery as successful.
6. When file sharing is unsupported, offer an authenticated PDF download and instructions for manual attachment. Do not substitute public report links or put personal report data in URL query strings.

No PDF generation, report persistence, authentication, scheduling, WhatsApp API or other backend features are included in this micro-task.

## Focused verification

Run `php tests/php/reports-ui-test.php` for fixture calendar boundaries and server-rendered structure. Run `node --check public/assets/js/reports.js` and PHP syntax checks for changed PHP files. Browser verification covers cards, combined filters, no-results and empty states, date validation, distinct previews, temporary records, unavailable actions, dialogs, shared routes and layout widths of 360, 390, 768, 1024 and 1440px. No browser-testing dependency is added to the project.
