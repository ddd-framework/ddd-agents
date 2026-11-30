# Knowledge check 0.14.1

Version: 0.14.1
Since: v0.14.0

## Changelog entries

- **Changed: the default model of the OpenAI live provider is `gpt-live-1` again** (`provider.openAiLive.model` of — .claude/skills/ddd-module-agents-voice-specialist/references/adopting-voice.md (settings table, `provider.openAiLive.model`); config/app/AI/agentVoice.php; docblocks of `OpenAILiveVoiceProviderAdapter` (`LIVE_MODEL`), `AgentVoiceSettings` and `AgentVoiceCallAdmissionService::findSessionModel()`

## New symbols

None. No public symbol was added, renamed or removed since v0.14.0 (one constant value changed:
`OpenAILiveVoiceProviderAdapter::LIVE_MODEL`).

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.1 change: the `## Unreleased` entry read against `git diff
v0.14.0..HEAD` (one feature commit; one CI-only commit, no knowledge impact); `ddd-knowledge-check check --since
v0.14.0`, the `DeveloperSkill` contract tests and the voice suite run after the pass.

- Skills new or updated, their `description` triggers: none needed. `ddd-module-agents-voice-specialist` names the
  provider seam and the GPT-Live adapter and "adopting voice" in its description; the default model is a setting,
  documented in its reference, not a trigger.
- References and READMEs updated: voice › adopting-voice.md settings table (default `gpt-live-1`, `gpt-live-1.1`
  selectable by `model`, both in ddd-ai's catalog) — done in the change itself; nothing further needed.
- Stale knowledge removed: a full search (`grep -R` over `.claude/skills/`, README.md, AGENTS.md, web/, config/, src/)
  found no remaining statement that the default is `gpt-live-1.1`. The 0.6.12 section of CHANGELOG.md that made
  `gpt-live-1.1` the default stays as history. `gpt-live-1.1` in test doubles and fixtures is an explicit test value,
  not a default claim.
- Trigger questions:
  - "Which live model do voice calls use, and how do we switch to `gpt-live-1.1`?" → `ddd-module-agents-voice-specialist`
    › adopting-voice.md (settings table, `provider.openAiLive.model`); CHANGELOG Unreleased.
  - "Our calls are priced under `OPENAI.GPT_LIVE_1` again after the update" → voice › adopting-voice.md (catalog model
    found by name or `externalId`).
- Findings and fixes: none. The knowledge already matched the code; this file is the only change of the pass.
