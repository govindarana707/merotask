# Loyalty Points: Pending Backend Decisions

The current Loyalty Points page and Add Task fields are UI-only. They do not store balances, create transactions, calculate rewards, or apply penalties. Resolve these questions before implementing the backend:

- Can a points deduction produce a negative balance, or should deductions be capped at the available balance?
- Does a task completed after its deadline earn any completion reward?
- What happens to configured rewards and penalties when a task is cancelled?
- Can a task's reward or penalty be edited after creation, and how should edits affect already-earned or already-deducted points?

No behavior is assumed for these cases in the current UI foundation.
