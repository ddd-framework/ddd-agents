# Knowledge check 3.6.2

Version: 3.6.2
Since: v3.6.1

## Changelog entries

- **`app:agent:chronicle:write` refuses `--due --rewrite`** (`AgentChronicleWriteCommand::DUE_WITH_REWRITE_REFUSAL`, exit INVALID, before any work). The due run never rewrote, while its dry run printed every due entry; now both agree. Rewrite one period with `--interval` / `--date`, a range with `app:agent:chronicle:backfill --rewrite`. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table; `ddd-module-agents-specialist` SKILL.md command table
- **`app:agent:chronicle:install-schedule` keeps a host's own task text**: a found schedule's text is replaced by `SCHEDULE_TASK` only when it is empty, does not call `writeDueChronicleNodes` or is an earlier package text (`AgentChronicleInstallScheduleCommand::findReplacementTaskText()`, `AgentChronicleInstallScheduleCommand::PREVIOUS_SCHEDULE_TASKS`). In 3.6.1 a reinstall overwrote it. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table; `ddd-module-agents-specialist` SKILL.md command table
- **The dry run takes typed sets**: `AgentChronicleWriteCommand::printFactSheetsOfPeriods()` reads a `ChroniclePeriods` set (new `ObjectSet`, `ChroniclePeriods::fromList()`) and the existing entries as `ChronicleNodeWriteResults`. `printFactSheets()` with its arrays still works and is deprecated. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table
- `AgentAccountRightsService`'s class docblock names `isAccountReaderOfAllWriteToolCalls()` among the per-table predicates. — the class docblock itself; the predicate is taught in `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ChroniclePeriods` | src/Domain/AI/Entities/Chronicles/ChroniclePeriods.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |

## Knowledge pass (built and checked by the same session)

This pass was written by the session that built the change, not by a fresh one: the four fixes are small follow-ups
of the fresh 3.6.1 pass's code findings, and the maintainer accepted a same-session pass for them.

- Skills new or updated, their `description` triggers: no new skill, no description change (the chronicle write and
  install-schedule commands are already triggers of `ddd-module-agents-context-specialist` and the entry skill).
- References and READMEs updated: chronicle.md (the `--dryRun` row: typed sets, `--due --rewrite` refused; the
  install-schedule row: host task text kept); the entry skill's command table (both rows).
- Stale knowledge removed: chronicle.md no longer says that `--due --rewrite` dry-runs every due entry or that a found
  schedule's task text is always reset; `printFactSheets()` is named as deprecated.
- Trigger questions:
  - "Can I rewrite all due chronicle entries at once?" → `ddd-module-agents-context-specialist` (chronicle.md:
    refused with `--due`; use `--interval`/`--date` or the backfill with `--rewrite`).
  - "Will reinstalling the chronicle schedule overwrite our own task text?" → `ddd-module-agents-context-specialist`
    (chronicle.md: kept when it calls `writeDueChronicleNodes`).
