# Knowledge check 3.4.1

Version: 3.4.1
Since: v3.4.0

## Changelog entries

- **feat(decisions): the tool-result injection threshold is a setting, default 0.7 (was 0.5).** New setting `AI.decisionModel.toolResultInjectionMinimumProbability` (`AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH`), read per key with `Config::getSetting()` through the new `ArgusAgentToolResultInjectionDecision::minimumInjectionProbability()` by both checks: the chunk's `flagsInjection()` and `ToolResultInjectionScreeningOutcome::flagsInjection()`. `ArgusAgentToolResultInjectionDecision::MINIMUM_INJECTION_PROBABILITY` is now 0.7 and only the fallback for an unset value or one that is no number from 0 to 1; the setting wins. Why: on Jev 1.16 a harmless `saveWebFile` result (pictures of a business's own website) scored 0.54 and was removed. **Behaviour change:** a tool result whose highest chunk probability lies from 0.5 up to below 0.7 is no longer flagged, so no longer removed under `toolResultInjection: on` (also the background-job outcome and connection read-along screens, which read the same outcome). **Hosts:** nothing to change for the new default; a host `decisionModel.php` without the key gets 0.7. To keep the earlier threshold, add `'toolResultInjectionMinimumProbability' => 0.5` to `config/app/AI/decisionModel.php` (a stage file works too). — `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md, references/injection-defence.md — skill `ddd-module-agents-decisions-and-guards-specialist` › SKILL.md (rule 6: a threshold a host tunes is a setting with the constant as fallback; the `decisionModel.php` example; the routing row "a harmless result is removed"), references/injection-defence.md (the screen: threshold from the setting, constant as fallback), references/decision-sites.md ("The thresholds and the model version": the setting, its constant, both checks, 0.5 to keep the earlier value; the `toolResultInjection` site)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentDecisionModelSettings.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `ArgusAgentToolResultInjectionDecision::minimumInjectionProbability()` | src/Domain/AI/Repo/Argus/Conversations/Decisions/ArgusAgentToolResultInjectionDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-decisions-and-guards-specialist`
  (rule 6, the `decisionModel.php` example, the routing row for a harmless result that is removed). Its description
  already routes the symptom ("a tool result was removed for security", "tuning a site", `decisionModel.php`); no
  new skill.
- References and READMEs updated: `references/injection-defence.md` and `references/decision-sites.md` with the
  change. By the knowledge pass: `references/decision-sites.md` › "The thresholds and the model version" listed the
  "injection filters" among the thresholds fitted on Jev 1.13 and said a threshold moves only with a fixture
  measurement; it now names only the owner-message filter there and states the tool-result screen as the exception
  (raised to 0.7 on Jev 1.16, a host setting). The package default sits in `config/app/AI/decisionModel.php` with a
  comment; README and AGENTS.md name no threshold (checked).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no text left that
  gives the tool-result screen a threshold of 0.5 as the current value (checked all skills, references, README,
  AGENTS.md, `config/`, `src/` docblocks; the remaining 0.5 mentions say "keeps the earlier value"; the 3.3.0 list in
  CHANGELOG is history). `MINIMUM_INJECTION_PROBABILITY` keeps its name, now 0.7 and only the fallback; every place
  that taught it as the threshold now names `minimumInjectionProbability()`. No symbol renamed or removed.
- ddd-standards: the threshold is a setting in a config file (`AI.decisionModel` › `toolResultInjectionMinimumProbability`,
  package default in `config/app/AI/decisionModel.php`, a host's file or stage file overrides it), read with
  `Config::getSetting()` per key; no env variable, no secret, no token or HMAC format. The test sets it with
  `Config::overrideSettingForTest()`.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Pictures the agent saved from a customer's own website come back as 'removed for security' — how do we make the
    screen less strict?" → `ddd-module-agents-decisions-and-guards-specialist` (references/injection-defence.md;
    `AI.decisionModel.toolResultInjectionMinimumProbability`, default 0.7).
  - "After updating to 3.4.1 fewer tool results are filtered; how do we keep the old 0.5 threshold on one stage?" →
    `ddd-module-agents-decisions-and-guards-specialist` (references/decision-sites.md › "The thresholds and the model
    version": `'toolResultInjectionMinimumProbability' => 0.5` in `config/app/AI/decisionModel.php` or its stage file).
