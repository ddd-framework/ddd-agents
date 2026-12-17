# Knowledge check 3.3.2

Version: 3.3.2
Since: v3.3.1

## Changelog entries

- **fix(delegation): a helper that ends leaves no call open.** — `ddd-module-agents-autonomy-specialist` › references/delegation-and-sub-agents.md (the paragraph on settled call rows of a tool run and of an ended child: `AIConversationAgentService::settleOpenToolCallRowsOfEndedChild()`, `AIConversationAgentService::CALL_ENDED_WITH_ITS_SUB_AGENT_RESULT`). No stale text: nothing said a tool-run row stays PENDING.

## Trigger questions

- "A helper's step stays 'queued' after the helper failed" → `ddd-module-agents-autonomy-specialist` (delegation and sub-agents).

## Standards

- No token, secret, setting or foreign input touched.
