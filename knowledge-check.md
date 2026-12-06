# Knowledge check 0.23.1

Version: 0.23.1
Since: v0.23.0

## Changelog entries

- **Fixed: `showFiles` results removed as an injection.** — CHANGELOG.md (`## Unreleased`: the result states facts
  only, `SHOW_FILES_SHOWN_LINE` / `SHOW_FILES_NOT_WRITTEN_LINE`; `SHOW_FILES_GUIDANCE_LINE` and the dictation note are
  the platform note; the same move for `viewImages` and `readDocuments`; `showFiles` stays untrusted);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (paragraph "The other tools of
  `Agent.Files` follow the same rule"); `ddd-module-agents-decisions-and-guards-specialist`
  references/injection-defence.md ("Tool-written guidance belongs in the platform note").
- **Fixed: the repeat of a read whose result was removed.** — CHANGELOG.md (`REPEAT_OF_REMOVED_RESULT_NOTICE`, not run
  again; the limit while the earlier screening is still `pending`); `ddd-module-agents-decisions-and-guards-specialist`
  references/injection-defence.md ("A repeat of a removed result", with when the turn knows of a removal, the pending
  copy that is never screened, and why a write never takes this path).
- **Fixed: "reply continue" after finished work.** — CHANGELOG.md (`endsWithoutOwedWork()`, `toClosingMessageText()`,
  every template report, the three new translation keys with the plural `MANY` value);
  `ddd-module-agents-loop-specialist` references/task-plan-and-long-tasks.md (§ 8, the template report beside the
  budget closing step); `ddd-module-agents-autonomy-specialist` references/owner-reports.md (the abnormal-stop
  report).
- **Changed: a report that hands the turn to the owner counts as the run's report.** — CHANGELOG.md
  (`OWNER_REPORT_CONTENT_SIGNAL_SOURCES`); `ddd-module-agents-autonomy-specialist` references/owner-reports.md
  ("Template reports").
- **Fixed: advice to the model inside screened READ results.** — CHANGELOG.md; `ddd-module-agents-decisions-and-guards-specialist`
  references/injection-defence.md ("Tool-written guidance belongs in the platform note": whole-result screening of an
  unmarked result, failures never screened, per-call trust of server-only lines, the built-in reads);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md ("The rest followed"),
  references/agent-connections.md (`lowerLevelNote`), references/agent-ui-and-system-tools.md (row "Trust per call").
- **Documented: `AgentDriveFindRequest::$pathInMount` may be a reference.** — CHANGELOG.md; the property's docblock;
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (`AgentDriveFindRequest` row of
  the class table).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentRunReport::endsWithoutOwedWork()` | src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php | CHANGELOG.md; loop references/task-plan-and-long-tasks.md; autonomy references/owner-reports.md |
| `AgentRunReport::toClosingMessageText()` | src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php | CHANGELOG.md; loop references/task-plan-and-long-tasks.md; autonomy references/owner-reports.md |
| `AgentRepeatedToolCallCheck::REPEAT_OF_REMOVED_RESULT_NOTICE` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | CHANGELOG.md; decisions-and-guards references/injection-defence.md |
| `AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE`, `SHOW_FILES_NOT_WRITTEN_LINE`, `SHOW_FILES_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentDriveDocumentsMcpResponseDto::addGuidanceLine()` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveDocumentsMcpResponseDto.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentRunReport::deliversClosingMessage()`, `stoppedOnSafetyBrake()`, `getChatMessageSignalSource()`, `SAFETY_BRAKE_STOP_REASONS`, `$taskPlanWasUpdatedInCurrentTurn` | src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php | CHANGELOG.md; loop references/task-plan-and-long-tasks.md; autonomy references/owner-reports.md |
| `AgentRunTerminalReport::composeRunReport()`, `composeReplyWithoutTaskPlan()`, `composeChatMessageSignalSource()` | src/Domain/AI/Entities/Conversations/Agent/AgentRunTerminalReport.php | CHANGELOG.md |
| `AIConversationMessage::OWNER_REPORT_CONTENT_SIGNAL_SOURCES` | src/Domain/AI/Entities/Conversations/Messages/AIConversationMessage.php | CHANGELOG.md; autonomy references/owner-reports.md |
| `AgentRepeatedToolCallCheck::REPEAT_WHILE_SCREENING_PENDING_NOTICE`, `buildRepeatWhileScreeningPendingNotice()`, `findCallMessageOfEarlierCallInTurn()` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | CHANGELOG.md; decisions-and-guards references/injection-defence.md |
| `AgentToolCallDispatchService::isPriorReadRemovedForSecurityAfterVerdictReread()` | src/Domain/AI/Services/Conversations/Agent/AgentToolCallDispatchService.php | decisions-and-guards references/injection-defence.md |
| `AgentDriveFindService::UNAPPLIED_FILTERS_GUIDANCE_LINE`, `PLACES_WITHOUT_SEARCH_GUIDANCE_LINE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentDriveFilesMcpResponseDto::NEXT_PAGE_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesMcpResponseDto.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE`, `STAGE_RECIPIENTS_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionsListMcpResponseDto.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConversationSearchThisMcpResponseDto::NO_MATCH_GUIDANCE_LINE`, `SEARCH_FAILED_GUIDANCE_LINE`; `AgentConversationsSearchMcpResponseDto::NO_MATCH_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/Dtos/ | CHANGELOG.md |
| `AgentUIToolResponseDto::isTrustedContent()`, `TRUSTED_OUTCOME_PATTERN` | src/Presentation/Mcp/Client/Agents/Dtos/AgentUIToolResponseDto.php | CHANGELOG.md; tools references/agent-ui-and-system-tools.md; decisions-and-guards references/injection-defence.md |

Left out with a reason: `AgentRunReport::$awaitingOwnerAnswerItemCount` is read only by `toClosingMessageText()`
(named through it); `AgentToolCallDispatchService::toolResultScreeningService()` is the inline service lookup a test
double replaces. `AgentRunReport::$hasTaskPlan` and `$hasOwedOpenItems` are the two fields
`endsWithoutOwedWork()` reads (filled by `composeFromConversation()`), named through that method;
`AgentRepeatedToolCallCheck::buildRepeatOfRemovedResultNotice()` only fills the tool name into the named constant. No
class, config key, route, console command, server message or web export is new; `web/` is unchanged.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked the diff `v0.23.0..HEAD` (AgentRunReport.php, AgentRepeatedToolCallCheck.php, AgentToolCallDispatchService.php,
  AgentFilesMCPPackage.php, AgentDriveDocumentsMcpResponseDto.php, AgentDriveFindRequest.php, the four tests, the four
  skill references, CHANGELOG.md) against the code around it: the screening reads only the marked passages of a marked
  result, else the whole stored result (`ToolResultUntrustedSegments::buildTextToScreen()`), never the platform note;
  every READ tool without a trust declaration is untrusted (`MCPToolContentTrust`); the reuse path is taken only by
  `ToolCall::isReusableRead()` calls, so a write repeat gets the identical-write notice; the template report is
  `toChatMessageText()` for every terminal report (`AgentRunTerminalReport`, `AIConversationOwnerReportDeliveryService`);
  `findFiles` sets `$pathInMount` to `$inPath->reference ?? $inPath->pathInMount`, and `resolveDrivePath()` gives a bare
  `drive/<id>` to `findOwnDrive() ?? first()`.
- Read as the model and as the owner: the closing message reads well for an all-done plan; "The task is done." beside
  "Done: 0 of 2 steps." (a plan of only not-applicable items) and "done as far as I could take it" with no item done
  (all blocked) read oddly (open points). The repeat notice names the call as COMPLETED and says not to call again; for
  a read whose text was needed it says to tell the owner, which is right.
- Skills new or updated, their `description` triggers: no description changed; the three touched topics (owner reports,
  the template report at a budget stop, the injection screen of tool results, Agent.Files results) are already routed by
  the autonomy, loop, decisions-and-guards and tools skills.
- References and READMEs updated in this pass: CHANGELOG.md (the closing message covers every template report, not
  only brakes; the item open only on the owner's widget answer counts as not owed; the exact translation keys, the
  plural being the `MANY` value of `Done: %done% of %total% step.`; the repeat while screening is `pending`);
  references/owner-reports.md and references/task-plan-and-long-tasks.md (the same scope and the widget-answer case;
  the closing message keeps the `OWNER_REPORT` signal source); references/injection-defence.md (when the turn knows of a
  removal, the pending copy, the write path). No README names these behaviours.
- Stale knowledge removed: none found (no text said the template report always ends on "continue" apart from the
  passages updated above).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent showed the files as cards but then marked the step blocked, the trace says the result was removed for
    security — why?" -> ddd-module-agents-decisions-and-guards-specialist -> references/injection-defence.md
    ("Tool-written guidance belongs in the platform note") and ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md.
  - "A read was removed by the screening, the model called it again and got a notice — what does it say and why is the
    read not run again?" -> ddd-module-agents-decisions-and-guards-specialist -> references/injection-defence.md
    ("A repeat of a removed result").
  - "The run hit its step budget after the plan was done and the chat asked the owner to reply continue" ->
    ddd-module-agents-loop-specialist -> references/task-plan-and-long-tasks.md (§ 8) and
    ddd-module-agents-autonomy-specialist -> references/owner-reports.md.
  - "Our own drive store's finder gets `drive/812` in `pathInMount` from findFiles — a bug?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md (`AgentDriveFindRequest` row).
- Findings and fixes: the changelog and both report references said "stopped by the step budget (or another brake)",
  while every template report (provider error, monthly AI budget, a run that ended unexpectedly) takes the closing
  message (fixed); the changelog named the plural wording as the key (fixed); an item open only on the owner's widget
  answer is not owed, which no text said (added); the injection reference did not say that a repeat during a `pending`
  screening keeps the earlier text (added).

## Fixed after the knowledge pass (were open points)

- `AgentToolCallDispatchService.php` reuse branch: a repeat while the earlier read's screening is `pending` re-reads
  the verdict once and, still pending, gets a pointer without the text (`REPEAT_WHILE_SCREENING_PENDING_NOTICE`).
- `AgentRunReport.php`: the closing message needs a plan written in the current turn and a safety-brake stop
  (`deliversClosingMessage()`); an item awaiting the owner's widget answer gives "I am waiting for your answer above."
  and is not counted as done; no item done gives "Nothing of the plan could be done." without "Done: 0 of N".
- `AIConversationOwnerReportDeliveryService.php` (`deliverRunReportNow()`, `composeAndAppendOwedReport()`): the
  closing message carries `OWNER_REPORT_WITH_QUESTION`; the report checks read both sources
  (`OWNER_REPORT_CONTENT_SIGNAL_SOURCES`).
- Guidance inside screened READ results: moved to the platform note in `findFiles`, `listFiles`, `viewImages`,
  `listConnections`, `searchThisConversation`, `searchConversations`; the `Agent.UI` refusals (server lines only)
  declare the call trusted. They are no failures: they are COMPLETED results; failures (exceptions,
  `MCPToolResponse::error()`) are never screened. A grep of the other built-in READ tools found no further advice in
  an unmarked COMPLETED result: web search and conversation reads mark their third-party passages (only the marks are
  screened), `viewEarlierToolImage` answers advice only as an error, the connection refusals are exceptions, and the
  mail, calendar, contacts, documents, chat and voice READ results carry facts only.

## Knowledge pass of the fixes (a fresh session, not the one that built them)

- Checked the diff `f9b7b8cd..HEAD` (AgentRunReport.php, AgentRunTerminalReport.php, AgentRepeatedToolCallCheck.php,
  AgentToolCallDispatchService.php, AIConversationMessage.php, AIConversationMessages.php,
  AIConversationMessagesService.php, AIConversationOwnerReportDeliveryService.php, AgentConnectionsService.php,
  AgentDriveFindService.php, AgentFilesMCPPackage.php, the five response DTOs, the tests, the six references,
  CHANGELOG.md) against the code around it, with `v0.23.0..HEAD` for context:
  - `AgentUIToolResponseDto::isTrustedContent()`: every field that reaches the stored result was traced (`lines`,
    `screenText`, `closingLines`, `outcome`, the picture) through `AgentUIMCPPackage`, `AgentUIActionsMCPPackage` and
    `AgentUIWindowMCPPackage`. Client text (screen text, the opened screen's title and route, `filtersNotSet`, the
    route after an action, a refusal's text) always lands in `screenText` and keeps the content flag; a line-only
    result carries server constants, the model's own validated arguments and the outcome code, which the answer
    endpoint already restricts to `^[A-Z][A-Z_]{1,47}$` (`AgentClientToolRequestsService::answerRequest()`). No path
    makes page-derived text pass as trusted.
  - Closing message: only `forLoopStopWithSavedWrites()` carries an untranslated stop reason, so only the step and the
    cost budget reach `stoppedOnSafetyBrake()`; the translated stop sentences (monthly budget, provider error) never
    match. Every comparison with `OWNER_REPORT` was read: the e-mail body (`getNewestOwnerReportMessage()`), the
    delivered checks (`getNewestOwnerReportWithContentForRun()`, `findOwnerReportsOfCurrentRun()`) read both sources;
    the continue-after-pause note (`AIConversationTurnSignalsService`) skips `OWNER_REPORT_WITH_QUESTION`; the
    retention window (`AIConversationOwnerTurns::getOwnerContinuePositionsAfterPauseReports()`, `marksAnOwnerReport()`)
    treats both alike, as before. No double and no missed delivery found: the late delivery and the late-bound report
    see a closing message as the run's report.
  - Repeat while screening is `pending`: the verdict is re-read once by primary key; removed gives the removal notice,
    still `pending` the pointer without text, so a verdict that lands after the re-read reaches no copy.
  - Advice in screened READ results: a grep of the READ tools (connections, web search, files, system, goals, tasks)
    found no further advice in a COMPLETED unmarked result; the remaining hits are failures (exceptions), WRITE results,
    or packages declared trusted.
- Read as the model and as the owner: the four first lines of the closing message read well; the pointer notice names
  the earlier row and says the call completed.
- Skills new or updated, their `description` triggers: no description changed; the topics stay routed by the
  autonomy, loop, decisions-and-guards and tools skills.
- References and READMEs updated in this pass: CHANGELOG.md (the `lowerLevelNote` wording is host-visible through the
  admin connection endpoints; the shortened `stageRecipientNote`; a trusted `Agent.UI` result no longer arms the write
  gate); references/agent-ui-and-system-tools.md (row "Trust per call": an outcome outside the pattern is untrusted,
  the declaration wins in both directions, not the tool's rule). No README names these behaviours.
- Stale knowledge removed: the "Trust per call" row said an outcome outside the pattern keeps the tool's rule (fixed).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The run hit the step budget on the owner's next request and said the task is done although nothing happened" ->
    ddd-module-agents-loop-specialist -> references/task-plan-and-long-tasks.md (§ 8, the current-turn condition).
  - "The model repeated a web read while the screening was still running and got 'NOT run again … message 14'" ->
    ddd-module-agents-decisions-and-guards-specialist -> references/injection-defence.md ("A repeat of a removed
    result").
  - "Why does a NO_CLIENT answer of getCurrentScreen no longer trip the write gate?" ->
    ddd-module-agents-tools-specialist -> references/agent-ui-and-system-tools.md (row "Trust per call").
- Findings and fixes: two doc gaps (fixed above); the code findings without a doc fix are the open points below.

## Open points

Not doc fixes, for the maintainer:
- The run-report keys (old and new) are in no shipped language file: `i18n/server-messages.json` scans only the
  owner-consent step texts; a host translates them in its own store, English is the fallback.
- `STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS` keeps the pause report also when the plan written in this turn owes
  nothing (the closing message is limited to the step and the cost budget); a repeat give-up after finished work
  still says "reply continue".
- `AgentEvalJudgeTraceMessageLines.php:427`: the eval judge labels only `OWNER_REPORT` rows as the turn's terminal
  report; the template closing message (now `OWNER_REPORT_WITH_QUESTION`) and the budget closing step's text render as
  a plain assistant message line, so the judge may read the platform's closing message as the agent's own text.
- `AgentToolCallDispatchService.php:1687`: a removal applied by the repeat's verdict re-read is consumed in memory; the
  step check (`discardCandidateWrittenOnRemovedToolResult()`) then no longer sees that call as pending, so no
  `turn.toolResultScreening.removedSeen` trace and no `INJECTION_REMOVED` row for it; the model only gets the removal
  notice of the repeat. The re-read traces only a failed read.
- `AgentUIMCPPackage.php` / `AgentUIActionsMCPPackage.php`: a trusted line-only result still echoes up to 40
  characters of the model's own rejected argument (`INVALID_ARGUMENT`) and the client's outcome code in
  `REFUSED_OTHER`; neither is page text (the argument is already in the model's call, the code is restricted by the
  answer endpoint), noted only for completeness.
- `AgentFilesMCPPackage.php:616`: the mount-name hint now rides the unscreened platform note with the mount path and
  place lines, which may hold a connected drive's name; the name is one the model's own query named, and the omission
  notes already name drives there since 0.21.6.
- `AIConversationOwnerTurns.php:221` and `AgentUIToolResponseDto.php:25`: docblocks lag the code (the retention reads
  both report markers; screen text keeps its content flag, not the tool's rule).
- Verification of the fixes: PHPUnit 9418 tests green (9400 before, 18 new; `AgentLiveVoiceSessionDelegationTest`
  failed once in the full run and passed alone, known flaky), the `web/` typecheck passes, vitest 2526 tests green,
  `ddd-knowledge-check release --since v0.23.0` reports only the version (`composer.json` is still 0.23.0).
