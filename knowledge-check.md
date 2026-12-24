# Knowledge check 3.25.0

Version: 3.25.0
Since: v3.24.2

## Changelog entries

- **The default judge of judged eval cases is Claude Opus 5.6** (`AgentEvalJudgedRunService::getDefaultJudgeModelName()`, used when `AI.evalSuite.judgeModelName` is null or empty and the run names no `--judge-model`), was Opus 5.5. Verdicts of two judges are not comparable: a host on the package default starts its judged baselines anew, or keeps the old judge with `'judgeModelName' => 'ANTHROPIC.CLAUDE_OPUS_5_5'` in its `config/app/AI/evalSuite.php`. Requires `mgamadeus/ddd-ai` 4.8.0 (the Opus 5.6 catalog entry); the floor is `^4.8`. A conversation, a schedule or a setting that stores Opus 5.5 keeps it: nothing moves to 5.6 by itself. — skill `ddd-module-agents-observability-specialist` › `references/evaluation-fixtures.md` (`AI.evalSuite` keys: `judgeModelName` null = the package's default) and `references/console-commands.md` (`--judge-model`: default `AI.evalSuite.judgeModelName`, else the package's); `ddd-module-agents-specialist` › `references/config-map.md` (`evalSuite.php`: the package's judge and driver). These name no model, so they stay true; the model itself is named in the changelog and the docblock of `config/app/AI/evalSuite.php` points to `getDefaultJudgeModelName()`. Forced tool choice lists: `ddd-module-agents-context-specialist` › `references/what-the-model-sees.md`, `ddd-module-agents-loop-specialist` › `references/stall-and-final-text.md`; reasoning carry-over: `ddd-module-agents-context-specialist` › `references/prompt-cache-and-stable-prefix.md`.

## New symbols

None: no public symbol is new since v3.24.2.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no `SKILL.md` changed; the descriptions of `ddd-module-agents-observability-specialist` (judged runs, `AI.evalSuite`, `--judge-model`) and of the context and loop skills already route the topics. No new trigger needed, no new public symbol.
- References and READMEs updated: `references/what-the-model-sees.md` and `references/stall-and-final-text.md` (Opus 5.6 rejects a forced tool choice, as the ddd-ai 4.8.0 catalog sets `supportsForcedToolChoice` false), `references/prompt-cache-and-stable-prefix.md` (Opus 5.6 carries over `all` on the Messages wire, as the catalog sets it). Checked without change: `evaluation-fixtures.md`, `console-commands.md`, `config-map.md`, `config/app/AI/evalSuite.php` (all say "the package's default" without a model name). The npm side (`web/`) hard-codes no judge: the eval start screen shows `defaultJudgeModelName` from the server; the model names in its specs are fixtures.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed. Found by the pass and fixed before the release: the forced-tool-choice lists (the two references and the docblocks of `ArgusAIAgentConversation::sendsForcedToolChoiceAsNote()` and `ForcedToolChoiceAsNoteTest`) now name every model the ddd-ai 4.8.0 catalog marks with `supportsForcedToolChoice` false: Claude Opus 5.5 and 5.6, Sonnet 5.5, Fable 5.1 and 5.2.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Which model judges an eval case when I set no judge, and how do I keep the old one so my baselines stay comparable?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures, `AI.evalSuite.judgeModelName`; the changelog names Opus 5.6 and the pin to `ANTHROPIC.CLAUDE_OPUS_5_5`). "Why does a forced tool call on Opus 5.6 go out as `auto` with a `[SIGNAL:tool-expected]` line?" → `ddd-module-agents-context-specialist` › what-the-model-sees.
