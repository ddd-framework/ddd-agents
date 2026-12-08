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

Done by a session that did not build the change, against the net diff `v0.33.1..HEAD` (423113ad, e65c8ae4, 448f871c),
the changelog, the skills and references named above and the web README.

- **The tool.** `getConversationModel` takes no argument; everything it reads comes from the server-built
  `AgentToolCallProvenance`: the calling message's `aiModelName` and, through `rootConversationId`, the root
  conversation's `aiModelNameOverride` (`AIConversation::getService()->find()`, read rights applied, the same lookup as
  `switchConversationModel`). The model cannot name another conversation, so it reads only the conversation it runs
  in. It reveals the picker list's display name or the catalog name, nothing of key, endpoint or provider settings
  (`describeModelName()` reads only `name` / `displayName` of `getSelectableModels()`). No host, bot or person names
  in the new texts (the German examples of `Model.md` follow the existing ones).
- **Agent.Model offered by default.** Safe for the package default: the switch package keeps its `isAvailable()`, the
  switch passage is behind `ifToolOffered: switchConversationModel`, the routing texts have a `whenToolsNotOffered`
  variant. For a host with its own `skillPackages.php` (replaced whole, never merged) the changelog said only "hosts
  add"; the pass moved it to an explicit **Action** entry naming what happens until a host does it (below, open point).
  Every account now sees the model's name, also in a Slack channel with an EXTERNAL audience; a host that must not
  name its model unbinds the package.
- **`getLastErrorKind()`.** Null for a missing or blank text (no exception: `(string)($this->lastErrorText ?? '')`),
  status before text, unknown text → `PROVIDER_ERROR`; the merged text is the one `AgentConnectionConnectsService`
  writes. The kinds are `AgentConnection::LAST_ERROR_KIND_*` constants; the DTO field is nullable with a default and the
  web type optional; the web maps cover every server constant (`AgentConnectionAction::OPERATION_*` 17, `OUTCOME_*` 5,
  kinds 8, held by `_agent-connection-format.spec.ts`), each with a generic fallback, so no raw value is rendered.
- **i18n.** `pnpm build` runs `i18n-keys.mjs --check`: `web/src/i18n-keys.json` matches the sources. Every new text is
  asked with a context (`agent-connection-operation`, `-outcome`, `-last-error`, `agent-connection-chat`), the bundle key
  being `<text>__<context>` (web README); the admin screens of this change show no raw server value or server prose
  any more (the remaining `lastErrorText` of `ConnectionStatusRow` is the chat widget, open point below).
- **Fixed in the pass:** the changelog's host action (above); the docblock of `AgentConnection::getLabel()` had been
  left above `getLastErrorKind()`'s, now back on its method (comment only).
- **Not covered by a test:** the tool's "not recorded" answer and the root lookup of a delegated sub-task (the code
  path copies `AgentModelMCPPackage::findRootConversation()`).

## Runs

- phpunit, full suite: 9882 tests, 0 failures, 0 errors (369 skipped, deprecations and notices as before); the red
  `DeveloperSkillFormatTest` case of the build run is green after 448f871c.
- web: `pnpm typecheck` clean; `pnpm test` 316 files, 2825 tests passed; `pnpm build` with the i18n and package checks
  OK (`public-api.json` unchanged).
- `ddd-knowledge-check release --since v0.33.1 --dir .`: 11 new symbols, all named; 6424 symbols and 247 links
  consistent, 0 findings; the only complaint is the version (`composer.json` still 0.33.1 until the release bump).

## Open points

- **Hosts with their own `skillPackages.php` that keep `Agent.Model => [AgentModelMCPPackage::class]`:** the section
  "Which model answers" of `Model.md` is not gated, so a switching account is told to call `getConversationModel`,
  which is not offered there. Recorded as the changelog's Action; a later patch could gate that section with
  `ifToolOffered: getConversationModel` so the old binding degrades without the host's change.
- The kind of the last error is read from the provider's words for the codes the package knows; a new provider code
  falls into PROVIDER_ERROR (generic summary) until it is added to `AgentConnection::getLastErrorKind()`.
- The chat widget ConnectionStatus (`ConnectionStatusRow`) still prints `lastErrorText` of the conversation contract;
  it is no admin screen and was left as it is.
- `AISkill::getPackageClassesBySkillName()` keeps the binding with `isAvailable()` applied once per process. Not new in
  this release: the per-process cache dates from the memory store (`withoutUnavailablePackages()`), and it depends on
  the account since 0.33.0, when `AgentModelMCPPackage::isAvailable()` began to ask
  `mayAuthenticatedAccountSwitchConversationModel()`. What 0.33.2 changes is only what the first turn of a long-running
  worker decides for the process: before, whether `Agent.Model` existed at all; now, whether its switch tool and
  passage are shown (the info tool is always there, and the switch tool checks the account again on every call). Web
  requests are unaffected (one process state per request). Not fixed in this release.
