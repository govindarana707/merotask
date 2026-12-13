# MeroTask — UI/UX Design System

Version: 1.0 | Proposed implementation baseline

## 1. Purpose
This document is the single source of truth for MeroTask's visual design. Read it before implementing or modifying any frontend page. Preserve existing functionality. Do not introduce new colors, layouts, components or dependencies without a justified, owner-approved update to this document.

## 2. Design principles
- Minimal personal productivity interface, not a generic analytics dashboard.
- Prioritize task content and direct actions over decoration.
- No sidebar, gradients, glassmorphism, decorative illustrations, oversized hero sections, excessive shadows or unnecessary icons.
- No task checkboxes or strike-through titles. Use explicit status actions.
- Use Core PHP templates, shared CSS and vanilla JavaScript. Use existing assets where possible.

## 3. Design tokens
Use shared CSS custom properties; never scatter hardcoded values across pages.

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
  --font-family: Inter, system-ui, -apple-system, sans-serif;
  --space-1: 4px;
  --space-2: 8px;
  --space-3: 12px;
  --space-4: 16px;
  --space-5: 20px;
  --space-6: 24px;
  --space-8: 32px;
  --radius-control: 6px;
  --radius-panel: 10px;
  --header-height: 64px;
  --content-max-width: 1440px;
}
```

Semantic colors are for status and feedback only. Use neutral surfaces for most content. Validate WCAG AA contrast in actual rendered states.

## 4. Typography
Use Inter consistently, with the system fallback if unavailable. Do not add a remote font dependency without approval.

| Role | Size | Weight | Line height |
|---|---:|---:|---:|
| Page heading | 26px | 600 | 1.3 |
| Section heading | 18px | 600 | 1.4 |
| Statistic | 30px | 600 | 1.2 |
| Body / task title | 14px | 400–500 | 1.5 |
| Button / navigation | 14px | 500 | 1.4 |
| Metadata / status | 12–13px | 400–500 | 1.5 |

Use tabular numerals for clocks and statistics. Avoid bolding every label.

## 5. Shared application shell
- Top navigation, never a desktop sidebar.
- MeroTask text wordmark at left; Dashboard and Tasks links beside it.
- Profile menu at right with profile/logout actions where implemented. Preserve existing Profile and Settings routes if present; do not invent unfinished features or notification controls.
- Active navigation uses a subtle green background or underline, consistently across pages.
- Center the main content with a maximum width of 1440px and 24–32px desktop gutters.
- Use a 24px section gap and 16–24px panel padding. Prefer thin borders over shadows.
- Share header, footer if needed, buttons, form fields, badges, dialogs and feedback components through reusable templates and CSS.

## 6. Dashboard layout
1. Compact greeting row: greeting on left, live date and time on right. No large hero banner.
2. Summary row: Today's Progress is the largest element, followed by compact Pending, Overdue and Completed statistics. Do not add an In Progress summary tile.
3. Main content: Today's Tasks on the left (approximately 60%), Overdue and Upcoming on the right (approximately 40%). Use content-driven heights, not equal-height forced cards.
4. Add Task action in Today's Tasks heading. View All links in secondary sections lead to relevant Tasks filters.

Use actual database records, not demo data. Today's progress = completed tasks due today / all tasks due today. When there are no tasks due today, show a neutral empty state instead of dividing by zero. Pending and Completed summary counts refer to today's tasks; Overdue counts all incomplete tasks past their due date. Overdue is not a stored status. Upcoming lists incomplete future-due tasks. Do not silently change due dates.

Live clock uses Asia/Kathmandu and updates each second without layout shifts. Update the date and greeting at day boundaries; refresh date-dependent task groups through existing data-loading logic. Server time remains authoritative for stored timestamps.

## 7. Task rows and actions
- Show task title, compact status, relevant start/completion time and action. Do not show full descriptions in lists.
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
- Controls: minimum 36px desktop height; aim for 44px touch targets on mobile. Use visible keyboard focus outlines and distinct disabled/loading states.
- Icons: consistent Lucide outline style, generally 16–20px, with accessible names for icon-only controls. Reuse local icons or inline SVG rather than adding a dependency unnecessarily.
- Motion: short 120–180ms transitions for hover/focus only; honor prefers-reduced-motion.
- Feedback: consistent inline errors and success messages; no unnecessary toast spam.

## 12. Responsive behavior
| Width | Behavior |
|---|---|
| >= 1024px | Two-column dashboard; horizontal header and summary |
| 768–1023px | Stack task sections when needed; summary wraps naturally |
| < 768px | Single-column task sections; compact header, accessible mobile navigation, greeting/date wrap |

At narrow widths, task rows wrap metadata and actions rather than causing horizontal page overflow. Test at 360, 390, 768, 1024 and 1440px. Preserve readable content at 200% zoom.

## 13. Implementation and consistency checks
- Read AGENTS.md and this document before frontend changes.
- Inspect existing CSS/templates; reuse components and tokens rather than creating page-specific duplicates.
- Keep shared tokens and component styles in shared CSS; avoid inline styling and one-off overrides.
- Preserve authentication, ownership checks, CSRF protection, database operations and status history.
- Verify loading, empty, error and populated states; keyboard navigation; dialog behavior; status actions; search and filters; live clock; responsive layout and contrast.
- Inspect actual rendered screenshots before declaring a visual task complete. Report untested states honestly.
- Commit each verified meaningful micro-task separately. Update this document only for approved design-system changes.

## 14. Reference and decisions
The latest approved dashboard concept uses top navigation, compact greeting with right-aligned live date/time, progress and three summary statistics, explicit task action buttons and secondary Overdue/Upcoming sections. This document takes precedence over incidental visual artifacts in generated mockups. Exact color tokens, font sizes, breakpoints and component dimensions above are proposed defaults for owner review; once accepted, keep them consistent across the application.
