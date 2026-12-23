# Knowledge check 3.24.2

Version: 3.24.2
Since: v3.24.1

## Changelog entries

- **A changed draft task tells the model its new time.** `updateTaskSchedule` on a task waiting for its approval (`PENDING_APPROVAL`) wrote the new moment or cron but left `nextRunAt` at the old value (only an ACTIVE row re-armed it), and the answer said "Next firing: <old time>": the model took the change for failed and "corrected" it. No run fired wrongly (the approval arms the time anew), but the answer and every list sorted by `nextRunAt` were wrong. `AIConversationSchedulesService::persistScheduleEdit()` now recomputes `nextRunAt` of a draft as well (override point `isNextRunAtRecomputedOnEdit()`; a PAUSED row still keeps its anchor), and the schedule tools word a draft's time as "Once approved, it fires at: <time> (<weekday>)" — for a recurring draft with "approved later than that, at the next slot after the approval" (`AgentTasksMCPPackage::composeNextFiringNote()`, also in the answers of the create tools). — skill `ddd-module-agents-autonomy-specialist` › `references/schedules-and-unattended-runs.md` (the `persistScheduleEdit()` paragraph under the lifecycle: ACTIVE re-arms, a draft recomputes `nextRunAt`, PAUSED keeps it, override point `isNextRunAtRecomputedOnEdit()`, the "Once approved, it fires at: …" wording)

## New symbols

None: no public symbol is new since v3.24.1.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-agents-autonomy-specialist` (reference only; its description already routes schedules, drafts waiting for approval and the schedule tools — no new trigger needed, no new public symbol).
- References and READMEs updated: `references/schedules-and-unattended-runs.md` (edit of a draft, the protected override point, the draft wording of the tools). Checked without change: `references/mandates.md` (approval re-arms from now via `AgentScheduleApprovalsService::applyApprovalToSchedule()`, still true), `references/design-decisions.md` (fire claim), `ddd-module-agents-specialist` › `references/admin-views.md` and the web schedules panel (show `nextRunAt` only for ACTIVE rows, unaffected).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed. Found by the pass and fixed before the release: the reference now says the recomputed draft time is shown in the edit and create answers and sorts lists (lists print a next firing only for ACTIVE rows); step 4 of "Creating a schedule from a tool" says `createSchedule()` sets PENDING_APPROVAL; a draft that starts on its approval (`RunSettings::$startsOnApproval`) is answered "It starts as soon as it is approved." instead of a time (test `testADraftThatStartsOnItsApprovalPromisesNoTimeOfItsOwn`); the docblock of `AIConversationScheduleTransition::decideEdit()` names PENDING_APPROVAL among the live rows.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "I moved the time of a task that still waits for approval and the tool answer shows the old time — why?" → `ddd-module-agents-autonomy-specialist` (schedules reference). "How can a host keep `nextRunAt` of an edited draft unchanged?" → same reference, override `isNextRunAtRecomputedOnEdit()`.
