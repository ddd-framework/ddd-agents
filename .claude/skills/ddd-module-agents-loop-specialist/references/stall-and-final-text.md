# Stall and final text

**Reader:** package maintainer

Contents: 1. The order of the checks · 2. Provider errors come first · 3. Stall shapes · 4. The stall ladder · 5. Before a
final text is accepted · 6. Writing the final text · 6a. Tool calls echoed as text · 7. Turns that end without a text · 8. The loop's memory between
steps · 9. Rules for a new check

The decision sites at these steps (the stall-recovery move, the turn-closing decision) belong to
`ddd-module-agents-decisions-and-guards-specialist`; the closed owner question and its forced tool-less answer step to
`ddd-module-agents-tools-specialist`. This file is the loop's side: where each check runs, what it reads, what it
writes, how often it may fire.

## 1. The order of the checks

After the model call of a step, in `runConversationLoopSteps()`:

1. a response written on a tool result the background screening removed → discard, run the step again (once per owner
   turn, only with a step left);
2. the budget closing step returned tool calls → the calls are dropped (no budget for their results);
3. provider error → fail fast;
4. stall classification (`AgentStallClassification::buildFor()`);
5. an empty response in a run whose owner report was delivered → the report is the answer
   (`AgentLoopStopReason::answered()`);
6. a stalled budget closing step → a loop signal carries the step's usage, `budgetClosingStalled()`;
7. any other stall → stall recovery (`continue` when a nudge was appended);
7a. a widget block of the text whose JSON does not parse → one repair signal (once per chunk; §5);
8. the checked stop (bounce once per chunk);
9. open tool-declared obligations (bounce once per chunk);
10. the freshness retry for owner rows that landed while the model worked (once per chunk);
10a. the render-report retry for a widget of this turn the owner's chat reported as not shown (once per chunk);
11. accepted: retire a finished plan when due ([task-plan-and-long-tasks](task-plan-and-long-tasks.md) §10), the purpose's answer appendix, the budget closing step's footer;
12. `appendTurn()`.

Every bounce or retry DISCARDS the candidate text — the owner never sees answer-then-second-answer — and stamps the
step's usage on the signal it writes, so budgets and the cost sum stay complete.

## 2. Provider errors come first

`ModelResponse::$providerError` (an error body instead of a completion, or an unusable answer of the Responses or the
Messages API — outcomes `responsesAnswerUnusable`, `messagesAnswerUnusable`: no text and no call, e.g. a `refusal`
stop) is
checked before the stall: an empty response caused by a provider error must never be nudged as a stall.
`AIConversationOwnerReportDeliveryService::failFastOnProviderError()` writes the ERROR row (its text names the upstream
provider when the router names one; with full snapshots on it carries the failed call's request snapshot,
observability skill › debugging-a-turn) and throws `AIModelCallFailedException`; the release is `afterProviderError()` (FAILED, no retry). One exception: when the provider
refuses the carried reasoning items (or, on the Messages API, a thinking block), `AIConversationModelCallsService::performModelCall()` switches the carry-over off for
the conversation and sends the same call once more. Thinking blocks the provider only DROPPED from a Messages request
are no error: the answer is used, the drop is recorded on the snapshot and as `turn.modelCall.inputTransformations`,
and later calls send thinking from that step on.

## 3. Stall shapes

`AgentStallClassification::buildFor()` decides, for a response without a tool call, whether it is a stall and of which
shape. The shapes are tested in this order; a later shape fires only when no earlier one did. Every test is structural
(the response, the rows, typed facts), never a match on the wording. Terms used in the table:

- *awaiting widget*: the turn recorded an `askOwner` question, or a widget of the text or of the turn's tool and platform
  rows awaits the owner's input or ends the purpose (`AIConversation::hasCurrentTurnWidgetAwaitingTheOwnerOrEndingThePurpose()`;
  a widget class declares it with `ConversationWidget::AWAITS_OWNER_INPUT`);
- *writable block*: a closed, valid block of a widget with `ConversationWidget::IS_WRITABLE_WITHOUT_A_SKILL`;
- *one-time exemption*: the response right after a text move of the recovery or the budget closing step
  (`AgentLoopCorrectionState::$exemptProseStallOnce`).

| Shape | Fires when | Exempted by |
|---|---|---|
| EMPTY | neither a tool call nor visible prose (fenced blocks do not count as prose) | a writable block only — not `askOwner`, not an awaiting widget, not the one-time exemption |
| PROSE-AFTER-LOAD-SKILLS | prose, the turn loaded a skill or tool, no work tool ran (a refused or failed call counts as ran), the step was sent with tools the model may call (a step the loop sends with tool choice `none` never fires it); skills carried over from an earlier turn never fire it | an awaiting widget, a writable block, the one-time exemption |
| PRE-CALL | the prose carries the `AIConversationMessage::PRE_CALL_MESSAGE_MARKER` sentinel or a tool call leaked into the text | an awaiting widget; for a leaked call only a recorded `askOwner` question |
| DICTATED-BLOCK-MISSING | a work-tool result of the turn dictates a widget (`ToolCall::$dictatedWidgetType`), or the newest call is a `delegate` that started nothing, and the answer has no block at all | an awaiting widget, the one-time exemption, a delegation child, the nudge already spent this turn; a dictating result while the owner is on the phone line (no screen) — an in-app voice call shows the chat and is asked like a chat turn, its nudge ends with `AgentStallRecoveryService::DICTATED_BLOCK_IN_APP_VOICE_CALL_TAIL` |
| DIRECT-WIDGET-MISSING | the turn start decided a direct widget and the answer lacks its closed, valid block | an awaiting widget, a work tool that ran, the one-time exemption, a delegation child, the nudge already spent |
| WIDGET-TREE-FINDINGS | the answer's composed-view block has findings that drop a node or a binding | the one-time exemption, a delegation child, the signal already sent this turn — never an awaiting widget |
| CODE-OR-FORMULA-IN-PROSE | a code fence or a formula in the text on a conversation taught the composed-view kit | an awaiting widget, the one-time exemption, the nudge already spent, an earlier answer-shape correction in the turn |

## 4. The stall ladder

`AgentStallRecoveryService::recoverStalledStep()` runs the ladder; `AIConversationMessages::countTrailingConsecutiveNudges()`
is its counter, so it is derived from rows and survives a chunk.

1. **Nudge first.** While fewer than `AgentStallRecoveryService::MAX_STALL_SIGNALS` (3) stall signals trail the turn, the
   step appends an informative `LOOP_NUDGE` signal (`AIConversationMessage::SIGNAL_SOURCE_LOOP_NUDGE`, the step's usage on
   it) that names what the model holds and what went wrong, and the loop continues. A productive step in between
   resets the count — the trailing run of nudges ends.
2. **The decision site at the second stall.** With one nudge already trailing, the `stallRecovery` decision site may
   choose the move (load a capability, answer now, call a work tool) — once per owner turn, never on a turn that reads
   sub-agent results and never for an answer-shape stall. Its contract and modes:
   `ddd-module-agents-decisions-and-guards-specialist`. "Answer now" arms the one-time exemption.
3. **One forced re-drive on the last attempt.** With `MAX_STALL_SIGNALS` − 1 nudges trailing (or when the decision chose
   a work-tool call), one re-drive with `tool_choice` required over the work tools runs and its response replaces the
   stalled one; a decision-forced re-drive replaces the ladder's own for the rest of the turn. Never for an answer-shape
   stall or a turn that reads sub-agent results. A model whose catalog sets `supportsForcedToolChoice` false (Claude Opus 5.5 and 5.6,
   Sonnet 5.5, Fable 5.1 and 5.2 answer a forced choice with a 400) gets the re-drive — and every other forced choice — as `auto` plus the
   `[SIGNAL:tool-expected]` tail line naming the tool; when it still answers without the tool, the ladder goes on as
   for any stalled response.
4. **Out of nudges.** With the budget spent no further signal is written: the response goes on as the step's final text
   (an empty one ends the loop as `EMPTY_FINAL_TEXT`).
5. **The give-up.** At the resume boundary, a turn that produced only loop steering while inbound is owed is released
   by `afterTurnWithoutRealProgress()`: under the attempt cap it re-fires with the count carried; over it the platform
   appends `AIConversationAgentService::STALL_GIVE_UP_REPLY` (through the run report, which names the plan state when a
   plan exists).

The answer-shape stalls (DICTATED-BLOCK-MISSING, DIRECT-WIDGET-MISSING, WIDGET-TREE-FINDINGS, CODE-OR-FORMULA-IN-PROSE)
get their own nudge text once per owner turn; WIDGET-TREE-FINDINGS writes `SIGNAL_SOURCE_WIDGET_TREE_FINDINGS` instead
of a nudge. The loop reads only the `AgentStallRecoveryOutcome`: a nudge was appended (`continue`), or the response
(replaced or not) goes on through the checks below.

## 5. Before a final text is accepted

**Broken widget JSON** (`AIConversationTurnSignalsService::bounceCandidateTextOnBrokenWidgetJson()`): a fence or bare
block of the candidate text whose JSON does not parse, is no object or names no string `type`
(`WidgetBlocks::findBlocksWithBrokenJson()`) would show as "This widget could not be shown." in the chat. ONE repair
signal (`AIConversationMessage::SIGNAL_SOURCE_WIDGET_JSON_REPAIR`, speaker LOOP) names each broken block — its place, the
widget type its text names (`WidgetBlock::findWrittenWidgetTypeOfBrokenJson()`) and the parse error with line, column and
character (`WidgetBlock::findJsonSyntaxError()` → `WidgetBlockJsonSyntaxError::describe()`, found by
`WidgetBlockJsonScanner::findSyntaxErrorOfBlockJson()`; the text is
`AIConversationTurnSignalsService::buildWidgetJsonRepairSignalText()`): `AIConversationTurnSignalsService::WIDGET_JSON_REPAIR_LEAD`,
the lines, `AIConversationTurnSignalsService::WIDGET_JSON_REPAIR_ORDER`. The candidate is discarded and the step runs
again; at most one per chunk (`AIConversationTurnMessages::countWidgetJsonRepairsInCurrentChunk()`). A block still
broken after it is accepted as written and logged to the issues log (`BrokenWidgetBlockJsonException`, level WARNING:
the conversation, widget types and errors, never the JSON). Never for a stall, a delegation child or the budget closing
step. A surplus closing bracket is no error (the block reads without it, as in the chat).

**The checked stop** (`AgentFinalTextAcceptanceService::bounceCandidateTextIfTheCheckedStopAsks()`, the rule in
`AgentCheckedStopPolicy`): a plan touched in this turn or a work-signal turn, items still owed after the candidate text's
own evidence (`AIConversation::buildTaskPlanEvidence()` with the candidate text — the check only READS what the text
would close; the closings are written once at the turn end), and a text that hands nothing to the owner (no question, no
widget awaiting the owner or ending the purpose). Bounce with `SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE`, at most
`AgentCheckedStopPolicy::MAX_BOUNCES_PER_CHUNK` per chunk (`countTaskPlanOpenBouncesInCurrentChunk()`); the regenerated
text is accepted. The opener of a kickoff the owner has not answered yet is never bounced. While work that wakes the
conversation is unfinished (a sub-agent, a background job, a timer) the rule does not bounce and the turn-closing
question is not asked; the state is read only when the rule would bounce, the deferral is traced as
`turn.checkedStop.deferredToWake`, and the budget counts per stretch (details: task-plan-and-long-tasks.md §9).
`AgentFinalTextClassification` gathers the facts the decision reads (no tool call, stall, recorded question, budget
closing step, autonomous purpose, widget types of the text and of the turn's tools, whether the text asks the owner,
whether a widget awaits the owner's input).

**Open tool obligations** (`AIConversationTurnSignalsService::bounceCandidateTextOnOpenToolObligations()`): a tool of the
turn reported work that is not done and no later result cleared it → bounce once per chunk with the exact obligation.

**The freshness retry** (`retryCandidateTextOnFreshOwnerInbound()`): owner rows above the loop's start mark that the loop
has not seen → the note quoting them (`SIGNAL_SOURCE_MID_TURN_OWNER_INBOUND`) is the bounce; once per chunk; never under
an autonomous purpose. A candidate carrying an owner-interaction widget is discarded too and regenerated with the
owner's words in context.

**The render-report retry** (`AIConversationTurnSignalsService::retryCandidateTextOnRenderReportOfTheTurn()`): the chat
posts a render report (`FRONTEND_WIDGET_RENDER_REPORT`) about 1.5 s after a delivered message's widgets settle; it owes
no work and is never picked up by a running turn, so a report on a tool-written widget (an empty `DriveFiles` card)
could land while the model wrote "shown here" and the false claim stood. Before a final text is accepted in a turn
whose tools wrote widgets, `AIConversationTurnSignalsService::findRenderReportsOfTheTurnNotSeenBeforeFinalText()`
re-reads the persisted rows: reports above the loop's start mark that name a widget `empty`, `failed` or `pending`
(`AIConversationTurnSignalsService::WIDGET_RENDER_REPORT_NOT_SHOWN_LINE_PATTERN`), not about a message of an earlier
turn (`AIConversationTurnSignalsService::WIDGET_RENDER_REPORT_HEADER_PATTERN`) and not handed over yet. Found → ONE
bounce (`AIConversationMessage::SIGNAL_SOURCE_WIDGET_RENDER_REPORT_IN_TURN`, speaker LOOP,
`AIConversationTurnSignalsService::WIDGET_RENDER_REPORT_IN_TURN_LEAD` + the reports), the candidate is discarded and the
step runs again; at most one per chunk (`AIConversationTurnMessages::countWidgetRenderReportBouncesInCurrentChunk()`).
**Limit:** a report that arrives after the final text was accepted is not answered in that turn (no re-answer of a
finished turn: it would need a turn the render report must never drive); it sits after the answer and the next turn
reads it with its sentence "In your next answer say so". The tools are the first fence: `showFiles` reads the cards
before it claims anything (tools skill, agent-files-and-connected-drives).

## 6. Writing the final text

`appendTurn()` writes the assistant TEXT row (`AIConversationMessage::ROLE_ASSISTANT`) with the request snapshot and the
step's usage: model citation markers stripped, product names localised, widget blocks kept exactly as the model wrote
them (the platform never removes a block). Then: an owner report written after its send call is delivered on an e-mail
run, widget offers are stamped for the plan, and a recorded `askOwner` question is rendered under the text
(`attachOwnerQuestionWidget()`). `AgentTurnOutcome::finalAnswer()` reports whether the text had content:
`AgentLoopStopReason::finalText()` maps it to `ANSWERED` or `EMPTY_FINAL_TEXT`. An answered turn closes the plan leaves
whose evidence is now in the transcript (`closePlanLeavesAtTurnEnd()`).

On an e-mail run that ends with a text and no `send_owner_report` call, one more step pinned to that tool runs when a
step is left (`armForcedOwnerReportCallIfOwed()`; `ddd-module-agents-autonomy-specialist`).

## 6a. Tool calls echoed as text

A model sometimes writes a call as visible text — `{"name":"<tool>","arguments":{…}}`, often followed by its own
commentary — and makes the same call for real in the same response. Before `appendTurn()` stores the text of a response
(the final text or a tool step's prose head), `removeToolCallsEchoedInText()` reads it with
`AgentEchoedToolCallText::fromModelText()` (pure):

| The text holds | Stored | Recorded |
|---|---|---|
| an echo whose name and arguments equal a real call of the same response (arguments compared as decoded JSON: key order does not count, list order does) | without the echo | outcome `removed`, its characters |
| an echo of a tool the response called with other arguments | as written | outcome `keptArgumentsDiffer`, `warning` |
| an echo of a tool the response did not call (also every echo in a response without calls) | as written; nothing of it runs | outcome `keptNotCalled`, `warning` |
| no echo | byte for byte | nothing |

- **What is an echo:** a JSON object with the keys `name` and either `arguments` (the form of `call_tool`, Chat
  Completions and Responses) or `input` (the form of the Messages API), optionally `type`, `id`, `call_id`; the
  arguments an object or a JSON string holding one. A `call_tool` echo stands for the call it wraps. Other key shapes
  (`tool`, `function`, `parameters`, further keys) are no echo, and an object nested in another one is never read —
  a widget block that carries a call form stays.
- **What goes with a removed echo:** the fenced block it opens (```` ```json ```` or ```` ``` ````, commentary inside
  that block included); for a bare echo that starts its paragraph, the rest of its line (the model's commentary
  attached to it), unless that rest holds another `{` or a fence. An echo inside running prose loses only its JSON;
  the prose, the following lines and the next paragraph always stay. The whitespace at each cut is joined and the
  text trimmed.
- **The one owner-facing text it removes on purpose:** a JSON the model shows the owner (an example, an answer about
  tool calls) is removed only when the same response also makes exactly that call (same name, same arguments). Then
  the call itself is in the chat as its tool-call row; a shown example of another call, or of the same tool with
  other arguments, stays.
- **Cost is bounded:** a JSON object longer than `AgentEchoedToolCallText::MAX_ECHO_BYTES` (64 KB) is no candidate,
  and the brace matching reads at most `AgentEchoedToolCallText::MAX_SCANNED_BYTES` (2 MB) per text, all candidates
  together (a long text of braces that never close, code or a stray quote, cost up to 19 s for 100 KB before the
  budget; now about 50 ms). Past the budget the scan stops and the rest of the text stays as written.
- **Where it applies:** every wire (Chat Completions, Responses, Responses with server state, Messages) and every
  payload shape of mgamadeus/ddd-ai (Gemini-native included) ends in one `ModelResponse` built by
  `AIConversationModelCallsService` (the response text and the captured calls), and `appendTurn()` is the only place a loop response's text is stored, so every
  wire passes the hook. The text model call is not streamed token by token: the owner sees the text only after it
  is stored (rows, then the realtime signal), so the removed echo was never shown. Not covered: the live voice call's
  own transcript (`AgentLiveVoiceSessionsService` stores the spoken sentences as they complete; what the voice model
  said was heard already) and the admin-only text row of a supervisor checkpoint without a decision call.
- **An echo-only prose head is empty after the removal** and gets no row, like a prose-less step: the step's usage
  stamp moves onto its first call row. A final text emptied this way would end the turn as `EMPTY_FINAL_TEXT`, but a
  response without calls never loses an echo.
- **Recorded** as one turn event `echoedToolCallText` (`AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT`) per
  step with an echo, each echo an `AgentEchoedToolCall` of the set `AgentEchoedToolCalls` (always on; subject `step:<n>:<run token>`
  or `…:sync`; a DEBUG decision step "Echoed tool call" of the turn trace, `ddd-module-agents-observability-specialist`).
  A kept echo is also logged as a warning (`[AIConversationAgent] a tool call written as text was kept`).

Nothing of an echo is ever executed: the loop dispatches only the calls of the response's `ToolCalls`.

## 7. Turns that end without a text

- `wait_for_sub_agents` completed → `waitingForSubAgents()`: no text, no report, no plan closing.
- A tool result started sub-agents that resume the parent → the platform writes its own completed
  `wait_for_sub_agents` row (`appendPlatformWaitForSubAgentsRow()`), closes the evidence leaves, `parkedForDelegates()`.
- Steps, cost or a repeat abort ended the turn → the terminal ERROR row plus the template run report
  (`AgentRunTerminalReport::forLoopStopWithSavedWrites()`), which names the writes that landed.
- An identical write the loop already refused once in this turn, or the third identical call → the next step runs
  without tools (`AgentLoopCorrectionState::$forceToolLessAnswerStep`); the first refusal keeps the tools so the model
  can go on with the next open item.
- The third identical call is not run and is stored FAILED with `wasRefusedAsDuplicate` (never COMPLETED: nothing
  ran). Its answer (`AgentRepeatedToolCallCheck::buildRepeatGuardCorrective()`) says "the work IS done" only when an
  identical call of the turn completed earlier (`AgentRepeatedToolCallCheck::hasEarlierSucceededIdenticalCallInTurn()`,
  `AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE`); otherwise it says that none succeeded and nothing is
  done, and asks for something different or a plain answer
  (`AgentRepeatedToolCallCheck::REPEAT_WITHOUT_SUCCESS_CORRECTIVE`). A call refused for now
  (`ToolCall::isRefusedTemporarily()`: `AgentToolCallRefusedTemporarilyException`, a busy shell, and a busy service
  that names its retry) never counts, so the retry its answer asks for always runs.
- Refusals for now are bounded apart (`AgentRepeatedToolCallCheck`, checked by the dispatch before the repeat guard
  and by the fork admission `AgentRepeatedToolCallCheck::wouldInterceptBeforeAppend()`):
  - an identical call refused for now `AgentRepeatedToolCallCheck::findMaxTemporaryRefusalsPerTurn()` times in the turn (setting
    `AI.toolCallRepeats.maxTemporaryRefusalsPerTurn`, `AgentRepeatedToolCallCheck::MAX_TEMPORARY_REFUSALS_PER_TURN_SETTING`, `config/app/AI/toolCallRepeats.php`, default
    `AgentRepeatedToolCallCheck::DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN` 4; `AgentRepeatedToolCallCheck::countTemporaryRefusalsOfTheSameCallInTurn()`,
    `AgentRepeatedToolCallCheck::hasReachedTheTemporaryRefusalCap()`) is not run: `AgentRepeatedToolCallCheck::buildTemporaryRefusalCapRefusal()`
    (`AgentRepeatedToolCallCheck::TEMPORARY_REFUSAL_CAP_REFUSAL`: the work is not done, stop retrying, tell the owner or mark the item blocked),
    stored FAILED with `wasRefusedAsDuplicate`, so further identical calls meet the repeat guard;
  - an identical retry before the retry time a busy service named (`ToolCall::$refusalRetryAfterSeconds`,
    `ToolCall::findRetryNotBeforeUnixTime()`: the end of that call's execution plus the time;
    `AgentRepeatedToolCallCheck::findSecondsUntilRetryOfTheSameCall()`, clock `AgentRepeatedToolCallCheck::readCurrentUnixTime()`) is not run: `AgentRepeatedToolCallCheck::buildEarlyRetryRefusal()`
    (`AgentRepeatedToolCallCheck::EARLY_RETRY_REFUSAL`, the seconds left), stored as a refusal for now that counts toward the cap.
- A READ counts its identical calls only since the last change between them
  (`AIConversationToolCallHistory::countCallsWithSignatureSinceLastChange()`, used by
  `AgentRepeatedToolCallCheck::countIdenticalCallsInTurn()`): a completed shell step, file write or generation (any
  call that blinds earlier reads, as in the reused-read rule) or a change signal starts the count again. A render →
  look → fix → render → look loop on fixed file names is never refused; identical looks with nothing between them
  still are.
- `load_skills` is exempt from the repeat abort, and its third identical call is the exception to the line above:
  when the repeat guard answers a `load_skills` call while tools of loaded skills are callable, the first model step
  of the turn with such a call is answered with those tools by name (`LoadSkillsTool::buildResultOfRepeatedCall()`)
  and the dispatch does not force the tool-less step. The next repeated `load_skills` of the turn
  (`AgentRepeatedToolCallCheck::hasRepeatGuardAnsweredASkillLoadInAnEarlierStepOfTheTurn()`) gets the tool-less step
  and an answer that still names the loaded skills and their tools
  (`LoadSkillsTool::buildResultOfRepeatedCallBeforeAStepWithoutTools()`: answer from what the conversation holds, a
  part that needed one of those tools is not done yet, never "no access"); the generic corrective only when no skill
  is loaded or no tool of a loaded skill is callable. The calls of one model step are answered alike; a step begins at the row with
  the usage stamp.
- The checked-stop bounce names the standing refusals for now: "do not repeat it — mark its item blocked"; those of a
  busy service that named its retry time (`ToolCall::isRefusedByABusyServiceWithRetryTime()`,
  `AIConversationTurnMessages::getToolNamesOfStandingBusyServiceRefusals()`) apart: wait the named time and call again,
  mark the item blocked once the cap refused it (`AgentCheckedStopPolicy::buildCheckedStopBounceTextWithBusyServiceRefusals()`).
- A repeat the loop answered without running it (`wasRefusedAsDuplicate`) is no failure of the tool:
  `AIConversationToolCallHistory::countFailedCallsWithSignature()` leaves it out.
- The identical write after its FINAL refusal in this turn (`MCPToolResponse::finalRefusal()`, carried as
  `ToolCall::$wasRefusedAsFinal`, stored only when true; `AgentRepeatedToolCallCheck::findFinalRefusalOfTheSameWriteInTurn()`)
  does not run: it is answered with the refusal the first call met — the executor's, or for a tool a delegated run is
  never offered the dispatch's own (`AgentToolCallDispatchService::buildRefusalOfToolLeftOutOfADelegatedRun()`) —
  quoted by `buildRepeatAfterFinalRefusalCorrective()` (never the loop's earlier answer; cut at a sentence end above
  the longest refusal the package writes), and the next step runs without tools. The dispatch decides it before the
  repeat guard, so the second, third and every later identical call get this answer, stored FAILED with
  `wasRefusedAsDuplicate` and `wasRefusedAsFinal`. A signal row of any source or a completed write between
  the refusal and the repeat lets the repeat run (a granted mandate, a message from the parent, an owner click). A final
  refusal may carry a gate kind (the mandate a sub-agent or a scheduled run cannot obtain); a gate refusal that is not
  final stays the sanctioned retry.

## 8. The loop's memory between steps

`AgentLoopCorrectionState` (one per invocation, never persisted): the owed tool-less answer step, the one-time prose
exemption, whether this step is the budget closing step, the candidate text's closings, and the stall recovery's
per-turn memory (judged once, last resort replaced, which once-per-turn nudges are spent). A resumed chunk reads the
persisted rows (nudge rows, signal rows, the working-state stamps) instead — everything that must survive a chunk is
derivable from rows.

## 9. Rules for a new check

- Put it in the order above where its input is complete, and make it a structural predicate on the response, the
  rows or a typed fact on a tool result — never a pattern over prose.
- Bound it: once per chunk or once per owner turn, counted from rows so a chunk resume does not reset it.
- Discard the candidate and carry its usage on the signal you write.
- Never let it fire on a delegation child's text (a verdict to the parent), on the budget closing step, or after a
  recorded owner question, unless that is its point.
