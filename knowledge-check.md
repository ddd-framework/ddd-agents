# Knowledge check 0.26.4

Version: 0.26.4
Since: v0.26.3

Patch: the eval block of connection writes moves from the tool name to the outward call. A host's evaluation of the
connection write flows (mail, contacts, calendar, overview, files) failed in every write case: the name block refused
the tool before its owner-confirmation step. Connection tools now run their flow in an eval run; a write through a
real provider is refused right before the adapter is called unless the case allows the tool; a FAKE connection
writes. New: `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, `EVAL_EXTERNAL_WRITE_REFUSED`
(with the protected `isFakeConnection()`, `findEvalRunSettingsOfOperation()`, `findConversationIgnoringRights()`,
`getOwnerConsentsService()`), `AgentConnectionOperation::$originConversationId`,
`RunSettings::$evalAllowedExternalWriteToolNames` and `allowsEvalExternalWriteOfTool()`,
`AgentEvalRunOptions::$allowedExternalWriteToolNames`. Changed signatures (optional arguments, compatible):
`RunSettings::setEvalToolBlock()`, `AgentEvalArms::buildEvalRunSettings()`, `AgentEvalCase::resolveBlockedToolNames()`.
No route, config key, table or column (the run settings are stored as JSON).

## Changelog entries

- **Changed: connection write flows are testable in evaluations; real accounts are blocked at the outward call.** —
  `ddd-module-agents-observability-specialist` references/eval-safety.md ("The eval tool block": the runner leaves
  connection tools to the outward call; new section "Writes to connected accounts": every path and where it is
  refused, the FAKE exemption, the unchanged early refusals); references/evaluation-fixtures.md (`allowExternalWrites`);
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Rules the code keeps": eval runs write real
  accounts only when allowed)

## New symbols

- `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, `EVAL_EXTERNAL_WRITE_REFUSED` —
  references/eval-safety.md, references/agent-connections.md
- `AgentConnectionOperation::$originConversationId` — references/eval-safety.md
- `RunSettings::$evalAllowedExternalWriteToolNames`, `allowsEvalExternalWriteOfTool()` — references/eval-safety.md
- `AgentEvalRunOptions::$allowedExternalWriteToolNames` — references/eval-safety.md
- Test support `EvalWriteGateAgentConnectionOperationsService`, `OwnerClickAgentConnectionOwnerConsentsService`,
  `ProviderMapAgentConnectionAdaptersService`, `RecordingRealProviderAgentConnectionAdapter` (tests only)

## Knowledge pass (a fresh session, not the one that built the change)

Pending.
