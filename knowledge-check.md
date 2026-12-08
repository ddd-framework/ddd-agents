# Knowledge check 0.33.2

Version: 0.33.2
Since: v0.33.1

A patch release. The agent can tell which language model answers: the new tool `getConversationModel`
(`AgentModelInfoMCPPackage`, package id `agent.model.info`, READ) is bound to `Agent.Model` beside the switch and is
available to everyone, so the skill is now offered also where nobody may switch; there it keeps the info package
alone and its texts promise no switch.

## Changelog entries

- **Added: the agent tells which model answers** — the skill file `config/app/AI/Skills/Agent/Model.md` (section
  "Which model answers", the switch passage under `ifToolOffered: switchConversationModel`, a `whenToolsNotOffered`
  variant of the routing texts); skill `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md, "The
  model switch" (the tool, what it reads and reveals, the offer where nobody may switch) and its task table row; skill
  `ddd-module-agents-skills-and-purposes-specialist` › references/catalog-binding-overrides-and-lint.md (the package
  default binding of `Agent.Model`, the skill name constants); the pinned surface
  `src/Testing/Agents/Surface/agent-package-surface.json`; the test
  `tests/Presentation/Mcp/Agents/AgentModelInfoMCPPackageTest.php`.

## New symbols

- `AgentModelInfoMCPPackage` (with its tool `getConversationModel`): named in slack-colleague-mode.md and the
  binding reference.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- phpunit (package suite): the new test and `MCPPackageIdsServiceTest`, `AISkillFilesLintServiceTest`, the pinned
  surface green. The full suite had one red case not of this change:
  `DeveloperSkillFormatTest::testNoSkillTextCarriesALineNumber` reads "trace lines 8 px" in
  `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md (written in 0.33.1) as a line number.
- `ddd-knowledge-check check --dir .`: 1 new symbol, named; 6412 symbols and 247 links consistent, 0 findings.

## Open points

- `AISkill::getPackageClassesBySkillName()` keeps the binding with `isAvailable()` applied once per process; the
  switch package's availability depends on the authenticated account, so in a host that lets only some accounts
  switch, the first turn of a worker decides for the process whether the switch passage is shown (the tool itself
  checks the account again). Older than this change.
