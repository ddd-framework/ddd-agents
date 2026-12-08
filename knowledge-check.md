# Knowledge check 0.33.2

Version: 0.33.2
Since: v0.33.1

A patch release. The agent can tell which language model answers: the new tool `getConversationModel`
(`AgentModelInfoMCPPackage`, package id `agent.model.info`, READ) is bound to `Agent.Model` beside the switch and is
available to everyone, so the skill is now offered also where nobody may switch; there it keeps the info package
alone and its texts promise no switch. The Slack connection screens show translated labels instead of raw server
values and English server prose (log operations and outcomes, the last error by its new kind, the missing-tables
callout).

## Changelog entries

- **Added: the agent tells which model answers** — the skill file `config/app/AI/Skills/Agent/Model.md` (section
  "Which model answers", the switch passage under `ifToolOffered: switchConversationModel`, a `whenToolsNotOffered`
  variant of the routing texts); skill `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md, "The
  model switch" (the tool, what it reads and reveals, the offer where nobody may switch) and its task table row; skill
  `ddd-module-agents-skills-and-purposes-specialist` › references/catalog-binding-overrides-and-lint.md (the package
  default binding of `Agent.Model`, the skill name constants); the pinned surface
  `src/Testing/Agents/Surface/agent-package-surface.json`; the test
  `tests/Presentation/Mcp/Agents/AgentModelInfoMCPPackageTest.php`.
- **Fixed (web): the Slack connection screens are translated throughout** — skill `ddd-module-agents-tools-specialist`
  › references/agent-connections.md, "Provider errors and the auto-pause" (the paragraph "The last error on the
  screens": the kinds and how they are derived); skill `ddd-module-agents-specialist` › references/admin-views.md (the
  Slack detail's labels and details); web README › "The Slack bot's channels and people"; `web/src/i18n-keys.json`;
  the tests `tests/Domain/AI/Entities/Connections/AgentConnectionLastErrorKindTest.php`,
  `web/src/admin/connections/_agent-connection-format.spec.ts` (the label maps against the server constants, the
  fallbacks), `_AgentConnectionSlackDetail.spec.tsx` (no raw value or server prose in the log and the overview),
  `_AgentConnectionChatScreens.spec.tsx`, `_AgentConnectionsPanel.spec.tsx`.

## New symbols

- `AgentModelInfoMCPPackage` (with its tool `getConversationModel`): named in slack-colleague-mode.md and the
  binding reference.
- `AgentConnection::getLastErrorKind()`, the eight `AgentConnection::LAST_ERROR_KIND_*` constants and
  `AgentConnectionSummaryDto::$lastErrorKind`: named in agent-connections.md.
- web: the label maps and helpers in `agent-connection-format.ts` (`AGENT_CONNECTION_OPERATION_LABEL`,
  `AGENT_CONNECTION_OUTCOME_LABEL`, `AGENT_CONNECTION_LAST_ERROR_SUMMARY`, `agentConnectionOperationLabelOf`, …) are
  internal (not exported by an entry); `public-api.json` unchanged. `AgentConnectionSummary.lastErrorKind` is a new
  optional field of an exported type.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- phpunit (package suite): the new test and `MCPPackageIdsServiceTest`, `AISkillFilesLintServiceTest`, the pinned
  surface green. The full suite had one red case not of this change:
  `DeveloperSkillFormatTest::testNoSkillTextCarriesALineNumber` reads "trace lines 8 px" in
  `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md (written in 0.33.1) as a line number.
- web: typecheck clean; vitest 316 files, 2825 tests; `pnpm build` with the i18n and package checks OK.
- `ddd-knowledge-check check --dir .`: 11 new symbols, all named; 6424 symbols and 247 links consistent, 0 findings.

## Open points

- The kind of the last error is read from the provider's words for the codes the package knows; a new provider code
  falls into PROVIDER_ERROR (generic summary) until it is added to `AgentConnection::getLastErrorKind()`.
- The chat widget ConnectionStatus (`ConnectionStatusRow`) still prints `lastErrorText` of the conversation contract;
  it is no admin screen and was left as it is.
- `AISkill::getPackageClassesBySkillName()` keeps the binding with `isAvailable()` applied once per process; the
  switch package's availability depends on the authenticated account, so in a host that lets only some accounts
  switch, the first turn of a worker decides for the process whether the switch passage is shown (the tool itself
  checks the account again). Older than this change.
