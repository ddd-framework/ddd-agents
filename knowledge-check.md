# Knowledge check 0.48.1

Version: 0.48.1
Since: v0.48.0

## Changelog entries

- fix(context): the tool-result token budget moves only at a turn change (`AIConversation::resolveToolResultRetention()`
  budgets only the results before the newest turn initiator, `AIConversationMessages::isTurnInitiatorMessage()`). —
  `ddd-module-agents-context-specialist` › references/context-reduction.md, section 2 "Token budget by fit" (this
  pass: what bounds the running turn instead, the delegation child, a tail without initiator) and section 9 (symptoms
  reworded: results vanish at the next turn, a long turn's input grows); references/prompt-cache-and-stable-prefix.md
  section 7 "What breaks the cache" (row "A tool result stubbed later"); references/what-the-model-sees.md (the stub
  rule names the earlier turn).
- fix(wire): the previous call's cache marker on the Responses API follows the newest usage-stamped row
  (`ArgusAIAgentConversation::$previousCallsStampedRowWirePosition`), the newest assistant entry as fallback. —
  references/prompt-cache-and-stable-prefix.md, the marker paragraph of the Responses API (normal call).
- fix(wire): a Responses call that does not move the reasoning cut also marks the entry before the recorded cut
  (`previousReasoningAnchorCutWirePosition`, the fourth slot). — the same paragraph ("Normal call: … four").

## New symbols

1 new public symbol since v0.48.0 (a member of a class the tag had): `ArgusAIAgentConversation::$previousCallsStampedRowWirePosition`,
named by references/prompt-cache-and-stable-prefix.md; 0 left out, 0 not named. `AIConversation::findRunningTurnStartPosition()`
is protected (not counted).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. The context skill's
  description already routes "cached tokens drop to zero", "the context grows" and "compaction never fires".
- References and READMEs updated in this pass: context-reduction.md (section 2: "Compaction bounds the running turn"
  replaced by what is true — compaction runs after a turn and never covers the unfinished one, so the step budget
  `RunSettings::$maxStepsPerTurn` bounds it; a delegation child's results are never budget-stubbed; a tail without
  initiator is all running turn; section 9: two symptom rows reworded, one added), prompt-cache-and-stable-prefix.md
  section 7, what-the-model-sees.md.
- Stale knowledge: prompt-cache-and-stable-prefix.md section 7 still said "the token budget can still stub a result
  within a turn"; context-reduction.md section 9 said "Old tool results vanish mid-task → the token budget"; fixed.
  web-research.md ("never stubbed by the budget") and design-decisions.md hold. Still stale, left to the builder (see
  findings): CHANGELOG `## Unreleased` "compaction bounds the running turn" and the docblock of
  `AIConversation::resolveToolResultRetention()` "The running turn is bounded by compaction".
- `ddd-standards`: no token, link, secret, env variable or setting added.
- Trigger questions:
  - "Every call of a long import turn on the Responses API reads only the base prompt from the cache once the turn's
    tool results pass the budget. Why?" → `ddd-module-agents-context-specialist` (context-reduction.md section 2,
    prompt-cache-and-stable-prefix.md section 7).
  - "After a task-plan bounce the next call has 0 cached tokens; which item does the previous call's marker go on?" →
    `ddd-module-agents-context-specialist` (prompt-cache-and-stable-prefix.md, the Responses marker paragraph).

## Review findings

Blocking (owner decision on behaviour, then CHANGELOG and docblock):

- (b) does NOT hold: nothing bounds the running turn by tokens any more. Compaction is called only after the turn's
  loop returned (src/Domain/AI/Services/Conversations/AIConversationAgentService.php:330-334, also between the chunks
  of a chunked turn) and its leaf planner stays below the unfinished turn and the oldest unanswered inbound
  (src/Domain/AI/Entities/Conversations/AIConversation.php:4492-4495 via `getCompactionSettleFloorIndex()` :4384), so
  it never covers a row of the running turn; continuation signals are no initiators
  (AIConversationMessages.php:423-430), so a chunked turn is one running turn up to `RunSettings::MAX_STEPS_PER_TURN_CEILING`
  (120) steps. Before, the budget held the seen results of the turn near `toolResultTokenBudget` (24k); now every
  result of the turn stays (AIConversation.php:3711). A turn of many large reads can pass the model window, and the
  compaction trigger (`shouldConsiderCompaction()` :3926, newest stamped `inputTokens`) fires only after it. Delegation
  children (one turn, never compacted, :330) lose their only in-turn bound. The claim "compaction bounds the running
  turn" (CHANGELOG.md:11, AIConversation.php docblock of `resolveToolResultRetention()`) is false. Options: an in-turn
  high-water budget (stub only above a much larger in-turn cap, in batches, e.g. once per N calls or when the newest
  `inputTokens` passes a share of the compaction threshold), or accept and document the step budget as the bound.

Not blocking:

- (a) holds. Responses: the system item carries one marker (base prompt; `marksBeforeLoadedSkills` and `marksEnd`
  false, ArgusAIAgentConversation.php:1244-1249), free slots = 4 − 1 − 1 = 2 (:1250). Normal call: newest stable (1) +
  image-cut or previous call (1, needs ≥ 1) + anchor cut (1, needs ≥ 2, :1273) = 4; cut call: stable + two cut markers
  (needs ≥ 2, :1256-1257) = 4. `addPromptCacheBreakpointToLastTextMessageBefore()` adds at most one and never a second
  on a marked part (:1540-1560); appended history items carry no markers. Backstop: `AgentResponsesRequestComposer::composeBody()`
  throws above `MAX_PROMPT_CACHE_BREAKPOINTS` (Wire/AgentResponsesRequestComposer.php:34-37).
- (c) acceptable: position 0 = no budget stubbing in a tail without initiator; the turn window then stubs nothing
  either (unchanged). Such a tail follows settled rows (the settle floor keeps an unanswered inbound in the tail), so
  the next compaction round can cover it — unlike the running-turn case above.
- (d) Chat Completions (explicit breakpoints, not Responses) and Anthropic: the new marker code is inside the
  `$usesResponsesApi` branch (:1259); the Messages wire keeps `addPromptCacheBreakpointToPreviousCallsMessagesWireMessage()`
  (unchanged). The stamped position is computed on every fold and reset per fold (:1768), read only on Responses.
  The budget change applies to every wire (and to `AgentRepeatedToolCallCheck::findReusablePriorRead()`, which reads
  the same retention, so "still above" stays consistent with the wire).

## Checks

- `php tests/Support/bin/phpunit.php`: 10,368 tests, 61,938 assertions, OK (392 skipped without a database;
  8 deprecations, 3 PHPUnit deprecations, 2 notices, none failing).
- `vendor/bin/ddd-knowledge-check release --since v0.48.0 --dir .` (composer.json version set to 0.48.1 for the run,
  restored after): 1 new symbol, 1 named, 0 left out, 0 not named; consistency 7,688 symbols and 250 links,
  0 findings; OK.
