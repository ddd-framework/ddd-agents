# Knowledge check 0.26.3

Version: 0.26.3
Since: v0.26.2

Patch: five follow-ups of a host's evaluation of the connection skills after 0.26.2 (Calendar, Mail and Overview
pass, Contacts 5/6). New: the value object pair `AgentDriveSkippedConnectionDrive` / `AgentDriveSkippedConnectionDrives`,
`AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()` (and its protected
`findDriveConnectionCandidatesOfCall()`), `AgentDriveStoresService::servesConnectedDrives()`,
`AgentConnectionsContactsMCPPackage::SAME_PERSON_NOTE` (with the protected `findConnectionsMainFirst()` and
`hasSameEmailHits()`), the fake adapter's `findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS` and
`countContactGroupMembers()`, `AgentToolCallProvenance::$isInParallelToolCallChild`,
`AgentToolCallExecutionService::$executesInForkedChildProcess`, `AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`,
`AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT` and `buildGuidanceLine()`. `findFiles` stays
`MCPToolParallelSafe`: a parallel call writes no button and says to ask again on its own. No route, config key, table or column. Changed
texts: `CONTACTS_LIST_SHOWN`, the `ContactsList` widget's `WHEN_TO_USE`, the skills `Agent.Connections.Contacts` and
`Agent.Files` (bodies only, no frontmatter), the 0.26.2 changelog entry (root name, host step).

## Changelog entries

- **Fixed: a host's "not for" tail reaches the connection contacts.** — `ddd-module-agents-skills-and-purposes-specialist`
  references/writing-good-agent-skills.md ("Host person skills beside the connection contacts");
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Routing against the host's own person
  skills")
- **Fixed: one person in two connections is opened, not put to the owner as a choice.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Contact widgets": `sameEmailAs`,
  `SAME_PERSON_NOTE`, `findConnectionsMainFirst()`); the Contacts skill file
- **Fixed: the fake address book counts the members of a label.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("Adapters by capability": the fake adapter's member count)
- **Fixed: every fake mail has a date.** — `ddd-module-agents-tools-specialist` references/agent-connections.md
  ("Adapters by capability": `findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS`)
- **Fixed: `findFiles` names a connected drive it leaves out, with the reason and the owner's button.** —
  `ddd-module-agents-tools-specialist` SKILL.md ("Drive mounts"), references/agent-files-and-connected-drives.md
  ("findFiles": connected drives the gate refuses, no button in a parallel call; the class table:
  `AgentDriveSkippedConnectionDrives`); the Files skill file

## New symbols

- `DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive`, `AgentDriveSkippedConnectionDrives` —
  references/agent-files-and-connected-drives.md
- `AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()` — references/agent-files-and-connected-drives.md,
  SKILL.md of the tools skill
- `AgentDriveStoresService::servesConnectedDrives()` — references/agent-files-and-connected-drives.md
- `AgentToolCallProvenance::$isInParallelToolCallChild`, `AgentToolCallExecutionService::$executesInForkedChildProcess`,
  `AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`,
  `AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT`, `buildGuidanceLine()` —
  references/agent-files-and-connected-drives.md ("findFiles": a parallel call writes no button)
- `AgentConnectionsContactsMCPPackage::SAME_PERSON_NOTE` — references/agent-connections.md
- `FakeMailAgentConnectionAdapterTrait::findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS` —
  references/agent-connections.md
- Test support `SkippedDrivesAgentConnectionOperationsService` (tests only)

## Knowledge pass (a fresh session, not the one that built the change)

Pending.
