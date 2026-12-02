# Knowledge check 0.14.7

Version: 0.14.7
Since: v0.14.6

## Changelog entries

- **Fixed: a lost or stalled provider connection no longer ends a voice call as `COMPLETED`** —
  .claude/skills/ddd-module-agents-voice-specialist/references/call-life-and-session-worker.md (the call's end
  reasons; "A lost connection, a model that does not answer"; "When a call ends" table rows);
  .claude/skills/ddd-module-agents-voice-specialist/references/adopting-voice.md (`limits.sidebandStallSeconds`);
  README.md (Voice); config/app/AI/agentVoice.php (comments)
- **Fixed: a model that does not answer is no longer taken for a quiet caller** —
  call-life-and-session-worker.md (same section; the `speechSilentNudgeSeconds` row); adopting-voice.md
  (`limits.providerAnswerStallSeconds`); .claude/skills/ddd-module-agents-voice-specialist/references/override-points.md
  (`getProviderAnswerStalledPromptName()`, `buildProviderAnswerStalledInstruction()`); README.md (Voice)
- **Added: diagnostics of the provider connection** — call-life-and-session-worker.md (the minute line of the voice
  log, its file, the `provider.*` trace events, "Reading such an end"); SKILL.md troubleshooting row
- **Added (web)** — web/README.md (band titles of an ended call; the admin list's end reason filter);
  .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md (admin filter
  `endReason`, labels)
- **Fixed: an oversized trace payload is cut once** — CHANGELOG; call-life-and-session-worker.md tests table
  (`AIConversationTraceEventPayloadTest`); behaviour internal to `AIConversationTraceEvent::setPayloadArray()`

## New symbols

No new class or file-level public symbol (`ddd-knowledge-check coverage --since v0.14.6`: 0). New public members,
named by the knowledge:

- `AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST`, `AgentVoiceCall::END_REASON_PROVIDER_STALLED` — CHANGELOG,
  call-life-and-session-worker.md (values).
- `AgentVoiceConfiguration::$sidebandStallSeconds`, `$providerAnswerStallSeconds` — adopting-voice.md config table.
- `AgentVoiceAIPromptNames::APP_AI_VOICE_PROVIDER_ANSWER_STALLED` (`AI.Voice.ProviderAnswerStalled`) — CHANGELOG,
  call-life-and-session-worker.md.
- `AgentVoiceSessionContextsService::buildProviderAnswerStalledInstruction()` (public), override point
  `getProviderAnswerStalledPromptName()` (protected) — override-points.md, CHANGELOG.
- `AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_*` (seven) — call-life-and-session-worker.md, CHANGELOG.
- Protected worker hooks (`isLostSidebandClose()`, `isSidebandStalled()`, `recoverLostSideband()`,
  `endCallWithLostProviderConnection()`, `isCallerAwaitingAnAnswer()`, `remindTheModelWhenTheCallerGetsNoAnswer()`,
  `endCallWithUnresponsiveProvider()`, `logReceivedEventTypeCounts()`) — the named ones in
  call-life-and-session-worker.md; the rest are internal steps of the worker.
- web: `AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST`, `AGENT_VOICE_CALL_END_REASON_PROVIDER_STALLED`
  (module constants, not exported by `./voice`); six i18n keys — CHANGELOG, web/README.md.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: the commit 44eb274 (the only one since v0.14.6) read against the
voice skill, its references, README.md, web/README.md and the config comments; the code read where the documentation
names it (`AgentLiveVoiceSessionsService` tick order, `appendToVoiceLog()` / `getVoiceLogFilePath()`, the received
event names, `OpenAILiveVoiceProviderAdapter::mapSessionCloseReasonToEndReason()`, `./voice` entry exports).
`ddd-knowledge-check check` run after the pass.

- Skills new or updated, their `description` triggers: ddd-module-agents-voice-specialist — trigger "a call ended
  PROVIDER_STALLED / PROVIDER_CONNECTION_LOST" added (description shortened elsewhere to stay below 1,024 characters,
  double-quoted, no `#`); new troubleshooting row for the two end reasons, the two limits, the voice log and the trace.
- References and READMEs updated: adopting-voice.md (two limits with defaults), call-life-and-session-worker.md (log
  file and line form, "Reading such an end": admin label and filter, band title, trace order, what a run of each end
  points at), routes-ring-tools-and-admin.md (admin filter values), override-points.md (prompt hook),
  README.md (Voice paragraph), web/README.md (band titles, admin filter); CHANGELOG `## Unreleased` written (none
  existed for 44eb274); config/app/AI/agentVoice.php comment of `providerAnswerStallSeconds` names the prompt and the end.
- Stale knowledge removed: the "provider closed the session" row no longer says `COMPLETED` for a lost connection
  (already fixed in the commit); no other place claimed that `connection_lost` completes a call.
- Trigger questions:
  - "Our voice calls end with PROVIDER_STALLED — what does that mean and which setting changes it?" →
    ddd-module-agents-voice-specialist → call-life-and-session-worker.md (A lost connection, a model that does not
    answer); adopting-voice.md (`limits.providerAnswerStallSeconds`).
  - "The admin list shows 'Connection lost' for many calls; how do I find out whether the provider still sent
    anything?" → ddd-module-agents-voice-specialist troubleshooting row → the minute line of the voice log and the
    `provider.*` trace events.
- Findings and fixes:
  - CHANGELOG had no entry for 44eb274: written.
  - The documented voice log line used the event name `session.usage`; the provider's event is
    `session.usage.updated`: written so.
  - web/README.md would have implied the new end-reason constants are exported: `./voice` exports only the two older
    ones; documented as such.
- Open points (code or model-facing text, not changed in this docs pass):
  - `./voice` does not export `AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST` / `_PROVIDER_STALLED`.
  - The agent skill `config/app/AI/Skills/Agent/Voice.md` explains ENDED / EXPIRED / DECLINED to the agent but not the
    two new end reasons (e.g. that a lost connection may warrant a call back).
