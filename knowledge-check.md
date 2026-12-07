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

- Pending.
