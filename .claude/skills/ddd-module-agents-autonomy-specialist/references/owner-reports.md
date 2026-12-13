# Owner reports

**Reader:** host developer and package maintainer

Contents: when a run owes a report · send_owner_report · when the model does not report · template reports · late delivery · the mail · earlier reports of a task · ineligible scopes · what a host provides · traps

## When a run owes a report

An unattended run owes the owner an account of what it did. The obligation is two columns of the conversation,
`reportOwedAt` and `reportDeliveredAt` (`AIConversation::getReportObligation()` → `AIConversationReportObligation`).
`AIConversationOwnerReportDeliveryService::stampReportOwed()` stamps it:

- at the start of a run with `reportChannel` EMAIL and an initiator type (a scheduled run with an email report);
- at an abnormal end of any run: stall give-up, the AI budget, a step, cost or repeat stop, a provider error, a refused
  wire configuration, and the budget closing step.

`rearmReportObligationForNewRun()` arms it again when a new message arrives in an existing EMAIL conversation.
`reportDeliveredAt` is the exactly-once claim: every deliverer takes it with a guarded update before it appends or
mails, and gives it back on failure.

A normal end of an attended turn owes nothing: the answer is the delivery. A CHAT scheduled run's final answer is its
report; it is read in the host's task list.

## send_owner_report

`SendOwnerReportTool` (`send_owner_report`), offered only when the conversation's report channel is EMAIL, an initiator
is stamped and the report is not delivered yet.

| `outcome` | Arguments | What happens |
|---|---|---|
| `REPORT` | `subject` required (one line) | the call is accepted; the next step runs without tools and the text the model writes then is bound to the call, marked as the owner report (`SIGNAL_SOURCE_OWNER_REPORT`) and mailed |
| `NOTHING_TO_REPORT` | no subject | the claim is consumed, nothing is appended, nothing is mailed |

The order is fixed: **call first, then the report.** The text written beside the call is never bound — "I'll send the
report now." would otherwise become the mail. Execution is at loop level
(`executeOwnerReportSendAtLoopLevel()`, `deliverOwnerReportWrittenAfterTheCall()`, `deliverOwnerReportMessage()`); a
stale claim without content is taken back (`revertStaleReportDeliveryClaim()`). The `Schedule.Run` purpose teaches the
model the contract per report channel; the purpose file belongs to the skills-and-purposes skill
`ddd-module-agents-skills-and-purposes-specialist`. The run never sends a mail itself and never says it did or did not.

- **What is bound.** `SendOwnerReportTool::bindReportSourceToCalls()` binds the text at once only on the forced closing
  step (its call follows the final text it was forced after); every other call binds the text written after it, and the
  call's answer says that text beside the call is not sent.
- **Open plan items.** A `REPORT` declared before the report is refused while the plan holds open items the model ticks
  (`SendOwnerReportTool::buildRefusalWhilePlanItemsAreOpen()`; same gate as the checked stop: a plan this turn touched or
  a work-signal turn). The step after an accepted `REPORT` has no tools, so an item could not be ticked there and the
  checked stop discarded the report written in it (the report reached the chat twice). The refusal names the items; once
  per turn, then the call is accepted. `NOTHING_TO_REPORT` and the forced closing step are never refused.
- **Background work still runs.** While work whose end wakes the run still runs (an unreported background job with
  delivery RESUME, a sub-agent run; `AgentWakingWorkService::findWakingWork()`), every outcome is refused at loop
  level before anything is claimed (`SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns()`, e.g. "Not sent:
  background job #12 still runs. The report goes out with its result: end this turn and wait for the notification.").
  The turn ends with a sentence on what still runs; the job's end opens the strand (it starts no turn, so the strand
  still belongs to the run's first turn) and the strand after the last end reports with the results. A call refused
  this way does not count as the run's attempt (`countCallsOfTurnThatAttemptedTheOutcome()`), so the forced closing
  step stays owed.
- **The subject.** A report without a subject gets the schedule's label and the run day
  (`AIConversationSchedule::composeReportEmailSubjectForRun()`).
- **One delivery path.** The send tools a purpose blocks are dropped from the offer, named in the purpose's directive,
  refused by the executor, and never named as callable in the answer of `load_skills` or in a stall signal
  (`AIConversation::findBlockedToolNamesOfConversationTree()`, the root's purpose for a sub-agent).
- **The claim is not proof of content.** `claimReportDelivery()` is a conditional update and the report a separate
  insert, so a process killed between the two leaves the claim taken and no report. A taken claim counts as delivered
  only when `AIConversationMessages::getNewestOwnerReportWithContentForRun()` finds a marked report with content; the
  run's boundary is both the newest owner message and `reportOwedAt`, and every marked row is inspected. Every writer
  of `reportOwedAt` uses the PHP clock, never the database's. A claim without content is taken back only when older
  than `OWNER_REPORT_CLAIM_STALE_AFTER_SECONDS`; the same content check runs before `composeAndAppendOwedReport()`
  composes and again right before its append.

## When the model does not report

`armForcedOwnerReportCallIfOwed()`: an unattended EMAIL run whose own turn ends on a final text without the call, with
a step left, runs one more step pinned to `send_owner_report`, preceded by one signal
(`AIConversationOwnerReportDeliveryService::FORCED_OWNER_REPORT_CALL_NOTE`). The note is never the report; the binding
stays on the text. The note asks for the outcome and names NOTHING_TO_REPORT first: a final text that says the check
found nothing is closed without an email; a problem that kept the task from being done is REPORT. The step is not
forced while work whose end wakes the run still runs (`hasUnfinishedWorkThatWakes()`): it is forced after the final
text of the strand the last end opened.

## Template reports

An abnormal stop delivers a report built **without a model call** (a model call at a budget stop would fail again):
`AgentRunTerminalReport` (`forLoopStopWithSavedWrites()`, `forOwnerFacingStopSentence()`, `forStallGiveUp()`) and
`AgentRunReport::composeFromConversation()`: the stop reason (`AgentRunReport` `STOP_REASON_*`), the done, open and
blocked items of the task plan, "will be retried" where it applies, and "reply continue". The closing message
(`toClosingMessageText()`) replaces it only when `AgentRunReport::deliversClosingMessage()` holds: the plan owes no item
any more (`endsWithoutOwedWork()`: all done, the rest blocked or not applicable, or open only on the owner's answer to
its widget), the plan was written in the current turn (`$taskPlanWasUpdatedInCurrentTurn`, from
`TaskPlan::wasUpdatedInTurn()` under the newest turn initiator: a finished plan of an earlier request stays the active
plan where it is not retired, and says nothing about this one) and the run stopped on a safety brake
(`stoppedOnSafetyBrake()`, `AgentRunReport::SAFETY_BRAKE_STOP_REASONS`: the step and the cost budget). An error or
failure stop (provider error, monthly AI budget, a run that ended unexpectedly, the stall or repeat give-up) keeps the
report with its reason. The closing message has no stop reason and no "continue"; its first line is "I am waiting for
your answer above." (an item open only on the owner's widget answer, counted as not done), "Nothing of the plan could
be done." (no item done: all blocked or not applicable; the "Done: 0 of N" line is left out), "The task is done as far
as I could take it." (a blocked item) or "The task is done."; then what was saved, the done count and the blocked and
not-applicable items. Its row carries `OWNER_REPORT_WITH_QUESTION` (`getChatMessageSignalSource()`, as the budget
closing step's text when the plan is done): the owner's next row is a real reply, not a "continue after pause". The
pause report keeps `OWNER_REPORT`. Both count as the run's report content
(`AIConversationMessage::OWNER_REPORT_CONTENT_SIGNAL_SOURCES`: the late delivery never appends a second report beside
it, the e-mail body reads it). The lines are translation keys; the words for the billed entity come from
`agentApplicationWording.php`.

**Translation.** Every text the module writes for the owner outside the model's answer (the template report, the stop
reason, the plan-less stall reply, schedule notices and schedule refusals) goes through
`AgentOwnerFacingTextTranslationService::translateOwnerFacingText()`. The key is the English text; a missing
translation answers the English text with its placeholders filled; the service never throws. Default: the framework's
`Translatable::translateKey()`; a plural line (`Translatable::CONTEXT_MANY`) is looked up by its plural English wording.
A host with a translation layer of its own overrides `translateKeyWithApplicationTranslations()` in a same-path
subclass. A host that defines a global function `___()` keeps it: the default calls it when it exists. The module
never calls a global function that neither the framework nor the module defines (the contract test
`SourceCallsOnlyDefinedGlobalFunctionsTest`).

The fixed texts of the template report, the closing message, the pause footer, the stop reasons and the plan-less
stall reply are the `…MESSAGE…` constants of `AgentRunReportTexts` (`AgentRunReport::STOP_REASON_*` and
`AIConversationAgentService::STALL_GIVE_UP_REPLY` name them). Their folder is a scan directory of the package's
`i18n/server-messages.json`, so `ddd-server-messages collect` hands the keys with their hints to the application's text
export; a count-dependent line lists its singular key, its plural wording (`…_PLURAL_WORDING`) is that key's MANY value.
The test `RunReportTextsAreListedForTheTextExportTest` fails on a report text written as a literal or not listed.

## Late delivery

A run that died before it delivered still owes. The package command
`app:agent:deliver-owed-reports-and-resume-owed-turns` (host duty "deliver owed reports" in the entry skill
`ddd-module-agents-specialist`; the host adds its cron line) runs every few minutes:

1. `AIConversationsService::findConversationIdsOwingReports()` — owed, not delivered, in no live run state (not
   RUNNING, AWAITING_DELEGATES or QUEUED; IDLE, an empty state and the terminal states qualify), not part of an
   evaluation run's tree, this environment, without work whose end wakes it (the SQL form of the shared question,
   `AgentWakingWorkService::buildHasUnfinishedWorkThatWakesSql()`: a run resting IDLE while its job runs is not late),
   oldest first (`OWED_CONVERSATIONS_BATCH_LIMIT` per pass);
2. per conversation, as its account: `AIConversationAgentService::deliverOwedReportLate()` — claims, then
   `composeAndAppendOwedReport()`: a pending REPORT call is bound to the final text; a run that ended its own turn
   without an outcome has its report text mailed, chosen by its place, never its wording
   (`AIConversationMessages::getReportTextOfTurnWithoutOutcome()`: the turn's final text, or, when the forced step was
   answered with text again, the text before the `SIGNAL_SOURCE_OWNER_REPORT_FORCED_CALL` note — so a final text that
   only says "nothing new" without the call is mailed); otherwise the template
   report with the stop reason of the newest error row. Then the purpose closes when its goal is reached;
3. on an error, `deferOwedReport()`.

A late template delivery also records the run as failed on its schedule (`recordRunTerminalOfConversation()` with a
failed run): the failure streak, the backoff and the owner notice follow.

## The mail

`composeAndSendReportEmail()` is the single entry: nothing happens unless the channel is EMAIL, the run is no
evaluation and the scope is eligible. Asynchronously it dispatches `AIConversationReportEmailSendMessage` (the
conversation id only; `AIConversationReportEmailSendHandler`, on the transport the entry skill lists for it), which
calls back synchronously; that calls `AgentOwnerReportEmailsService::sendReportEmail()`.

**The package default sends nothing and returns false.** A host overrides `AgentOwnerReportEmailsService` at the same
path to send the mail (and, if it wants, to render widgets of the report as images — that is application code). A
failed send gives the claim back and defers; after `REPORT_EMAIL_GIVE_UP_AFTER_SECONDS` from the run's start it gives
up and keeps the claim. `composeOwnerReportOfRun()` builds the content (`AIConversationOwnerReport`: subject, body from
the marked report, else the final text, else the template — `BODY_SOURCE_*`).

## Earlier reports of a task

`AgentTaskRunReportsMCPPackage` (skill `Agent.TaskRunReports`, only under `Schedule.Run` and a purpose that inherits from it; listed in its
`preloadSkillNames`, which a fired run does not apply — the run loads it, schedules reference):
`getPreviousTaskRunReports` returns the reports the earlier runs of the same schedule wrote — model-written ones only
(`findModelWrittenOwnerReportOfRun()`), newest first, each with its widget blocks and whether the task changed since
(`AIConversationEarlierRunReport`; the comparison of the run's seed with the current task is
`AIConversationSchedule::isCurrentTaskOfRunSeed()`). The run keeps their structure and states what changed. Nothing is stored or
injected into the seed.

## Ineligible scopes

`handleReportObligationForIneligibleScope()`: an ended or erased scope closes the obligation (`suppressionReason`,
`suppressedAt`, and the delivered stamp); a suspended scope defers it up to
`REPORT_SUPPRESSION_DEFER_CEILING_SECONDS` from the run's start, then closes it. Cancelling a schedule for an ended
scope also closes the owed reports of its runs (`cancelRunsAndCloseReportObligationsOfSchedule()`); it first stops the
background jobs of its runs (`stopBackgroundJobsOfRunsOfSchedule()`: stamp `REPORT_KIND_RUN_CANCEL` once per job, then
the providers cancel the work; no notification).

## What a host provides

Full class names of what a host extends or calls here: `DDD\Domain\AI\Services\Conversations\Agent\AgentOwnerReportEmailsService`, `DDD\Domain\AI\Services\Conversations\AIConversationsService`, `DDD\Domain\AI\Services\Conversations\AIConversationAgentService`, `DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService`.

- `AgentOwnerReportEmailsService` (same path) — without it no report mail ever leaves.
- The owed-reports console command and its cron line.
- The translations of the template report lines (the keys of `AgentRunReportTexts`, collected from the package's
  `i18n/server-messages.json`; or its own `AgentOwnerFacingTextTranslationService`), and the
  wording keys of `agentApplicationWording.php`.
- `reportChannel` and `initiatorType` on the runs it starts itself.

## Traps

- No mail override: `sendReportEmail()` answers false, the claim is given back and the report deferred, so every EMAIL
  run's report stays owed. The owed-reports command retries the mail on every pass for
  `REPORT_EMAIL_GIVE_UP_AFTER_SECONDS` from the run's start, then gives up and keeps the claim. Expect a day of retries
  per run and no mail.
- Treating `reportDeliveredAt` as proof of a mail: it is the claim of the platform, not the acceptance of a provider.
- The tool's description carries example situations; a host whose runs report on other things should keep that in mind
  when it reads the model's choice of outcome.

## The language of a pause report

`AgentRunReport::composeFromConversation()` and `AgentRunTerminalReport` translate in the turn's reply language
(`AIConversation::resolveReplyLanguageCode()`: the applied reply-language decision of the owner's newest message, else
the configured chain) — never the configured language alone: an owner writing German in an English-configured space got
the English "I paused here: …".

## Deliverables committed at the turn's end

A package that commits files at the turn's end (a sandbox's `out/` folder saved into the drive, from its
`AIConversationSettledOwnerTurnListener`) hands their references to
`AgentTurnDeliverablesService::showFilesCommittedAtTurnEnd()`: every file no `DriveFiles` card of the current turn shows
gets ONE card written by the platform (`AgentTurnDeliverablesService::DELIVERABLES_CARD_REASON`;
`AgentTurnDeliverablesService::buildCardOfFilesNotShown()`, `AgentTurnDeliverablesService::findReferencesShownInCardsSince()`),
after a normal end and a budget close alike — a reply that ended at its step limit could no longer call `showFiles`.
A file counts as shown when a `DriveFiles` card or an `ImageGallery` block of the turn names its reference. The card
lists at most `AgentTurnDeliverablesService::MAX_FILES_IN_TURN_END_CARD` (8; a host overrides
`AgentTurnDeliverablesService::getMaxFilesInTurnEndCard()` in a same-path subclass) files; with more left its title
says how many (`AgentTurnDeliverablesService::buildCappedCardTitle()`, key
`AgentRunReportTexts::TURN_END_FILES_CAPPED_TITLE_MESSAGE`, in the reply language). When a card or a gallery of the
turn showed a file inside `out/<folder>/`, every other file of that `out/<folder>/` subtree is a working file of the
same result (resized pictures, the source beside the document) and gets no card
(`AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownFiles()`; paths from the store's file cards,
`AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownPaths()`, `AgentTurnDeliverablesService::findOutFolderOfPath()`).
The dedup is by reference: a card
that showed a workspace file under another reference than the committed `drive/<id>` does not count — the package
that commits keeps its deliverables in `out/` and its working copies elsewhere, so the card lists what the owner wants.

