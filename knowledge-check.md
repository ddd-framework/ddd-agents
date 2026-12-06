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

## Open points

Not doc fixes, for the maintainer:
- The run-report keys (old and new) are in no shipped language file: `i18n/server-messages.json` scans only the
  owner-consent step texts; a host translates them in its own store, English is the fallback.
- `STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS` keeps the pause report also when the plan written in this turn owes
  nothing (the closing message is limited to the step and the cost budget); a repeat give-up after finished work
  still says "reply continue".
- The knowledge pass of these fixes is still to be done by a session that did not build them.
- Verification of the fixes: PHPUnit 9418 tests green (9400 before, 18 new), the `web/` typecheck passes,
  `ddd-knowledge-check check` passes.
