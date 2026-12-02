# Knowledge check 0.14.8

Version: 0.14.8
Since: v0.14.7

## Changelog entries

- **Fixed: a delegation's status line never reaches the call as its answer.** —
  .claude/skills/ddd-module-agents-voice-specialist/references/call-life-and-session-worker.md (the worker's
  delegation bullet: status-only `{preCallMessage}` line is no answer, the marker is removed,
  `AgentVoiceSpokenAnswer::fromAnswerText()`); voice SKILL.md troubleshooting row; doc comment of
  `AgentCallTasksService::findAgentTaskOutcome()`
- **Fixed: a sentence a voice call left unanswered no longer shows a running turn.** —
  call-life-and-session-worker.md (paragraph on spoken sentences after the call's life);
  .claude/skills/ddd-module-agents-loop-specialist/references/run-claims-release-and-recovery.md ("A sentence a phone
  call left behind is no turn"); loop references/service-map.md (`isNewestOwnerTextLeftBehindByEndedCall()`);
  web/README.md (TurnTrace, "While the turn runs"); voice SKILL.md troubleshooting row; the agent's skill
  config/app/AI/Skills/Agent/Voice.md (a spoken sentence left without an answer)
- **Changed: a stop before the turn did any step writes `Stopped.`** — run-claims-release-and-recovery.md ("The stop
  text is the platform's"); .claude/skills/ddd-module-agents-specialist/references/host-duties.md (the host translates
  `STOPPED_BEFORE_ANY_STEP_REPLY`)
- **Fixed (web):** `./voice` exports the two provider end reasons — web/README.md (band titles of an ended call; the
  export list); web/public-api.json

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST` | web/public-api.json | web/README.md |
| `AGENT_VOICE_CALL_END_REASON_PROVIDER_STALLED` | web/public-api.json | web/README.md |

New public members, named by the knowledge: `AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY` (CHANGELOG,
run-claims-release-and-recovery.md, host-duties.md), `AIConversationRunClaimsService::isNewestOwnerTextLeftBehindByEndedCall()`
(CHANGELOG, run-claims-release-and-recovery.md, service-map.md, call-life-and-session-worker.md). Protected helpers
`hasTurnStepSinceNewestOwnerText()` and `buildNewestOwnerTextIndexSubquery()` and the new optional argument of
`buildStoppedByOwnerText()` are internal steps of the stop.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: the commits 77a5950 and 6af2428 read against the voice, loop and
agents skills (host-duties.md), README.md, web/README.md and the agent's skill Agent.Voice; the code read where the
documentation names it (`stopLiveTurn()`, `isTurnStoppableUnderRowLock()`, the new step query, `findAgentTaskOutcome()`,
`AgentVoiceSpokenAnswer::fromAnswerText()`, `derive-agent-activity.ts`, the `./voice` entry). `ddd-knowledge-check
check` run after the pass: 0 findings.

- Skills new or updated, their `description` triggers: no description changed (voice 1,021 and loop 1,011 characters,
  no room and the existing triggers cover the area); ddd-module-agents-voice-specialist got a troubleshooting row for
  a working line or Stop button after a call and a status line heard as an answer.
- References and READMEs updated: host-duties.md ("without one all three are English": the row names three texts
  now), loop service-map.md (`isNewestOwnerTextLeftBehindByEndedCall()` in the public methods of
  `AIConversationRunClaimsService`), web/README.md (a sentence a call left behind is no turn in flight), voice
  SKILL.md (troubleshooting row); the agent's skill Agent.Voice explains `PROVIDER_CONNECTION_LOST` /
  `PROVIDER_STALLED` (the call dropped on the platform's side, offer to call again at the owner's next message, never
  call unasked) and an unanswered spoken sentence above a call-ended marker (taken into account with the owner's
  next message). The test `AgentVoiceSkillFileTest` passes with the changed text.
- Stale knowledge removed: web/README.md no longer says that an application compares the two provider end reasons as
  strings (fixed with the change); the previous open point "`./voice` does not export the two end-reason constants"
  is closed; host-duties.md "both are English" corrected.
- Trigger questions:
  - "After the owner hung up mid-sentence the chat shows a Stop button and stopping writes 'I stopped here at your
    request' — why?" → ddd-module-agents-voice-specialist troubleshooting row → call-life-and-session-worker.md;
    ddd-module-agents-loop-specialist → run-claims-release-and-recovery.md (no turn for a sentence a call left behind;
    `Stopped.` for a stop before any step).
  - "The voice agent read '{preCallMessage} loading the numbers' to the caller as the result of a delegation" →
    ddd-module-agents-voice-specialist → call-life-and-session-worker.md (the delegation bullet of the worker).
- Findings and fixes:
  - host-duties.md said "both are English" after a third text was added: corrected.
  - The service map did not list the new public method: added.
  - Agent.Voice did not explain the two provider end reasons (open point of 0.14.7) nor the sentence a call left
    behind: added.
  - web/README.md did not tell a host that the chat's activity derive ignores a sentence a call left behind: added.
- Open points: none.
