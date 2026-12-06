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

Left out with a reason: `AgentRunReport::$hasTaskPlan` and `$hasOwedOpenItems` are the two fields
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

## Open points

Not doc fixes, for the maintainer:
- `src/Domain/AI/Services/Conversations/Agent/AgentToolCallDispatchService.php:356` (the reuse branch after `:347`): a
  repeat while the earlier read's screening is still `pending` copies the full earlier text into a row with
  `wasRefusedAsDuplicate` (`ToolCall::holdsOnlyPlatformText()`), which is never screened;
  `findCallMessagesRemovedSinceLastRead()` only re-reads `pending` rows, so a later removal of the original leaves the
  text in the copy, in this turn and in later ones. Minimal fix: when `$reusablePriorReadCall->injectionScreening` is
  `pending`, serve the repeat without the earlier text (a pointer to the earlier row, whose removal then covers it),
  optionally after one verdict re-read of that row.
- `src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php:240` and `:312`: `endsWithoutOwedWork()` does not look
  at the stop reason or at which turn the plan belongs to. A finished plan stays the active plan where it is not retired
  (`retireFinishedTaskPlanIfDue()` retires only under plan dynamics `on`, never for a seeded or autonomous purpose); a
  provider error, the monthly AI budget or a crash on the owner's NEXT request then reports "The task is done. Done: 3
  of 3 steps." and drops the stop reason. Gate the closing message on the plan being of the current turn
  (`updatedAtTurnInitiatorMessageIndex`) or keep the stop reason for error stops.
- `src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php:312`: an item open only on the owner's answer to its
  widget (`TaskPlanItem::isAwaitingOwnerOffer()`) is not owed, so the report says "The task is done." while that item
  is open and counted as not done; it should say the agent waits for the owner's answer.
- `src/Domain/AI/Entities/Conversations/Agent/AgentRunReport.php:327`: a plan of only not-applicable items reads "The
  task is done." with "Done: 0 of N steps."; an all-blocked plan "done as far as I could take it" with 0 done.
- `src/Domain/AI/Services/Conversations/Agent/AIConversationOwnerReportDeliveryService.php:106` and `:282`: the closing
  message is delivered with `SIGNAL_SOURCE_OWNER_REPORT`, so the owner's next row counts as a "continue"
  (`AIConversationOwnerTurns::getOwnerContinuePositionsAfterPauseReports()`, `appendContinueAfterPauseSignalIfOwed()`);
  the budget closing step uses `OWNER_REPORT_WITH_QUESTION` when the plan is done
  (`AIConversationAgentService.php:2614`), the template closing message should too.
- Guidance still inside screened, unmarked READ results: `AgentFilesMCPPackage.php:360-362` (findFiles mount-name hint
  "list it with listFiles"), `Dtos/AgentDriveFilesMcpResponseDto.php:82` ("more: call again with cursor"),
  `AgentDriveFindService.php:91` ("check those hits yourself"), `AgentFilesMCPPackage.php:791` with `:860` (viewImages
  copies "Check the path with listFiles" into its result); outside Agent.Files `AgentConnectionsService.php:264`,
  `:272`, `:281`, `:287` ("Tell the owner exactly this", listConnections), `AgentConnectionsOverviewMCPPackage.php:61`,
  `Dtos/AgentConversationSearchThisMcpResponseDto.php:69`/`:72`, the refusal texts of `AgentUIMCPPackage` and
  `AgentUIActionsMCPPackage`. Results with marked passages (web search, conversation search with hits) and the tools
  declared trusted are not affected.
- The run-report keys (old and new) are in no shipped language file: `i18n/server-messages.json` scans only the
  owner-consent step texts; a host translates them in its own store, English is the fallback.
- PHPUnit passes (9400 tests; a first run had one order-dependent failure in `AgentLiveVoiceSessionDelegationTest`,
  green alone and in the second full run, unrelated to the diff); typecheck and `vitest run` in `web/` pass;
  `ddd-knowledge-check release --since v0.23.0` passes the knowledge part (the version check waits for the bump).
