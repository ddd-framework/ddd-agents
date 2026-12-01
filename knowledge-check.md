# Knowledge check 0.14.4

Version: 0.14.4
Since: v0.14.3

## Changelog entries

- **Added: a run purpose may answer that a due occurrence has nothing to do** — .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md (fire steps table, A run purpose that may have nothing to do); .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md (routing row Schedules); .claude/skills/ddd-module-agents-specialist/references/host-duties.md (1. Fire due schedules: skip reasons, `isSkipReasonOf…()`, summary line)

## New symbols

- `ScheduleRunPurpose::hasWorkForRun()` — schedules-and-unattended-runs.md, autonomy SKILL.md, CHANGELOG.
- `AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_NOTHING_TO_DO` — schedules-and-unattended-runs.md,
  host-duties.md, CHANGELOG.
- `AIConversationSchedulesService::isSkipReasonOfNothingToDo()` — schedules-and-unattended-runs.md, host-duties.md,
  CHANGELOG.
- `AIConversationSchedulesService::hasRunPurposeWorkForRun()` (protected) — the fail-open rule and the purpose lookup
  it implements are described in schedules-and-unattended-runs.md; not named (an internal step of the spawn, no
  documented extension point).
- `app:agent:fire-due-schedules` output: the line `Skipped: schedule <id> — NOTHING_TO_DO …` and the count "skipped
  (nothing to do)" in the summary line — schedules-and-unattended-runs.md, host-duties.md, CHANGELOG.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.4 change: the `## Unreleased` entry and the touched references read
against `git diff v0.14.3..HEAD` (one commit) and the code they name (`ScheduleRunPurpose`,
`AIConversationSchedulesService::spawnRunConversationForClaimedSchedule()`, `claimFireOccurrence()`,
`refundClaimedOccurrence()`, `resolveRunPurposeNameOfSchedule()`, `fireScheduleNow()`, `fireEvalScheduleNow()`,
`startScheduleNow()`, `AIConversationScheduleTransition` (manual fire interval), `AgentFireDueSchedulesCommand`);
`ddd-knowledge-check release --since v0.14.3` run after the pass.

- Skills new or updated, their `description` triggers: no description changed. The autonomy description already names
  "skip reasons" and "a schedule's own run purpose"; the routing row Schedules names `hasWorkForRun()` →
  `NOTHING_TO_DO`.
- References and READMEs updated: schedules-and-unattended-runs.md, host-duties.md; CHANGELOG completed (below).
- Stale knowledge removed: none found; no other skill, reference or README lists the skip reasons or quotes the fire
  command's summary line (the entry skill's command table says "counts each skip reason", still true).
- Trigger questions:
  - "My support schedule runs every 15 minutes and burns model calls when there is nothing new" → autonomy ›
    schedules-and-unattended-runs.md (A run purpose that may have nothing to do).
  - "The fire command prints NOTHING_TO_DO / a new skipped count" → host-duties.md (1. Fire due schedules);
    schedules-and-unattended-runs.md.
  - "Fire now on a schedule returns nothing / is refused for an hour" → schedules-and-unattended-runs.md.
- Findings and fixes:
  - Order of checks verified: previous run in progress → agent space missing → eligibility → budget pot → nothing to
    do → spawn; matches the table.
  - schedules-and-unattended-runs.md: "`iterationsUsed` unchanged" made precise (the claim's count is taken back, the
    anchor stays on the next slot, `lastFiredAt` keeps the claim's stamp); the skip's effect on the once-per-hour
    manual fire rule; manual fires of recurring schedules (`fireScheduleNow()`, `fireEvalScheduleNow()`) are asked
    too and return null, `startScheduleNow()` (one-time) is not; a purpose name the purposes service does not find
    has work; the warning text of the fail-open path; the example fetched a service through a getter on the purpose,
    now resolved from the container.
  - CHANGELOG: manual fires named; the position of the new count in the summary line named (a host that parses the
    line by position must adjust).
  - host-duties.md: the summary line of the fire command quoted.
- Open points:
  - A `NOTHING_TO_DO` skip keeps the claim's `lastFiredAt`, so a recurring schedule that fires at least hourly and
    keeps finding nothing to do can never be fired by hand (the manual fire interval counts from `lastFiredAt`), and
    `lastFiredAt` no longer means "last run". Documented as is; a code change (not stamping or restoring
    `lastFiredAt` on this skip) is for the maintainer to decide.
  - An eval schedule fired with `fireEvalScheduleNow()` whose purpose finds nothing to do starts no run; the eval
    gets null.
