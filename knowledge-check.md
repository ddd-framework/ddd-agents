# Knowledge check 0.48.1

Version: 0.48.1
Since: v0.48.0

## Changelog entries

- fix(context): the tool-result token budget moves only at a turn change (`AIConversation::resolveToolResultRetention()`
  budgets only the results before the newest turn initiator, `AIConversationMessages::isTurnInitiatorMessage()`). —
  `ddd-module-agents-context-specialist` › references/context-reduction.md section 2 "Token budget by fit (earlier
  turns)"; references/prompt-cache-and-stable-prefix.md section 7 (row "A tool result stubbed later");
  references/what-the-model-sees.md (the stub rule).
- feat(context): the running turn is bounded by batch (`AIConversation::findRunningTurnBatchStubbedIndexes()`,
  settings `ContextRetentionSettings::$runningTurnToolResultHighWaterTokens` /
  `ContextRetentionSettings::$runningTurnToolResultLowWaterTokens`, defaults
  `AIConversation::RUNNING_TURN_TOOL_RESULT_HIGH_WATER_BUDGETS` / `AIConversation::RUNNING_TURN_TOOL_RESULT_LOW_WATER_BUDGETS`
  times the budget). — context-reduction.md section 2 "Batch bound (running turn)" and "Never stubbed" (exempt results
  outside both bounds), section 9 (two symptom rows); prompt-cache-and-stable-prefix.md section 7 (row and the
  paragraph after the table: one change per batch, identical stubs between batches); what-the-model-sees.md.
- fix(wire): the previous call's cache marker on the Responses API follows the newest usage-stamped row
  (`ArgusAIAgentConversation::$previousCallsStampedRowWirePosition`), the newest assistant entry as fallback. —
  prompt-cache-and-stable-prefix.md, the marker paragraph of the Responses API (normal call).
- fix(wire): a Responses call that does not move the reasoning cut also marks the entry before the recorded cut
  (`previousReasoningAnchorCutWirePosition`, the fourth slot). — the same paragraph ("Normal call: … four").

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversation::RUNNING_TURN_TOOL_RESULT_HIGH_WATER_BUDGETS` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversation::RUNNING_TURN_TOOL_RESULT_LOW_WATER_BUDGETS` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `ArgusAIAgentConversation::$previousCallsStampedRowWirePosition` | src/Domain/AI/Repo/Argus/Conversations/ArgusAIAgentConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/prompt-cache-and-stable-prefix.md |
| `ContextRetentionSettings::$runningTurnToolResultHighWaterTokens` | src/Domain/AI/Entities/Conversations/Messages/ContextRetentionSettings.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |
| `ContextRetentionSettings::$runningTurnToolResultLowWaterTokens` | src/Domain/AI/Entities/Conversations/Messages/ContextRetentionSettings.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |

`AIConversation::findRunningTurnBatchStubbedIndexes()` and `findRunningTurnStartPosition()` are protected (not
counted); the first is named by context-reduction.md and prompt-cache-and-stable-prefix.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change; the context skill's
  description already routes "cached tokens drop", "the context grows" and "compaction never fires".
- References and READMEs updated: context-reduction.md (section 2 split into "Token budget by fit (earlier turns)" and
  "Batch bound (running turn)", with the clamp of a low-water mark above the high-water mark and the bound being off
  with `toolResultTokenBudget` < 1; "Never stubbed" names the exempt results as outside both bounds; section 9: row
  "a long turn misses the cache once every few dozen calls" and row "the running turn's input grows past the model's
  window"); prompt-cache-and-stable-prefix.md section 7 (row and paragraph); what-the-model-sees.md (stub rule).
- Stale knowledge removed: the draft pass's "the step budget (`RunSettings::$maxStepsPerTurn`) is the only bound of
  the running turn" in context-reduction.md section 2 and the section 9 row "The input of one long turn grows call
  after call → expected". web-research.md ("never stubbed by the budget") still holds: exempt results are outside the
  batch bound too. CHANGELOG and the docblock of `resolveToolResultRetention()` now describe the batch bound.
- `ddd-standards`: no token, link, secret or env variable; two settings, read from the purpose's `contextRetention:`
  map (config), not from env.
- Trigger questions:
  - "A 100-call import turn on the Responses API reads only the base prompt from the cache on most calls once its
    tool results pass the budget. Why, and what bounds the running turn now?" → `ddd-module-agents-context-specialist`
    (context-reduction.md section 2, prompt-cache-and-stable-prefix.md section 7).
  - "A delegation child's input keeps growing within its one turn; which setting caps it?" →
    `ddd-module-agents-context-specialist` (context-reduction.md section 2 "Batch bound", section 9).
  - "After a task-plan bounce the next call has 0 cached tokens; which item does the previous call's marker go on?" →
    `ddd-module-agents-context-specialist` (prompt-cache-and-stable-prefix.md, the Responses marker paragraph).

## Review findings

No blocking finding.

- (a) holds: the seen, non-exempt results of the running turn are bounded by high-water
  (src/Domain/AI/Entities/Conversations/AIConversation.php:3803-3833, called :3784-3790); covered for a long turn and a
  delegation child without owner row (tests/Domain/AI/Entities/MCPPackages/ToolDeclarationsReadByTheLoopTest.php,
  `testALongTurnIsBoundedByBatch…`, `testADelegationChildWithoutAnOwnerMessage…`). Unseen results and the newest
  result ride on top (by design).
- (b) holds: the walk runs forward from the running-turn start over the rows only (no call counter, no persisted
  state); the unseen floor only grows at the end, so a later call walks the same prefix and reaches the same batches.
  The tail is bounded by the compaction edge only (AIConversation.php:3270-3279), which does not move inside a turn.
  The test asserts the set only grows and changes in steps of ≥ 3.
- (c) sane, not validated: low ≥ high is clamped to high (:3786), which degrades to one stub per crossing (a cache miss
  per result, as before 0.48.1); high ≤ 0 stubs every seen result but the newest on every call; low ≤ 0 makes each
  batch keep only the newest. No crash, deterministic, but no warning either. With `toolResultTokenBudget` < 1 the
  batch bound is off even when the high-water mark is set (:3784). Documented in context-reduction.md section 2.
- (d) holds: Responses system item has one marker, free slots = 4 − 1 − 1 = 2
  (src/Domain/AI/Repo/Argus/Conversations/ArgusAIAgentConversation.php:1250); normal call: stable + previous call /
  image cut + recorded cut (needs ≥ 2, :1273) = 4; cut call = 4; `AgentResponsesRequestComposer` throws above
  `MAX_PROMPT_CACHE_BREAKPOINTS` (Wire/AgentResponsesRequestComposer.php:35).
- (e) holds: the purpose parser sets an int key only when `array_key_exists` (src/Domain/AI/Services/Conversations/Purposes/AIConversationPurposesService.php:319-326);
  missing keys stay null → defaults. Non-numeric values cast to 0 (see (c)).
- Remaining gap (documented): results of `MCPToolResultIsNeverStubbedByTheBudget` tools are outside the batch bound, so
  a turn of many large page reads is still unbounded until the turn ends (context-reduction.md section 9).
- Minor: results shorter than `ToolCall::MIN_RESULT_CHARS_TO_STUB` count in the batch walk and leave it as if stubbed,
  but the egress keeps them (ArgusAIAgentConversation.php:1860); the kept sum is understated by under 64 tokens each.
