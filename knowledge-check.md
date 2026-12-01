# Knowledge check 0.14.3

Version: 0.14.3
Since: v0.14.2

## Changelog entries

- **Fixed: a bookkeeping model that does not exist no longer stops a writing tool call** — .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md (section 10, Record changes)
- **Fixed: a silent opening of a voice call is rescued** — .claude/skills/ddd-module-agents-voice-specialist/references/call-life-and-session-worker.md (A silent opening; test table); .claude/skills/ddd-module-agents-voice-specialist/SKILL.md (routing row)
- **Fixed: a voice sample is asked for in the form of a call's opening and a silent one is spoken again** — .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md (voice samples)
- **Added: `directiveInheritance` on purposes; a schedule purpose adds its body after `Schedule.Run`'s** — .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/purposes-seeded-plan-done-criteria.md (key table, Inheritance); .claude/skills/ddd-module-agents-skills-and-purposes-specialist/templates/purpose.md; .claude/skills/ddd-module-agents-skills-and-purposes-specialist/SKILL.md (symptom row); .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md (A purpose of the schedule's own, the purpose); .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md (rule 9, routing row)

## New symbols

- `AgentToolCallRecordChangeCapture::collectBookkeepingTableNames()` (protected) — turn-trace-and-inspect.md, CHANGELOG.
- `AgentVoiceSessionContextsService::buildOpeningRequestInstruction()` — call-life-and-session-worker.md, CHANGELOG.
- `AgentLiveVoiceSessionsService::sendOpeningRequestWhenTheLineIsStillSilent()`, the protected
  `buildOpeningRequestInstruction()`, constants `GREETING_SECOND_NUDGE_AT_TICK`, `GREETING_LATEST_RUNNING_SECONDS`,
  properties `$callerHasSpoken`, `$secondGreetingRequestSent` — call-life-and-session-worker.md, CHANGELOG.
- `LiveVoiceSampleSynthesizer::MAXIMUM_ATTEMPTS`, `synthesizeInOneSession()` — routes-ring-tools-and-admin.md, CHANGELOG.
- `AIConversationPurposesService::combineInheritedDirective()`, constants `FRONTMATTER_KEY_DIRECTIVE_INHERITANCE`,
  `DIRECTIVE_INHERITANCE_REPLACE`, `DIRECTIVE_INHERITANCE_APPEND` — purposes-seeded-plan-done-criteria.md, CHANGELOG.
- Purpose frontmatter key `directiveInheritance` (`append` | `replace`) — purposes-seeded-plan-done-criteria.md (key
  table), templates/purpose.md, schedules-and-unattended-runs.md.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.3 change: the `## Unreleased` entries and the touched references read
against `git diff v0.14.2..HEAD` (three commits) and the code they name (`AgentToolCallRecordChangeCapture`,
`AgentVoiceSessionContextsService`, `AgentVoiceSessionContext`, `AgentLiveVoiceSessionsService`,
`LiveVoiceSampleSynthesizer`, `AIConversationPurposesService`, `config/app/AI/Purposes/Schedule/Run.md`);
`ddd-knowledge-check check` and `release --since v0.14.2` and the `DeveloperSkill` tests run after the pass.

- Skills new or updated, their `description` triggers: no description changed. The voice, skills-and-purposes and
  autonomy descriptions already name the call life, purpose inheritance ("every frontmatter key and its YAML traps")
  and a schedule's own run purpose; the new symptoms went into routing tables: voice (the agent stays silent at the
  start of a call), skills-and-purposes (a child purpose's body drops the parent's directive), autonomy (a schedule
  purpose with replies that are the run's work).
- References and READMEs updated: call-life-and-session-worker.md, routes-ring-tools-and-admin.md,
  turn-trace-and-inspect.md, purposes-seeded-plan-done-criteria.md, templates/purpose.md,
  schedules-and-unattended-runs.md; CHANGELOG corrected (below).
- Stale knowledge removed: none found; no reference said that a child's body must copy `Schedule.Run`'s.
- Trigger questions:
  - "A tool call fails with Class not found for a DB…Model of another package" → observability ›
    turn-trace-and-inspect.md (Record changes).
  - "The agent says nothing when the call starts until I speak" → voice › call-life-and-session-worker.md (A silent
    opening).
  - "Voice sample generation fails with no speech for some voices" → voice › routes-ring-tools-and-admin.md.
  - "My schedule purpose's body replaced the run's report rules / my support run refuses to reply to customers" →
    autonomy › schedules-and-unattended-runs.md; skills-and-purposes › purposes-seeded-plan-done-criteria.md.
- Findings and fixes:
  - call-life-and-session-worker.md: what counts as the caller having spoken (`session.input_transcript.delta`), the
    flags and their reset at attach (two requests per worker, not per call), the age check through
    `getRunningSecondsAt()` and that a call without `startedAt` is not age-checked, the voice log lines, how the request
    text is built (direction + voice-settings language) and that it follows a host's opening prompt override; the
    measurement date and a wrong version reference ("of 0.14.1", the conditional request is older) removed.
  - routes-ring-tools-and-admin.md and CHANGELOG: a sample session that could not be opened is retried too (the same
    `InternalErrorException`), and only opened sessions are booked (a connect failure throws before booking) — "every
    attempt is booked" corrected.
  - purposes-seeded-plan-done-criteria.md: the three constants named; an unknown or wrongly cased value reads as
    `replace` without a warning; a purpose without `inheritsFrom` is unaffected.
  - turn-trace-and-inspect.md: the skip of a missing bookkeeping model class and `collectBookkeepingTableNames()`.
- Open points:
  - `AgentVoiceSessionContextsService::buildOpeningRequestInstruction()` and the `LiveVoiceSampleSynthesizer` docblocks
    in src carry a measurement date; code comments, not changed in this docs-only pass.
  - An unknown `directiveInheritance` value is silently read as `replace` (purpose files have no key lint).
