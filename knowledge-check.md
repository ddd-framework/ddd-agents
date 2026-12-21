# Knowledge check 3.6.1

Version: 3.6.1
Since: v3.6.0

## Changelog entries

- **Chronicle areas are tagged by autoconfiguration.** The module no longer excludes its `Interfaces` namespaces (`AgentsModule::INCLUDED_FRAMEWORK_EXCLUDE_PATTERNS`), so a host service implementing `ChronicleAreaInterface` gets the tag `ai.chronicle.area` without a line in its `services.yaml`. A tag written by hand stays harmless (one tag). — skill `ddd-module-agents-context-specialist` › references/chronicle.md › "Switching it on: area sources"
- **Rights hook for the write tool-call audit**: `AgentAccountRightsService::isAccountReaderOfAllWriteToolCalls()` (default: a reader of every agent row) lets a host's audit readers, e.g. its superadmins, read every `AgentWriteToolCalls` row; `DBAgentWriteToolCall` asks it first. — skill `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › "The audit of writing tool calls"
- **`app:agent:chronicle:install-schedule` finds a renamed schedule**: by its title, else by its task calling `writeDueChronicleNodes` (`AgentChronicleInstallScheduleCommand::findChronicleSchedule()`, `AgentChronicleInstallScheduleCommand::SCHEDULE_TASK_MARKER`). A host that subclassed the command only for its own title can drop the subclass. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table; `ddd-module-agents-specialist` SKILL.md command table
- **`app:agent:check-installation` no longer reports a command that is unregistered on purpose**: `consoleCommands` leaves out a command of a module part whose required package is missing (`AgentInstallationCheckService::isCommandClassOfAnInactiveModulePart()`, the condition the module pass registers by), e.g. `app:agent:owner-facing-text-translations` without `mgamadeus/ddd-common-translations`; with the package a missing command is still a WARNING. — skill `ddd-module-agents-specialist` › references/installation-check.md › `consoleCommands` row
- **`app:agent:chronicle:write --dryRun`** builds the fact sheet of every entry the run would write and prints what the model would read (`AgentChronicleWriteCommand::printFactSheets()`), without a model call and without writing; with `--due` the due entries that do not exist yet. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table; `ddd-module-agents-specialist` SKILL.md command table
- **The chronicle entry screen says "not found" in the user's language** on a 404 instead of the API's English text. — the screen's own behaviour (`AgentChronicleEntryScreen`, web spec `_agent-chronicle.spec.tsx`); no skill text changes: chronicle.md already names the entry screen

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentAccountRightsService::isAccountReaderOfAllWriteToolCalls()` | src/Domain/AI/Services/Conversations/Rights/AgentAccountRightsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentsModule::INCLUDED_FRAMEWORK_EXCLUDE_PATTERNS` | src/Modules/Agents/AgentsModule.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; descriptions unchanged (the five fixes refine
  documented features: chronicle area sources, the audit, the install command, the installation check, the entry
  screen). Note: this pass was written by the session that built the fixes (a patch of reported findings), kept to the
  facts below.
- References and READMEs updated: chronicle.md (areas tagged by autoconfiguration since 3.6.1, a hand tag stays one
  tag; install-schedule finds the schedule by title, else by `SCHEDULE_TASK_MARKER`); turn-trace-and-inspect.md (audit
  read rights: `isAccountReaderOfAllWriteToolCalls()` first); installation-check.md (`consoleCommands` leaves out
  commands of inactive module parts); `ddd-module-agents-specialist` SKILL.md command row.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): "idempotent by title"
  replaced in both command tables; no symbol renamed or removed.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our chronicle areas are not picked up unless we tag them in services.yaml." → `ddd-module-agents-context-specialist`
    (chronicle.md › area sources).
  - "Our superadmins should read every row of the write audit." → `ddd-module-agents-observability-specialist`
    (turn-trace-and-inspect.md › audit, `isAccountReaderOfAllWriteToolCalls()`).
  - "We renamed the chronicle schedule; will install-schedule create a second one?" → `ddd-module-agents-context-specialist`
    (chronicle.md › commands).
  - "How do I see what the chronicle writer would send the model, without spending?" → `ddd-module-agents-context-specialist`
    (chronicle.md › commands, `--dryRun`).
  - "check-installation warns the translations command is not registered though we do not use translations." →
    `ddd-module-agents-specialist` (installation-check.md › `consoleCommands`).
