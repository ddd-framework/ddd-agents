# Tool-call efficiency

**Reader:** host developer and package maintainer

The mechanisms that keep the model from spending calls on work it already did. Each is structural (the offer, the
dispatch) first; prose hints are the second line. What a tool declares to take part (`#[MCPToolEffect]`, result size,
`toLlmMarkdown()`) belongs to the tools skill.

**Contents:** 1. Re-loading a skill · 2. Repeating a read · 3. The repeat guard · 4. Optional "already fetched" hint ·
5. Shared documentation once, not per parameter · 6. Answering what was done · 7. Stubs that would be longer than the
result · Symptoms

## 1. Re-loading a skill

- **Under `systemPromptSwap`** the `load_skills` enum leaves out the loaded skills
  (`LoadSkillsTool::forCatalog()` with `OfferedSkillCatalog::$alreadyLoadedSkillNames`); the tool disappears when
  nothing is left to load (`LoadSkillsTool::hasLoadableSkills()`).
- **Under `conversationAppend`** the enum and the catalog stay the whole reachable catalog for the epoch
  (`OfferedSkillCatalog::buildReachableFor()`, nothing marked loaded) so the tools array never changes. The model is
  told instead: the LOADED_SKILLS header lists "Currently loaded" and their tools, and on a turn's first call the tail
  entry `[SIGNAL:skills] Loaded right now: …` names them (`AgentModelInput::loadedSkillsTailHint()`). Asking for a
  sub-skill without its root loads the root with it.
- **A step that only repeated `load_skills`** (every call of it `ToolCall::onlyRepeatedASkillLoad()`: it loaded
  nothing and named no name that is no skill) is not replayed once a newer such step exists: the older steps' call and
  result rows leave the wire (`ArgusAIAgentConversation::withoutStepsThatOnlyRepeatedSkillLoads()`; a prose head stays,
  a mixed step stays, kept under the server-state wire, whose provider holds the call). The NEWEST such step stays: with
  it gone the model saw nearly the same input again and made the same call. The next step's tail says
  `[SIGNAL:skills] <skill> is loaded — its tools are in your tool list now: call the tool.`, naming only skills that
  are loaded.
- **"Already loaded" names every tool behind the skill**: a `load_skills` call of a loaded skill is answered with the
  resident tools of that skill AND of its loaded sub-skills, then `Not loaded yet, its sub-skills: <name> (<tools>); …`
  for each sub-skill not loaded (`AIConversationMessage::loadSkillsFromToolArguments()`, `LoadSkillsSubSkillTools`);
  a model that asks for the root again usually looks for a tool a sub-skill brings.
- **The step after a step that only repeated loads** holds `load_skills` back (`turn.step.skillLoadsHeldBack`). A call
  of it anyway is answered with `LoadSkillsTool::buildResultOfHeldBackCall()` (head `LoadSkillsTool::RESULT_OF_HELD_BACK_CALL_HEAD`): not executed, the loaded skills and their
  tools, "call the tool now, or answer" — never "available again on a later step" (that sentence sent the model into the
  next load; `AgentStepToolRestriction::buildRefusalText()` keeps it for the other held-back tools only).
- **Varying names that keep loading nothing**: see the repeat guard (section 3), "unproductive loads".
- **A skill name that is no skill**: a name that equals ONE catalog name once the dots and the case are ignored loads
  that skill, and the answer starts `Loaded <name> (you wrote "<given>").`
  (`AISkillsService::resolveSkillNameIgnoringDotsAndCase()`). A call that still named a name that is no skill is
  stamped `ToolCall::$loadSkillsCallNamedNoSkill`: its answer says so and stays on the wire.

## 2. Repeating a read

`AIConversationToolCallHistory::getReusablePriorReadCall()` answers a repeated READ from the earlier result instead of
running it:

- the tool is a reusable read: `#[MCPToolEffect]` read-only and `resultIsReusedWithinTurn` true
  (`ToolCall::isReusableRead()`, `MCPToolEffectCatalog::isReusableReadToolName()`); the name never decides;
- the same normalized key: name plus arguments without `outputFormat` and `noCache`, keys sorted
  (`ToolCall::getNormalizedIdentityKey()`);
- completed in the CURRENT owner turn — the next owner message reads fresh, because data moves outside the
  conversation too;
- no completed call since that is not itself a reusable read — a write, or a read not declared reusable (exempt: the
  plan tools, `load_skills`, `delegate`, the owner report, `AIConversationMessages::NON_MUTATING_WORK_TOOL_NAMES` and
  tools that declare they keep earlier reads valid; a write refused as a duplicate does not count either), and no change signal since (an owner edit
  in a widget, a delegation whose sub-agents all ended, a connected channel);
- the earlier result is still on the wire: not stubbed by the retention boundary or the budget, its pictures still
  riding — still resolvable (captured in this invocation or re-resolvable from a durable store) and, together with the
  pictures of newer results, within the picture cap. Otherwise the read runs again, so a cleared result is never
  answered with "you already called this".

The repeat gets the earlier result again with a notice, so the model has the answer and keeps every tool
(`ToolCall::buildResultTextServedAgainOnARepeat()`): the words the tool rendered and, for a result in the executor's
structured shape (words only "Successful response for '<tool>'"), its `structuredContent` as JSON without
`backgroundOperations` — never longer than the first serve, both parts come out of the stored result. A
markdown-rendered result keeps its words only.

## 3. The repeat guard

`AgentRepeatedToolCallCheck` counts byte-identical calls of one signature per turn
(`AIConversationToolCallHistory::countCallsWithSignature()`): at `MAX_REPEATED_TOOL_CALLS` (3) the call does not run
and the model gets a corrective, one more aborts the turn. It is per turn (an owner who asks again next turn runs it
again) and distinct from the read reuse: the reuse answers a repeat, the guard stops a loop. It also reports a read
that already failed twice and a write already persisted. A call refused for now (`ToolCall::$wasRefusedTemporarily`)
counts in neither `countCallsWithSignature()` nor `countFailedCallsWithSignature()`, like a gate refusal — this includes a
busy service that names its retry time (a `ServiceUnavailableException` with `Retry-After`), so the retry its answer
asks for always runs. The call at the cap is stored FAILED with `wasRefusedAsDuplicate` (nothing ran); its answer says
"the work IS done" only when an identical call of the turn completed earlier, else that nothing is done
(`AgentRepeatedToolCallCheck::buildRepeatGuardCorrective()`; details: `ddd-module-agents-loop-specialist` ›
stall-and-final-text.md).

**Unproductive loads** (`load_skills` with VARYING names, which the identical-call count never catches): a call that
ran and loaded nothing (`ToolCall::$loadSkillsCallLoadedNothing`: loaded already, a name that is no skill) or whose
name a load gate refused (`ToolCall::$loadSkillsCallRefusedASkill`: plan, right, vision, binding, rail, a sub-skill
without its root) is unproductive (`ToolCall::isUnproductiveSkillLoad()`; a call the guard answered or the step held
back never ran and is none). From the `AgentRepeatedToolCallCheck::MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN`-th (3) such
call of the turn (`AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsInTurn()`, `AIConversationTurnMessages::countUnproductiveSkillLoadCalls()`)
the call still runs — a valid name still loads — and its answer gets `LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads()`:
"STOP loading", what is loaded with its tools, the only skills still loadable here (the offered catalog minus the
loaded and the base skills, at most `LoadSkillsTool::MAX_LOADABLE_SKILL_NAMES_LISTED`), that a refused name stays refused, and the moves left. The next step
answers without tools only when more than that many calls that loaded nothing follow each other with no progress between
them (`AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsSinceLastProgressInTurn()`,
`AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()`: a completed tool call, or a load that
loaded something, starts the count anew). So a load refused by a gate followed by a different, valid load keeps its
tools, and a long turn whose few repeated loads lie between real work is never cut short.

## 4. Optional "already fetched" hint

`ContextRetentionSettings::$hintRecentToolCallsToDiscourageRepeats` (default off) adds a tail entry listing the reads
completed in the conversation since the last write. It is conversation-wide, unlike the turn-scoped reuse, and rides
the tail so it never touches the cached prefix. Leave it off unless a measurement shows varied-argument
over-exploration the reuse cannot catch.

## 5. Shared documentation once, not per parameter

When a loaded skill's package exposes query options or shared request parameters, their grammar is one system segment
(`QUERY_OPTIONS_SYNTAX`, `SHARED_PARAMS` with `AgentModelInput::OPTIONAL_PARAMETERS_RULE`) instead of being repeated
in every parameter description. The rule tells the model to pass only the parameters the task needs.

The QueryOptions block covers only what the loaded tools show (`AgentModelInput::findQueryOptionsSyntaxScopeOfSkills()`,
from `MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage()`; Core's `QueryOptionsSyntaxScope`): a family a
tool hides with `#[MCPHiddenQueryOptions]` is left out, `ft` / `fb` and score ordering appear only when an offered
filter property supports fulltext (`FiltersDefinition::$supportsFulltext`), dot-notation only when an offered property
is a relation path or a tool shows `expand`. A list tool with filters and orderBy only costs about 40 % of the whole
block, and the model no longer imitates `name ft …` or `x.y` examples its tools cannot take. Under append-only
loading an appended skill carries a block only when its tools need more than the epoch has shown; that block then
covers both (`QueryOptionsSyntaxScope::covers()`, `mergedWith()`).

## 6. Answering what was done

`[SIGNAL:answer-content]` (`AgentModelInput::completedWritesAnswerContractHint()`) names the writes and picture reads
the turn completed, so the final answer reports them instead of acknowledging a harness note. It names what the answer
contains, never that it is due.

## 7. Stubs that would be longer than the result

A result shorter than `ToolCall::MIN_RESULT_CHARS_TO_STUB` (256 characters) is never stubbed: a stub would cost more
than it saves and changes a row the cache already holds.

## Symptoms

| Symptom | Check |
|---|---|
| `load_skills` for a loaded skill | the strategy (append-only keeps the enum whole); is the `[SIGNAL:skills]` entry present on the turn's first call |
| The same read twice in one turn, both executed | the tool's `#[MCPToolEffect]`; a write or change signal in between; the first result stubbed |
| A read reused across turns | it is not: the reuse is turn-scoped |
| A turn aborted after identical calls | the repeat guard; the tool's error text does not tell the model what to change |
