# Knowledge check 0.26.6

Version: 0.26.6
Since: v0.26.5

Patch from a host's evaluation of the connection flows: in `inviteNeedsYes` and `sendAfterYes` the model read the
collective `stageRecipientNote` of `listConnections` as a rule of every connection and refused addresses a FAKE
connection accepts. Each connection now carries its own `recipients` line, built from the send path's own checks; the
refusals of the stage and eval recipient guards name the connection. Docs: the FAKE send limit in eval runs and where
a host sets its own. New: `AgentConnectionSummaryDto::$recipients`,
`AgentConnectionOperationsService::describeRecipientsOfConnection()`, `RECIPIENTS_ANY_ADDRESS`,
`RECIPIENTS_NONE_IN_EVAL_HARNESS`, `STAGE_RECIPIENT_REFUSED`, `EVAL_RECIPIENT_REFUSED`, the protected
`describeAllowedTargets()`, `isEmailAddressTarget()`, `isStageRecipientGuardApplied()`, `isEvalRunConversationOfCall()`,
`getAgentConnectionsConfiguration()`, `EvalOutboundRecipientsService::findAllowedTestEmailTargets()` and
`findAllowedTestPhoneNumbers()`. Removed: `AgentConnectionsListMcpResponseDto::$stageRecipientNote`. No route, config
key, table or column; no web change (the web types of the admin connection DTO do not carry the model-only field).

## Changelog entries

- **Changed: `listConnections` names whom a send reaches per connection, not in one collective note.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Whom a send reaches, per connection");
  `ddd-module-agents-observability-specialist` references/eval-safety.md (the refusal names the connection); the agent
  skill `Agent.Connections.Overview` (config/app/AI/Skills/Agent/Connections/Overview.md)
- **Docs: send limits of FAKE connections in evaluations.** — `ddd-module-agents-observability-specialist`
  references/evaluation-fixtures.md ("Send limits of FAKE connections")

## New symbols

- `AgentConnectionSummaryDto::$recipients`, `AgentConnectionOperationsService::describeRecipientsOfConnection()`,
  `RECIPIENTS_ANY_ADDRESS`, `RECIPIENTS_NONE_IN_EVAL_HARNESS`, `STAGE_RECIPIENT_REFUSED`, `EVAL_RECIPIENT_REFUSED`,
  `EvalOutboundRecipientsService::findAllowedTestEmailTargets()`, `findAllowedTestPhoneNumbers()` —
  references/agent-connections.md, references/eval-safety.md
- Protected helpers `describeAllowedTargets()`, `isEmailAddressTarget()`, `isStageRecipientGuardApplied()`,
  `isEvalRunConversationOfCall()`, `getAgentConnectionsConfiguration()` (override points of
  `AgentConnectionOperationsService`) — named in this file; internal to the recipient rule

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.6, since v0.26.5 (commits `969ba049`, `1b05e9e6`, `708bbc76`; the docs fix of this pass on top).
  Read: `git diff v0.26.5..HEAD`, with focus on `requireStageGuard()` and `requireEvalOutboundGuard()` old against new
  line by line, `describeRecipientsOfConnection()` against both guards and `EvalOutboundRecipientsService`
  (`findEvalContextReason()`, `checkEmailRecipients()`, `checkPhoneRecipient()`, `checkRecipientWithoutTestSink()`),
  `listConnections()`, the changelog and the touched references as the host developer reads them.
- Checks run: `vendor/bin/phpunit` green (9669 tests, 58788 assertions, 346 skipped; 8 deprecations, 3 PHPUnit
  deprecations, 46 notices, no failure); `ddd-knowledge-check release --since v0.26.5` (Core 3.62.0) reports only the version of
  `composer.json` (0.26.5 until the release); coverage 8 new symbols (8 of them members of classes the tag had), 8
  named, 0 left out with a reason, 0 not named; consistency 5842 symbols and 241 links, 0 findings.
- Verified against the code:
  - The send guard refuses exactly what it refused before. The harness check is unchanged (only its text names the
    connection). The early return `isProductionStage() || provider === FAKE` became
    `!isStageRecipientGuardApplied()`, which is `provider !== FAKE && !isProductionStage()` negated, on the same
    configuration (`getAgentConnectionsConfiguration()` returns `AgentConnectionsConfiguration::current()`). The chat
    channel loop, the files and contacts exemption and the allow-list comparison (`mb_strtolower($recipient)` in the
    lowercased list) are unchanged. `isEvalRunConversationOfCall()` is the former inline expression. Every changed
    line only rewrites the refusal text; `getLabel()` cannot throw. No input refused before is allowed now.
  - The line equals the enforcement: FAKE → any address (both guards return early on FAKE); harness call through a
    real connection → none; production outside eval context → any address; outside production → the stage list
    (addresses for mail, calendar, files and contacts; the other entries under `text messages`) and `posts: only` the
    internal channels; eval context (the same `findEvalContextReason()` with the same acting account,
    `findActingAccountId()` on both sides, and the open eval scope) → the test inboxes and domains, the test numbers
    (the host's additional ones included), `shares: none` and `posts: none` (both go through
    `checkRecipientWithoutTestSink()`, always blocked in eval context); stage and eval together → the intersection.
  - What a member sees: the stage allow-list was shown to every member before (`stageRecipientNote`); new are the
    internal channel ids and, in eval context only, the test inboxes and numbers. Accepted: non-production
    configuration, shown only for connections usable in the conversation; documented in agent-connections.md.
  - `stageRecipientNote`: no web type, admin DTO, generated client, test, fixture or skill in this repository names it
    (only the changelog and this file); none in the sandbox, browser or clouddrive modules. It was a field of a
    model-facing MCP result only; the admin endpoints never carried it, and the surface snapshot pins tool
    descriptions, not results (the changed `listConnections` description moves a host's pinned surface, as any
    description change does). A patch fits; the changelog names the replacement.
- Findings (none blocking):
  - Non-blocking: `STAGE_RECIPIENT_REFUSED` lists the whole stage allow-list, numbers included, for a mail refusal
    (AgentConnectionOperationsService.php:1172), while `recipients` lists only the addresses for mail; the refusal text
    and its audit row carry the list in clear.
  - Non-blocking: a files-only real connection in eval context reads "only <test inboxes>; shares: none"
    (AgentConnectionOperationsService.php:1083): the first clause applies to no send of that connection.
  - Non-blocking: `listConnections` now reads the permissions of every connection and the internal channels of every
    chat connection outside production (one query each per connection).
- Docs fixed in this pass: agent-connections.md (who sees the `recipients` line, the allow-list in the stage refusal
  and its audit row, the line is description only).
