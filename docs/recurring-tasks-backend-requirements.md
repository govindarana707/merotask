# Recurring Tasks: Backend Requirements

Implemented: [recurring backend](recurring-backend.md) records the owner-approved rules and verification. The remaining text is historical design context, superseded where it says behavior is unresolved or preview-only.

The Recurring Tasks page is a UI-only preview. A recurring routine is a template for future task occurrences; each generated occurrence must be its own task record with an independent status, deadline, history, completion reward, and failure-penalty outcome. The preview does not create occurrences, persist routines, or change Loyalty Points.

Resolve and document the following rules before implementing persistence or a scheduler:

- **Duplicate prevention:** Define a stable routine-and-scheduled-time identity and an atomic uniqueness/idempotency mechanism so retries or overlapping workers cannot create duplicate occurrences or point transactions.
- **Timezone and daylight saving:** Choose the routine's timezone, clarify whether due times follow that timezone as offsets or wall-clock times, and define behavior for timezone changes and daylight-saving transitions.
- **Missed occurrences:** Decide whether missed times create overdue tasks, are skipped, or are reconciled on the next run; define any catch-up window and user-visible status.
- **Pause and resume:** Specify whether pausing stops only future generation, affects already-created pending occurrences, and how the next due time is determined on resume.
- **Schedule edits:** Decide whether edits affect only future occurrences or also pending ones already created; preserve the schedule and values used by historical occurrences.
- **Monthly dates:** Define how a requested day such as the 29th, 30th, or 31st behaves in shorter months (skip, clamp to month-end, or another explicit rule).
- **End conditions:** Define inclusive/exclusive date boundaries, which timezone governs them, and whether an occurrence-count limit counts generated, completed, or otherwise eligible occurrences.
- **Historical preservation:** Retain completed, missed, cancelled, and otherwise closed occurrences with their original routine configuration and schedule, even if the source routine is edited, paused, archived, or removed.
- **Reward and penalty idempotency:** Determine eligibility and timing for each occurrence, including late completion and cancellation; apply each outcome at most once despite retries or concurrent updates.

No unresolved policy above is assumed by this interface. The displayed next-occurrence dates are preview fixture labels, not scheduler output.
