# MeroTask — UI/UX Design System

Version: 1.4 | Owner-approved dashboard reference, branding, compact sizing and global shell

## 1. Purpose
This document is the single source of truth for MeroTask's visual design. Read it before implementing or modifying any frontend page. Preserve existing functionality. The owner-approved dashboard reference at `docs/design/dashboard-reference.png` defines the dashboard composition and styling; the reference is reconciled here. Preserve the existing palette and component conventions where compatible.

## 2. Design principles
- Minimal personal productivity interface, not a generic analytics dashboard.
- Prioritize task content and direct actions over decoration.
- No sidebar, gradients, glassmorphism, decorative illustrations, oversized hero sections, excessive shadows or unnecessary icons.
- No task checkboxes or strike-through titles. Use explicit status actions.
- Use Core PHP templates, shared CSS and vanilla JavaScript. Use existing assets where possible.

## 3. Design tokens
Use shared CSS custom properties; never scatter hardcoded values across pages. Dashboard-specific tints derive from the existing pending, danger and completed semantic colors.

```css
:root {
  --color-primary: #166534;
  --color-primary-hover: #14532d;
  --color-primary-soft: #eaf4ed;
  --color-bg: #f8faf9;
  --color-surface: #ffffff;
  --color-text: #17211b;
  --color-muted: #526159;
  --color-border: #dce3df;
  --color-control-border: #87968d;
  --color-pending: #854d0e;
  --color-pending-bg: #fef3c7;
  --color-progress: #1e40af;
  --color-progress-bg: #eff6ff;
  --color-completed: #166534;
  --color-completed-bg: #eaf4ed;
  --color-danger: #991b1b;
  --color-danger-bg: #fef2f2;
  --color-dedication-heart: #9c6570;
  --font-family: Inter, system-ui, -apple-system, sans-serif;
  --font-size-root: 16px;
  --font-size-small: 11px;
  --font-size-meta: 11px;
  --font-size-body: 13px;
  --font-size-control: 12px;
  --font-size-navigation: 13px;
  --font-size-task: 13px;
  --font-size-section: 16px;
  --font-size-page: 22px;
  --font-size-statistic: 28px;
  --font-weight-medium: 500;
  --font-weight-semibold: 600;
  --line-height-body: 1.4;
  --space-1: 3px;
  --space-2: 6px;
  --space-3: 9px;
  --space-4: 12px;
  --space-5: 16px;
  --space-6: 20px;
  --space-8: 26px;
  --radius-control: 6px;
  --radius-panel: 12px;
  --header-height: 60px;
  --content-max-width: 1440px;
}
```

Semantic colors are for status and feedback only. Use neutral surfaces for most content. Validate WCAG AA contrast in actual rendered states.

## 4. Typography
Use Inter consistently, with the system fallback if unavailable. Do not add a remote font dependency without approval.

| Role | Size | Weight | Line height |
|---|---:|---:|---:|
| Greeting | 22px | 500–600 | 1.2 |
| Section heading | 16px | 500–600 | 1.3 |
| Statistic | 28px | 500–600 | 1.2 |
| Task title | 13px | 500–600 | 1.3 |
| Body | 13px | 400–600 | 1.4 |
| Button / navigation | 13px | 500–600 | 1.4 |
| Metadata / status | 11px | 400–600 | 1.4 |

Use tabular numerals for clocks and statistics. Avoid bolding every label.

## 5. Shared application shell
- Top navigation, never a desktop sidebar.
- MeroTask wordmark at left with green "Mero" and dark "Task"; primary navigation in this order: Dashboard, Tasks, Recurring Tasks, Categories, Shop. Keep Loyalty Points and the Profile menu accessible, including Profile and Settings, with consistent outline icons.
- Use `public/assets/images/logo-icon.png` at approximately 24–26px beside the wordmark in the shared navigation. Keep the image's aspect ratio and use its transparent background.
- Use `public/assets/images/logo.png` on the login page when implemented, preserving its aspect ratio and transparent background; do not enlarge it beyond its natural size.
- The shared document-head partial builds favicon, stylesheet and script URLs with `asset_url()`. Use `asset_url()` for local assets and `app_url()` for application-root links so URLs work whether `public` is the web root or a subdirectory.
- Keep the shared top navigation sticky at the top with a solid surface, subtle bottom border and a light shadow only while scrolled. Keep dropdowns above page content and dialogs in the browser top layer.
- Use a shared, non-sticky footer on application pages: `© 2026 MeroTask`, the centered dedication “Designed with purpose, developed in remembrance of Sani.” preceded by a small outlined muted-rose heart, and an application version only when an existing reliable source provides it. Stack and center the footer sections on narrow screens.
- Profile menu at right with circular initial avatar, username and dropdown indicator. Profile, settings and sign-out actions remain demo-only until implemented.
- Active navigation uses a subtle green background or underline, consistently across pages.
- Center the main content with a maximum width of 1440px and compact desktop gutters.
- Use 16–20px section gaps and 12–16px panel padding. Prefer thin borders over shadows.
- Share header, footer if needed, buttons, form fields, badges, dialogs and feedback components through reusable templates and CSS.

## 6. Dashboard layout
1. Large greeting on the left and calendar date/live Kathmandu clock on the right of the same row. Keep the header free of subtitles and eyebrow labels.
2. Four-column summary row: Today's Progress occupies approximately 46%; Pending, Overdue and Completed divide the remaining width. Use pale amber, red and green semantic tints for the three summary cards. Do not add an In Progress summary tile.
3. Main content: a numbered Today's Tasks table on the left (approximately 60%) and compact Overdue Tasks and Upcoming Tasks panels stacked on the right (approximately 40%).
4. Today's Tasks table columns are serial number, task, status, action and overflow. Include a calendar heading icon, task count, Add Task action and lightly tinted table header. Secondary panels use semantic warning/calendar icons, task counts, due-date details and View All links.
5. Daily recurring tasks appear in Today's Tasks with a subtle repeat icon and Daily label. Do not add a separate dashboard recurring section.

Use actual database records outside explicitly scoped static-demo tasks. Today's progress = completed tasks due today / all tasks due today. When there are no tasks due today, show a neutral empty state instead of dividing by zero. Pending and Completed summary counts refer to today's tasks; Overdue counts all incomplete tasks past their due date. Overdue is not a stored status. Upcoming lists incomplete future-due tasks. Do not silently change due dates.

Live clock uses Asia/Kathmandu and updates each second without layout shifts. Update the date and greeting at day boundaries; refresh date-dependent task groups through existing data-loading logic. Server time remains authoritative for stored timestamps.

## 7. Task rows and actions
- In the dashboard table show serial number, bold keyboard-accessible task title, compact status badge, relevant start/completion time, contextual action and horizontal three-dot overflow. Do not show full descriptions in lists.
- Task title is a keyboard-accessible control opening Task Details.
- Pending: Start. In Progress: Complete. Completed: View.
- Overflow menu contains applicable Edit, View, status changes and Delete actions. Confirm destructive actions.
- Keep button labels and widths consistent. No checkbox-based completion.
- Order Today's Tasks: In Progress, Pending, Completed; use stable ordering within each group. Overdue tasks: oldest due date first. Upcoming: nearest due date first.
- Use semantic badges with text, never color alone. Completed titles remain readable.
- Prevent duplicate requests while saving; show a loading state and restore controls on failure. Display errors without falsely updating task status.

## 8. Tasks page
Use the same shell, page heading, spacing and components as Dashboard. Provide Add Task, search, and All / Pending / In Progress / Completed filters. Support an Overdue filter for dashboard links and an Upcoming filter where needed. Show due date, status and actions. Use real records and meaningful empty states. No separate Task Management page.

## 9. Forms and Task Details
Use a shared dialog for Add, Edit and View, with a maximum width around 560px. On small screens use a viewport-fitting dialog with scrollable content.
- Add/Edit fields: title (required), description (optional multiline text), due date (required). New tasks default to Pending.
- Details: title, description, due date, status, created time, first-start time, completion time and chronological status history.
- Render descriptions as escaped plain text with preserved line breaks. Never inject untrusted HTML.
- Use explicit labels, inline validation, Cancel and Save actions. Keep entered values on recoverable errors.
- Dialogs support Escape, focus trapping and returning focus to the opener. Status changes use existing server-side rules and history recording.

## 10. Login and other pages
Login uses the same wordmark, palette, typography, form controls and button styles. Use a compact centered form, no decorative split-screen hero. Existing profile/settings screens must reuse the shared shell and components. Do not add features merely to fill space.

## 11. Component rules
- Primary buttons: solid green, white text. Secondary buttons: white surface, neutral border. Destructive actions: semantic red.
- Controls: minimum 36px desktop height and approximately 40px on mobile. Use visible keyboard focus outlines and distinct disabled/loading states.
- Icons: consistent Lucide-like outline style, generally 14–18px, with accessible names for icon-only controls. Reuse local icons or inline SVG rather than adding a dependency unnecessarily.
- Motion: short 120–180ms transitions for hover/focus only; honor prefers-reduced-motion.
- Feedback: consistent inline errors and success messages; no unnecessary toast spam.

## 12. Responsive behavior
| Width | Behavior |
|---|---|
| >= 1221px | Two-column dashboard; horizontal five-item navigation and four-column summary |
| 1024–1220px | Two-column dashboard; navigation may wrap to prevent header overflow |
| 768–1023px | Stack dashboard columns when needed; summary wraps naturally; navigation may wrap |
| < 768px | Single-column task sections; compact wrapping header navigation; greeting/date wrap; table rows reflow without horizontal page overflow |

At narrow widths, task rows wrap metadata and actions rather than causing horizontal page overflow. Desktop task table rows should remain approximately 48–56px tall. Test at 360, 390, 768, 1024 and 1440px. Preserve readable content at 200% zoom.

## 13. Implementation and consistency checks
- Read AGENTS.md and this document before frontend changes.
- Inspect existing CSS/templates; reuse components and tokens rather than creating page-specific duplicates.
- Keep shared tokens and component styles in shared CSS; avoid inline styling and one-off overrides.
- Preserve authentication, ownership checks, CSRF protection, database operations and status history.
- Verify loading, empty, error and populated states; keyboard navigation; dialog behavior; status actions; search and filters; live clock; responsive layout and contrast.
- Inspect actual rendered screenshots before declaring a visual task complete. Report untested states honestly.
- Commit each verified meaningful micro-task separately. Update this document only for approved design-system changes.

## 14. Reference and decisions
The owner-approved reference at `docs/design/dashboard-reference.png` takes precedence for dashboard proportions, header navigation, greeting, summary-card treatments, numbered task table, action buttons and secondary panels. Recurring Tasks is an approved navigation addition, and a Daily task appears inline in Today's Tasks. This document records those decisions; keep them consistent across the application.
