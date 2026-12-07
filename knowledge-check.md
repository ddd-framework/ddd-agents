# Knowledge check 0.26.7

Version: 0.26.7
Since: v0.26.6

Patch of model-facing wording after 0.26.6 moved whom a send reaches into each connection's `recipients` line of
`listConnections`: the agent skill `Agent.Connections.Mail` and the `sendMail` tool description still claimed
"outside production only test addresses receive mail" and named a stage list, which made the model assume a limit a
FAKE connection does not have. Both now point to the connection's `recipients`. Example names in a skill, two tests and
two web specs are neutral. No guard logic, symbol, route, config key, table or column changes.

## Changelog entries

- **Fixed (agent skill): `Agent.Connections.Mail` points to the connection's `recipients`.** — the agent skill itself
  (config/app/AI/Skills/Agent/Connections/Mail.md); the rule is documented since 0.26.6 in
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Whom a send reaches, per connection") and the
  agent skill `Agent.Connections.Overview`, both unchanged and consistent with it
- **Fixed (tool description): `sendMail` points to the connection's `recipients`.** — the tool description is the
  docblock of `AgentConnectionsMailMCPPackage::sendMail()`; no reference quotes the old sentence
- **Changed (public repository): neutral example names.** — no documentation names them

## New symbols

- None (coverage 0 new symbols).

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.7, since v0.26.6 (commit `75a91ddb`; the wording and name fixes of this pass on top).
  Read: `git diff v0.26.6..HEAD`, the agent skills under config/app/AI/Skills/Agent/Connections/, the tool
  descriptions and package docblocks of src/Presentation/Mcp/Client/Connections/, the guidance constants of
  `AgentConnectionsListMcpResponseDto`, the refusal texts of `AgentConnectionOperationsService` and
  `EvalOutboundRecipientsService`, the changelog.
- Stale claims searched (stage list, stage note, `stageRecipient`, outside production, test addresses, allow-listed
  recipients) across config/app/AI/Skills/**, src/Presentation/Mcp/**, src/Domain/AI/** and the references:
  - Fixed: the `sendMail` tool description ("Outside production only test addresses receive mail") and the class
    docblock of `AgentConnectionsMailMCPPackage` ("outside production only allow-listed recipients") now point to the
    connection's `recipients` in `listConnections`.
  - Left as they are (accurate): the refusal texts `STAGE_RECIPIENT_REFUSED`, the internal-channel refusal and the
    eval refusal fire only when their guard applies and name the connection; developer docblocks of
    `AgentConnectionOperationsService`, `AgentConnectionsConfiguration`, config/app/AI/agentConnections.php and
    references/agent-connections.md describe the guard itself; `STAGE_RECIPIENTS_GUIDANCE_LINE` already says each
    connection's `recipients` holds for that connection only. No other agent skill names a stage list.
  - Guard logic untouched (diff of src/ is docblock text only).
- Names searched (owner, owner's domain, host and team names, local paths) in src, config, web/src, tests, .claude,
  README, CHANGELOG: the persona name of a host agent remained in a PHP test (trace-event payload) and a web spec
  (agent activity); both now read "Ava". The author field of composer.json and web/package.json stays (package
  metadata). Remaining addresses outside example.* / test.* are invented fixture businesses and placeholders
  (cafe.de, baeckerei-mueller.de, group.calendar.google.com ids, evil.com), no person of the owner's circle.
- Checks run: frontmatter of every agent skill under Agent/Connections parses (Symfony YAML); `vendor/bin/phpunit`
  green (9669 tests, 58788 assertions, 346 skipped; 8 deprecations, 3 PHPUnit deprecations, 46 notices, no failure); vitest 299 files, 2680 tests passed; `ddd-knowledge-check release --since v0.26.6` (Core 3.62.0)
  reports only the version of `composer.json` (0.26.6 until the release); coverage 0 new symbols, 0 named, 0 left out
  with a reason, 0 not named; consistency 5842 symbols and 241 links, 0 findings.
- Findings (none blocking):
  - Non-blocking: `STAGE_RECIPIENT_REFUSED` still says "a FAKE connection takes any address", correct and kept.
