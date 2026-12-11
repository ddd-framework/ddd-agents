# Knowledge check 1.1.9

Version: 1.1.9
Since: v1.1.8

## Changelog entries

- **Fixed (security of the budget cap): a cron that does not fire every day passed the firings-per-day cap on the days it did not fire.** No host step. `AIConversationScheduleCreationLimits::countCronFiringsPerDay()` counted the next 24 hours as they came: a weekday cron (`*/5 8-18 * * 1-5`, 132 firings a weekday) counted 0 on a Saturday and passed a cap of 4, a monthly one passed on almost every day. It now counts a day the cron fires on (day-of-month, month and day-of-week set to `*`, `buildEveryDayCronExpression()`). An existing schedule is not re-checked: the cap applies on its next create or cron edit. — `ddd-module-agents-autonomy-specialist` › references/schedules-and-unattended-runs.md (creation limits, "The cap counts a day the cron fires on"; the "frequency floor" bullet points to it, added by this pass); agent skill `Agent.Tasks` (config/app/AI/Skills/Agent/Tasks.md, `createRecurringTaskSchedule`: a weekdays-only cron is not cheaper, added by this pass).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationScheduleCreationLimits::buildEveryDayCronExpression()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. The autonomy skill's
  description already names "is refused for its firings a day".
- References and READMEs updated: schedules-and-unattended-runs.md (feature commit: the new bullet; this pass: the
  "frequency floor counts per wall-clock day" bullet now says it counts the every-day cron, so the two bullets read as
  one rule); config/app/AI/Skills/Agent/Tasks.md (this pass: the cap is counted on a day the cron fires, so the model
  does not offer a weekdays-only cron as a way under the cap). No README names the count.
- Checked in the code: `countCronFiringsPerDay()` counts a clone of the schedule with `buildEveryDayCronExpression()`
  (fields 3–5 set to `*`, a non five-field string unchanged, so `@daily` and unparseable expressions behave as
  before); the wall-clock window and the count caps (50 / 1440) are unchanged. The only callers are
  `AgentTasksMCPPackage::refuseCronAboveTheFiringsPerDay()` on create and on a cron edit (`updateTaskSchedule`), so
  "not re-checked until the next create or cron edit" holds. `findShortestSecondsBetweenCronFirings()` still reads the
  original cron over 8 days; the reference's example (`*/5 8-18 * * 1-5` passes with cap 288 and minimum 300) still
  holds (132 ≤ 288). The tool's refusal names the every-day count ("fires 132× per day"), which matches the reference.
- host-limit-settings.md (`maxCronFiringsPerDay` row, Schedules bullet) and config/app/AI/agentTasks.php describe the
  cap value and hooks only, not how it is counted: no change needed.
- `ddd-standards`: no token, secret, setting or foreign-input sink in the diff.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none renamed or
  removed; the one near-contradiction (the "frequency floor" bullet describing the count without the every-day
  expression) is fixed above. The worked example of the create flow (`countCronFiringsPerDay($schedule, new
  DateTime())`) calls the same signature and stays correct.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "An agent created a schedule `*/5 8-18 * * 1-5` on a Saturday although the account may fire 4 times a day; why
    did the cap not refuse it?" → `ddd-module-agents-autonomy-specialist` (schedules-and-unattended-runs.md, creation
    limits): before 1.1.9 the next 24 hours were counted; since 1.1.9 the cron counts as on a day it fires (132) and is
    refused; existing schedules are checked on their next cron edit.
  - "How many firings per day does a monthly cron `0,30 * 1 * *` count against the cap?" →
    `ddd-module-agents-autonomy-specialist` (same reference): 48, on every day, via `buildEveryDayCronExpression()`.
