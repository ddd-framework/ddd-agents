# Knowledge check 3.6.3

Version: 3.6.3
Since: v3.6.2

## Changelog entries

- **`app:agent:chronicle:install-schedule --replaceTask`** (`AgentChronicleInstallScheduleCommand::OPTION_REPLACE_TASK`, `AgentChronicleInstallScheduleCommand::findReplacementTaskTextOfReinstall()`): a reinstall also replaces a host's own task text that calls `writeDueChronicleNodes`. — skill `ddd-module-agents-context-specialist` › references/chronicle.md › command table
- **The chronicle dry run no longer fails on an empty chronicle** (`ChronicleAreaEntriesMissingException` from `ChronicleWriterService::composeFactSheet()` is a NOTICE, exit 0). — chronicle.md › command table (`--dryRun` row)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ChronicleAreaEntriesMissingException` | src/Domain/AI/Exceptions/Chronicles/ChronicleAreaEntriesMissingException.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentChronicleInstallScheduleCommand::OPTION_REPLACE_TASK` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleInstallScheduleCommand.php | chronicle.md |
| `AgentChronicleInstallScheduleCommand::findReplacementTaskTextOfReinstall()` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleInstallScheduleCommand.php | chronicle.md |

## Knowledge pass (built and checked by the same session)

This pass was written by the session that built the change, not by a fresh one: two small host follow-ups on 3.6.2
(a reinstall option and a dry-run exit code), accepted by the maintainer as a same-session pass.

- Skills new or updated: no new skill, no description change (both commands are already triggers of
  `ddd-module-agents-context-specialist`).
- References updated: chronicle.md (the `--dryRun` row: NOTICE on an empty chronicle; the install-schedule row:
  `--replaceTask`).
- Stale knowledge removed: none found; the rows now say when a dry run fails and when a host task text is replaced.
- Trigger questions:
  - "Our chronicle schedule still names an old skill in its task text; how do I reset it?" →
    `ddd-module-agents-context-specialist` (chronicle.md: `install-schedule --replaceTask`).
  - "The chronicle dry run exits 1 on a fresh install, is something broken?" →
    `ddd-module-agents-context-specialist` (chronicle.md: the OVERALL sheet without area entries is a notice, exit 0).
