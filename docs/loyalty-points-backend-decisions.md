# Loyalty Points: Pending Backend Decisions

The current Loyalty Points page and Add Task fields are UI-only. They do not store balances, create transactions, calculate rewards, or apply penalties. Resolve these questions before implementing the backend:

- Can a points deduction produce a negative balance, or should deductions be capped at the available balance?
- Does a task completed after its deadline earn any completion reward?
- What happens to configured rewards and penalties when a task is cancelled?
- Can a task's reward or penalty be edited after creation, and how should edits affect already-earned or already-deducted points?

Owner-approved rules, 2026-12-14: balances may go negative; rewards apply only to completion by the due date; one overdue penalty per task; deletion does not reverse past points; reward/penalty edits affect future events only. These supersede the questions above. Task settings are now saved; transaction implementation is next.
