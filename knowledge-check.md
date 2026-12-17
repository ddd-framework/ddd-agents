# Knowledge check 3.3.1

Version: 3.3.1
Since: v3.3.0

## Changelog entries

- **fix(activity): a helper that failed mid-call no longer keeps the turn "running".** — the docblock of `AgentActivityLinesService::isTurnRunning()` states the rule; no skill text claimed a helper's stale row keeps the turn open. No new public symbol.

## Trigger questions

- "The chat shows '1 helper working' after the answer arrived" → `ddd-module-agents-observability-specialist` (activity lines, `app:agent:activity-lines`).

## Standards

- No token, secret, setting or foreign input touched.
