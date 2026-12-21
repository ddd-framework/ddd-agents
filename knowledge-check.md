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

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-context-specialist` now names
  the chronicle's `--dryRun` preview ("--dryRun previews fact sheets"; the description was trimmed elsewhere to stay
  within 1,024 characters). The other four entries refine features whose triggers already exist (chronicle area
  sources, the write audit, checking an installation).
- References and READMEs checked per entry: chronicle.md (area sources, both command rows), turn-trace-and-inspect.md
  (audit read rights), installation-check.md (`consoleCommands`), the entry skill's command table, README "Chronicle"
  ("autoconfigured" is now true). Added in this pass: chronicle.md says that `--due --rewrite` dry-runs every due entry
  though the real due run never rewrites, that a dry-run roll-up or OVERALL sheet reads only existing entries, and that
  install-schedule resets the task text of a schedule found by the marker (title kept).
- Stale knowledge removed: the per-table "reads every row" lists in the entry skill's agent-space.md and
  override-points.md lacked `isAccountReaderOfAllWriteToolCalls()`; added. No symbol renamed or removed; no other
  package links the changed texts.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our chronicle areas are not picked up unless we tag them in services.yaml." → `ddd-module-agents-context-specialist`
    (chronicle.md › area sources).
  - "Our superadmins should read every row of the write audit." → `ddd-module-agents-observability-specialist`
    (turn-trace-and-inspect.md › audit, `isAccountReaderOfAllWriteToolCalls()`); per-table hook lists in the entry
    skill's agent-space.md and override-points.md.
  - "We renamed the chronicle schedule; will install-schedule create a second one?" → `ddd-module-agents-context-specialist`
    (chronicle.md › commands).
  - "How do I see what the chronicle writer would send the model, without spending?" → `ddd-module-agents-context-specialist`
    (description and chronicle.md › commands, `--dryRun`).
  - "check-installation warns the translations command is not registered though we do not use translations." →
    `ddd-module-agents-specialist` (installation-check.md › `consoleCommands`).
