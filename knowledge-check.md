# Knowledge check 0.44.1

Version: 0.44.1
Since: v0.44.0

## Changelog entries

- **Fixed: the voice never claims to see the caller.** Every voice briefing ends with the new prompt `AI.Voice.Perception` (`AgentVoiceAIPromptNames::APP_AI_VOICE_PERCEPTION`, `AgentVoiceSessionContext::buildPerceptionInstructions()`, appended by `buildSpokenDeliveryInstructions()`): the voice only hears the caller, has no camera and no view of the screen or room, knows a picture or a page only from a tool result, never describes the caller or their surroundings, and says plainly no when asked whether it sees them. `AI.Voice.SpeechDelivery` no longer tells the model to fill every silence; small talk and a pause stay with what was said or what a tool returned. A per-response instruction of an application (which replaces the briefing on the OpenAI Realtime API) carries the perception sentence itself. — `ddd-module-agents-voice-specialist` › override-points.md (the paragraph on what every briefing carries: `buildSpokenDeliveryInstructions()`, `buildPerceptionInstructions()`, `APP_AI_VOICE_PERCEPTION` = `AI.Voice.Perception`, the per-response note that repeats it); the prompt files `config/app/AI/Prompts/AI/Voice/Perception.md` and `SpeechDelivery.md`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentVoiceAIPromptNames::APP_AI_VOICE_PERCEPTION` | src/Domain/AI/Entities/Voice/Prompts/AgentVoiceAIPromptNames.php | .claude/skills/ddd-module-agents-voice-specialist/references/override-points.md |
| `AgentVoiceSessionContext::buildPerceptionInstructions()` | src/Domain/AI/Entities/Voice/Calls/AgentVoiceSessionContext.php | .claude/skills/ddd-module-agents-voice-specialist/references/override-points.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-voice-specialist` keeps its `description` (1,021 of 1,024 characters, no unquoted hash): "changing a prompt" and the voice channel route a voice that says it sees the caller there; no room for a further trigger without dropping one. The routing table row "Briefing" already names `AgentVoiceSessionContext` and `AgentVoiceAIPromptNames`.
- References and READMEs updated: voice-specialist › override-points.md (with the fix: what every briefing carries, its end with the perception, the per-response note of an application). No README change: no route, command, setting, web export or host step.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no skill, reference, README or prompt still quotes the old SpeechDelivery wording that silence is the model's to fill or that the line must never go quiet (only the regression test asserts its absence); no knowledge claims the voice sees the caller, a camera, the screen or the room (`AI.Voice.AnswerShownInTheChat` already says not to guess what a shown answer looks like). The docblock of `AgentVoiceAIPromptNames::APP_AI_VOICE_GROUP_WORDS` called the group words rule "the last line of the speech delivery" — now it sits before the perception. No symbol renamed or removed. `ddd-standards`: no token, HMAC, link format, secret or env variable in the diff.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "On a voice call the agent said it could see a poster behind me and that it has camera access — where is that told to the model?" → `ddd-module-agents-voice-specialist` (override-points.md: `buildPerceptionInstructions()`, prompt `AI.Voice.Perception`)
  - "Our application sends its own per-response instruction to the realtime voice model — what must it repeat so the voice does not describe the caller?" → `ddd-module-agents-voice-specialist` (override-points.md: the perception sentence, the briefing replaced by a per-response instruction)
