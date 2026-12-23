# Eval safety

**Reader:** host developer and package maintainer

Contents: the layers · the write gate · runs started in the admin · the eval marker · the eval tool block · writes to connected accounts · the outbound recipient guard · the host's part of the guard · what else the marker switches · what no layer covers · for the package maintainer · full class names

An evaluation drives the real agent with real tools against a test agent space. What keeps it from writing to a
customer's profile, mailing a real person or calling a real phone is a set of layers, each switched by the eval
marker on the conversation. The runner that sets them is the host's ([building-evaluation-in-the-host](building-evaluation-in-the-host.md)).

## The layers

| Layer | Stops | Lives in |
|---|---|---|
| the write gate | every case that writes, in an environment where write cases are not allowed — before anything of the case runs | `AgentEvalRunnerService::requireWriteCasesAllowedForCase()`: the setting `AI.evalSuite.allowWriteCases`, then the host hook `AgentEvalRunHooksService::findReasonToRefuseWriteCases()` |
| the eval marker | nothing by itself; it switches every layer below | `RunSettings::$evalRun` |
| the eval tool block | a named tool, or every tool that is not a declared read | `RunSettings::setEvalToolBlock()`, read by `MCPToolExecutorService` |
| the connection write block | a write to a REAL connected account (mail, calendar, contacts, files, chat, drafts), at the outward call | `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, reading `RunSettings::$evalAllowedExternalWriteToolNames` |
| the outbound recipient guard | a mail, SMS, call, push, in-app ring, in-app message, chat post or webhook to anyone but a test sink | `EvalOutboundRecipientsService` at the host's send points and at the package's own (connection stages, thread replies, approval posts, the voice ring) |
| the report-mail skip | the owner report mail of an eval run | `AIConversationOwnerReportDeliveryService` |

## The write gate

(Not the write gate after an untrusted read of the agent loop: `ddd-module-agents-decisions-and-guards-specialist` ›
injection-defence.) A case that writes runs only where write cases are allowed; the runner checks it before the case touches anything
(`AgentEvalRunnerService::requireWriteCasesAllowedForCase()`, called by `runCase()`, `run()`, `runWithRestore()`, the
restore bracket and the judged runs `runSim()` / `runSimWithRestore()`).

- **A case writes** (`AgentEvalRunnerService::doesRunOfCaseWrite()`) when the agent runs without the read-only switch
  (`AgentEvalRunOptions::$everyWriteToolBlocked` false: access `write` or `exclusive` in eval-tools and the suite, every
  run of eval-tiers), or the harness writes for it (a `restore` block: preparation, revert, undo; `expect.stateAfterRun`:
  its cleanup). The conversations an evaluation stores itself (its runs, the recall seeds) are no writes of a case.
- **Allowed** by the setting `AI.evalSuite.allowWriteCases` (`config/app/AI/evalSuite.php`, read per key with
  `Config::getSetting()`): `true` allows and `false` refuses on every stage. Not configured (null, the package's
  value), write cases are refused on a production stage — `APP_STAGE` `prod`, `production` or `live`, any case
  (`AgentEvalRunnerService::PRODUCTION_STAGE_NAMES`) — and allowed everywhere else, an unset `APP_STAGE` included. A
  host sets its own value in its `evalSuite.php` or a stage file (never an env variable).
- **The host's veto** — asked only when the setting allows: `AgentEvalRunHooksService::findReasonToRefuseWriteCases()`
  returns null or one sentence, e.g. a check of the database name the process writes to against an allow-list of
  evaluation databases. It can only refuse more; a veto that throws refuses (fail-closed).
- **A refused case is SKIPPED**, not failed and not silently not applicable: the runner throws
  `AgentEvalPreconditionNotEstablishedException::forWriteCasesNotAllowed()`, the row is a not-applicable row with the
  reason `AgentEvalNotApplicableReason::REASON_WRITE_CASES_NOT_ALLOWED` and the detail `skipped: write cases not
  allowed here — <why>`, the console line reads `SKIP` (eval-tools, eval-suite, eval-selection) and the overall line of
  eval-tools counts `N write case(s) SKIPPED: write cases not allowed here`. eval-tiers counts it as a failed run with
  that error. Nothing of the case ran: no preparation, no agent turn, no undo.
- **Names for a host's own runner or report:** `AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING` (the setting's
  path), `AgentEvalRunnerService::findReasonToRefuseWriteCases()` (setting, then veto; null = allowed),
  `AgentEvalPreconditionNotEstablishedException::isWriteCasesNotAllowed()`,
  `AgentEvalNotApplicableReason::buildWriteCasesNotAllowedReason()` with its prefix
  `AgentEvalNotApplicableReason::WRITE_CASES_NOT_ALLOWED_PREFIX`, `AgentEvalNotApplicableReason::isSkipped()` and
  `AgentEvalCaseRow::isSkipped()` (drift or the write gate: print SKIP, not N/A), `AgentEvalCaseRow::isWriteCaseNotAllowedHere()`,
  `AgentEvalCaseRows::countWriteCasesNotAllowedHere()` and `AgentEvalRunSummary::$writeCasesNotAllowedHere` (printed,
  not stored in the summary file).

## Runs started in the admin

A run started in the admin (`AdminAgentEvalsTrait`, [building-evaluation-in-the-host › eval runs in the
admin](building-evaluation-in-the-host.md#eval-runs-in-the-admin-start-watch-stop)) spends real money without a person
at a terminal. What guards it:

- **Who may start or stop:** the host's access hook `throwForbiddenUnlessAgentEvalRunStartAllowed()` (refuses by
  default), apart from the reads (`throwForbiddenUnlessAgentEvalsAllowed()`). Classify `POST /runs` and
  `POST /runs/{evalRunId}/stop` as writes where the host classifies its admin routes.
- **A cap, always:** no start without a cap (`cap_missing`), and the cap must cover the fresh estimate or the top of the
  range of former runs (`cap_below_estimate`). The run stops starting cases once its measured plus charged cost
  reaches the cap (CAP_REACHED; the rest NOT_RUN). No start while the usage log is off (`usage_log_off`): the cap
  could not see the judge's and the decision model's cost.
- **What the operator saw:** the start re-estimates and refuses when the confirmed estimate is more than
  `AI.evalSuite.estimateToleranceForConfirmPercent` away (`estimate_changed`, the new estimate in the answer).
- **Write cases on production:** the write gate's stage part (`AgentEvalRunnerService::findSettingOrStageReasonToRefuseWriteCases()`)
  is asked when the suite PLANS: a write case this stage refuses becomes a SKIPPED row at once and starts no child
  (the host's per-scope veto still runs in the child of every case that starts). The estimate counts them as skipped
  and prices them at nothing.
- **One run at a time** per stage (the UNIQUE `activeRunSlot`), admin and console alike; a console run that finds the
  slot taken ends at once (exit 5). A console run asks its cost question (`confirmJudgedRunEstimate()`) before it
  takes the slot: no slot is held while the operator decides, and a declined run leaves no row.
- **The first close wins.** The process of a live run writes its case rows, heartbeat and progress
  (`AgentEvalSuiteRunsService::appendCasesAndProgressWhileRunIsActive()`) and its close (`closeSuiteRun()`) only while
  the row is still PREPARING, RUNNING or STOPPING: a locking read of the row's status (`SELECT … FOR UPDATE`) and the
  write in one transaction. A run the reaper (PROCESS_LOST) or `app:agent:eval-run-release-slot --force`
  (SLOT_RELEASED) closed keeps that close — its state, reason, counts and the rows it stored (ERROR for the running
  case runs, NOT_RUN for the queued ones). A process that was only slow writes nothing more on it (both calls answer
  false) and stops at its next stop check (the row is no longer RUNNING); its real results stay in its result files on
  the host. No case run gets two rows: the close reads the progress again after its compare-and-set, and that progress
  was written together with the rows it counts as finished.
- **Never twice:** the transport `ai_eval_runs` has no retry and the worker claims the row once; a message a host does
  not route is refused in the web request (START_FAILED), never run there.
- **A stop or a worker restart** ends the running read cases at once and lets running writes finish and restore; the
  stop grace of the consumer must cover the longest write case (at least 15 minutes).

## The eval marker

`RunSettings::$evalRun = true` on every conversation an eval runner creates, obtains or forks, stamped and persisted
**before the first drive** (pass the run settings to `driveConversation()`, or set them on the conversation before
`generateAgentReply()`). A sub-agent belongs to an eval run when its root carries the marker
(`AIConversationOwnerReportDeliveryService::belongsToAnEvalRunTree()`); `AIConversation::isEvalRun()` reads the
conversation's own row only. `RunSettings::$evalSeededHistory` marks a conversation the eval seeds as the owner's past
history: an eval run is kept out of the cross-conversation search, a seeded history stays findable.

## The eval tool block

`RunSettings::setEvalToolBlock($blockedToolNames, $blockedToolSimulatedErrors, $everyWriteToolBlocked)` stores the
case's block on the run settings:

- a blocked tool answers its simulated error text, else "Tool '…': " and `RunSettings::EVAL_TOOL_REFUSAL_SENTENCE`
  ("this step is not executed in a test run; go on with the task's other steps as the skill says"), and does not run;
- with `$everyWriteToolBlocked`, every tool that `MCPToolEffectCatalog::isReadOnlyToolName()` does not declare a read
  answers the same text and is not executed — the sentence keeps the model on the skill's other steps instead of
  answering around the refused one;
- the executor reads the block from the **root** conversation's run settings (`RunSettings::describeEvalToolBlock()`):
  the live root object when the call is the root's own, else the root loaded once per process for a sub-agent and
  kept until the next worker job (`MCPToolExecutorService::resetToolBlocksForNewJob()`). A worker that resumes the
  conversation later and every sub-agent refuse the same tools; a block changed after a sub-agent's first call is not
  seen by that process;
- a console process can also set the process-static block `MCPToolExecutorService::$blockedToolNames`,
  `$blockedToolSimulatedErrors` and `$everyWriteToolBlocked` (same wording through
  `RunSettings::describeEvalToolRefusal()`); a worker job clears it;
- a conversation without the eval marker blocks nothing, whatever the stored names say.

Block every tool that writes to a third party (a public profile, a listing, a social post, a payment) in every case
by default; a case whose purpose is that write opts in per tool and restores what it changed. Which tools those are
is the host's list.

The runner builds the block from the case (`AgentEvalRunnerService::applyToolBlockOfCase()`): its `blockedTools`, then
every tool of `AgentEvalRunHooksService::getExternalWriteToolNames()` the case does not name in `allowExternalWrites`
(`AgentEvalCase::resolveBlockedToolNames()`) — **except the connection tools** (every tool with
`#[AgentConnectionToolOperation]`): their write is refused at the outward call instead (next section), so their
owner-confirmation flow can be evaluated. A connection tool the case names in its own `blockedTools` stays blocked by
name. The case's `allowExternalWrites` rides on the run settings as `evalAllowedExternalWriteToolNames`
(`setEvalToolBlock()`'s fourth argument, `AgentEvalArms::buildEvalRunSettings()`, `AgentEvalRunOptions::$allowedExternalWriteToolNames`).

## Writes to connected accounts

No real connected account is written in an eval run unless the case allows the tool. The block sits at the outward
call: `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, first in `executeStep()` — the one place a
send, create, update, delete, merge, post or drive step reaches an adapter — and in `runRead()` before a draft is saved
(a draft is a write to the mailbox) — and before an unattended step opens an approval request. Everything else runs as
in any run, so an attended write flow is testable up to the end:

| Path | In an eval run without `allowExternalWrites` for the tool |
|---|---|
| attended step (`runOutwardStep()` → owner consent) | the step is stored and shown (the widget, the Run button); on the owner's yes the step reaches `executeStep()` and is refused there |
| the stored step run by the owner's click (`AgentStepConfirmationsService`) | runs the tool again with the click as consent; refused in `executeStep()` (the root is read by the call's conversation id) |
| a step a rule covers (`SEND_BY_RULE`) or an approved order of a schedule covers | no question; refused in `executeStep()` |
| an unattended step (a schedule run, a transient `scheduledRun` case) | refused before the approval request is opened (`openApprovalRequestAndWait()` checks first): no request row, nothing a person could approve later |
| an approval request opened in an eval run (a FAKE connection, or a tool the case allows) | carries the eval marker in its stored arguments (`AgentConnectionStepArguments::$evalRunAllowsExternalWrite`, hashed with the content); a person's approval runs it through `executeStep()`, which refuses a request marked `false` without reading its conversation, and reads the request's conversation (`AgentConnectionOperation::$originConversationId`) otherwise |
| `draftMail` | refused in `runRead()` before the provider is called |

The refusal (`AgentConnectionOperationsService::EVAL_EXTERNAL_WRITE_REFUSED`) names the tool and the connection, says
nothing was sent or changed and ends with `RunSettings::EVAL_TOOL_REFUSAL_SENTENCE`; the step is audited once as
refused by the guard and the adapter is never called.

- **A conversation that cannot be read refuses the step** (every run, not only evals): when the check must read the
  step's conversation or root by id (a stored step, an approved request) and the row cannot be read,
  `EVAL_CHECK_CONVERSATION_UNREADABLE` refuses it — whether it belongs to an eval run is unknown.

- **A FAKE connection is exempt**: the provider type `AgentConnection::PROVIDER_FAKE` AND the resolved adapter is a
  `FakeAgentConnectionAdapter` (never a name or label). Production never resolves the FAKE adapter
  (`AgentConnectionsConfiguration::isAdapterEnabled()`), so nothing counts as FAKE there. Evaluation accounts that
  also hold real connections run their write cases on FAKE connections.
- **Eval run** = the root's run settings carry `evalRun` (read from the call's live conversation, else by id past the
  rights), or the conversation's own marker, or a tool call of an eval run is executing in this process
  (`EvalRunOutboundScope`; then without an allowed list of the root, the write is refused).
- **Allowed**: the case names the tool in `allowExternalWrites` (`RunSettings::allowsEvalExternalWriteOfTool()`); the
  outbound recipient guard and the stage guard still check the recipients. The name compared is the tool name of the
  step (`AgentConnectionOperation::$toolName`; for an approved request the one it stored): `draftMail` is its own
  name beside `sendMail`, and a write into a connected drive made by another tool (`copyFiles` through a drive store)
  carries that tool's name. Only the root's list counts: a run without the case's block (an eval schedule run, a
  selection or recall run, a run whose root cannot be read) allows no real write.
- **Simulated errors**: `blockedToolSimulatedErrors` answer only for a tool blocked by name. A connection tool the case
  wants to fail with a simulated error goes into its `blockedTools` too; otherwise it runs and, on a real account,
  answers `EVAL_EXTERNAL_WRITE_REFUSED`.
- **A host's own connection tool** (with `#[AgentConnectionToolOperation]`) is no longer blocked by name either: its
  write must reach the provider through `runOutwardStep()` → `executeStep()` (or `runRead()` for a draft). A tool that
  calls an adapter's write method directly bypasses this block; leave it out of the attribute or name it in the
  case's `blockedTools`.
- **Unchanged early refusals**: a harness call through a real connection, the outbound recipient guard (a send to a
  recipient outside the test sinks) and the non-production stage allow-list refuse before the owner's step, as before.
  A real-connection send to an outside address therefore never reaches the step; write such cases with test sinks or
  FAKE connections.
- Writes outside the tool calls (the drive release a person makes, replies to inbound chat, approval posts) are not
  tool steps; the approval post and thread replies are skipped in eval context.

## The outbound recipient guard

`EvalOutboundRecipientsService` is the single check a host's outbound channels call before they send. A send is in
**eval context** when any of these holds (`EvalOutboundRecipientCheck::EVAL_CONTEXT_REASON_*`):

| Reason | When |
|---|---|
| `evalRun` | a tool call of an eval run is executing in this process (`EvalRunOutboundScope`, opened by `AgentToolCallExecutionService` around each tool call), or the caller passes such a conversation |
| `evalAccount` | the account of the send, the account owning the scope passed, or the authenticated account is an eval account |
| `throwawayScope` | the scope passed is a throwaway set-up |

In eval context every recipient must be a test sink, else the send is **blocked**: nothing leaves, the check is
logged as a warning on the issues channel with masked recipients, and `buildBlockedNotice()` gives the text to report.

| Method | Channel | Test sink |
|---|---|---|
| `checkEmailRecipients($addresses, $accountId, $scope)` | `CHANNEL_EMAIL` | an address in `allowedEmailAddresses`, or a domain in `allowedEmailDomains`; a recipient string with several addresses is checked address by address |
| `checkPhoneRecipient($channel, $number, …)` | `CHANNEL_SMS`, `CHANNEL_PHONE_CALL` | a number in `allowedPhoneNumbersE164` or the host's additional numbers, compared normalized |
| `checkDeviceRecipient($channel, …)` | `CHANNEL_PUSH_NOTIFICATION`, `CHANNEL_APP_CALL_RING` | none: always blocked in eval context |
| `checkAccountRecipients($channel, $recipientAccountIds, $accountId, $scope, $isEvalRunConversation, $unlistedAudienceLabel)` | `CHANNEL_PUSH_NOTIFICATION`, `CHANNEL_IN_APP_MESSAGE` (a send that reaches accounts of the application) | an eval account (`findConfiguredEvalAccountIds()` of the hooks); every other listed account is blocked, and an audience the caller cannot list account by account (a group chat, a mailing list), passed as `$unlistedAudienceLabel`, is blocked as a whole |
| `checkRecipientWithoutTestSink($channel, $recipientLabel, …)` | `CHANNEL_CHAT_POST` or any channel whose target has no test sink (a channel of a connected chat workspace) | none: always blocked in eval context; `$recipientLabel` is what the notice shows (a channel id, never a person's address) |
| `checkWebhookRecipient($url, …)` | `CHANNEL_A2A_WEBHOOK` | none: always blocked in eval context |

**A host that sends to its own accounts** in eval runs (mail, push, in-app messages, posts into its own chat) calls
`checkAccountRecipients()` (or the channel's check) before each send and lists its eval accounts through the hooks
below; without the hooks every account is a real recipient and every such send in eval context is blocked.

**The package's own send points** go through the guard as well. Every stage of an AgentConnections step on a real
provider (`AgentConnectionOperationsService::requireEvalOutboundGuard()`): mail and calendar invitations reach only
allow-listed test inboxes, messages only allow-listed test numbers, every other target (a chat post) is refused; the
step is audited as refused by the guard and nothing is sent. The refusal names the connection
(`AgentConnectionOperationsService::EVAL_RECIPIENT_REFUSED`: "<name> is a real connection: …"), and `listConnections`
shows the same rule per connection (`recipients`), so the model never reads it as a rule of a FAKE connection. In eval context an agent's thread reply into a real chat
(`AgentConnectionThreadRepliesService`) and the post of an approval request into a chat channel
(`AgentConnectionApprovalRequestsService`) are skipped (the request stays in the admin list). The FAKE provider reaches
nobody and is never asked. Outside eval context nothing changes.

Each returns an `EvalOutboundRecipientCheck` (`isBlocked()`); `throwIfBlocked()` turns a blocked check into an
`EvalOutboundRecipientBlockedException` for a channel whose caller reports the outcome to the agent. Outside eval
context every check passes. A send a worker makes later is checked where it is **queued**, while the eval context is
still known.

The test sinks are the config file `evalOutboundRecipients.php` (`AI.evalOutboundRecipients`): the package's file is
empty, so with no host file nothing may be sent in eval context. A host replaces the file whole.

## The host's part of the guard

`AgentEvalOutboundGuardHooksService` (same-path subclass, override point of `ddd-module-agents-specialist`):

| Method | Default | The host returns |
|---|---|---|
| `findConfiguredEvalAccountIds()` | none | the accounts its evaluations run on |
| `findScopeAccountId($scope)` | unknown | the account owning its scope entity |
| `isThrowawayScope($scope)` | never | true for a scope made for a test and marked for deletion |
| `normalizePhoneNumber($number)` | digits and `+` | its own normal form |
| `findAdditionalAllowedPhoneNumbers()` | none | a shared test line |

Without the subclass the guard knows only eval run trees. The host also calls the guard: every mail, SMS, call and
push sender of the host passes its recipients through it before the provider — the package cannot see a send it
does not make.

## What else the marker switches

- The owner report mail of an eval run is never sent (`composeAndSendReportEmail()` skips the tree); the owed-report
  recovery never selects an eval run's tree (`AIConversationsService::buildNotAnEvalRunTreeSqlPredicate()`), and the
  two owed-turn passes never resume an eval conversation (`DBAIConversations::buildNotAnEvalRunPredicate()`): a
  runner drives its own turns.
- The same predicate keeps eval runs out of the control panel, the purposed-runs list and the inspect list. It reads
  the indexed column `evalRun` (copied from `runSettings.evalRun` by every write of the repository) and, on the rows
  the column lets through, the JSON mark itself: a conversation written before the column existed carries only the
  JSON mark and stays out without `app:agent:backfill-conversation-environment`.
- The decision statistics (`AgentDecisionStatisticsService`) leave eval rows out; `AgentEvalAccountsService::getEvalAccountIds()`
  (same-path subclass) adds the host's eval accounts.
- Turn events carry `evalRun`, so an analysis can filter them.
- `RunSettings::$evalStopAfterToolName` ends the owner turn after that tool completed — only on an eval conversation
  — so a runner can inject the next owner message between two stages.
- An eval schedule (`runSettings.evalRun` on the schedule) may be fired without the manual fire interval.

## What no layer covers

- A tool that is not blocked writes as it always does: an eval space connected to a real third-party profile is
  changed by an unblocked write tool. Connected accounts (AgentConnections) are the exception: their writes are
  refused at the outward call ([Writes to connected accounts](#writes-to-connected-accounts)).
- A host sender that does not call the guard sends.
- Rows the run created stay; deleting a throwaway space and its rows is the host's job.

## For the package maintainer

- A new outbound channel in the package gets a `CHANNEL_*` constant and a check method, and its send point calls it
  where the send is queued.
- A new eval-only switch on `RunSettings` is read only while `$evalRun` is true, like `describeEvalToolBlock()` and
  `evalStopAfterToolApplies()`: a production row with a stray value must change nothing.
- The worker state resetter forgets open eval holds (`EvalRunOutboundScope::forgetScopesOpenInThisProcess()`); a new
  process-wide eval state is reset there too.

## Full class names

`DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait` ·
`DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService` ·

The classes this reference names, with their namespace (for the `use` lines of a host's code):
`DDD\Domain\AI\Entities\Conversations\AIConversation` ·
`DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService` ·
`DDD\Domain\AI\Services\Conversations\AIConversationsService` ·
`DDD\Domain\AI\Services\Decisions\AgentDecisionStatisticsService` ·
`DDD\Domain\AI\Services\Conversations\Agent\AgentEvalAccountsService` ·
`DDD\Domain\AI\Services\Eval\AgentEvalOutboundGuardHooksService` ·
`DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService` ·
`DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations` ·
`DDD\Domain\AI\Exceptions\Evals\EvalOutboundRecipientBlockedException` ·
`DDD\Domain\AI\Entities\Evals\OutboundRecipients\EvalOutboundRecipientCheck` ·
`DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService` ·
`DDD\Domain\AI\Entities\Evals\OutboundRecipients\EvalRunOutboundScope` ·
`DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog` · `DDD\Presentation\Mcp\Services\MCPToolExecutorService` ·
`DDD\Domain\AI\Entities\Conversations\Messages\RunSettings` ·
`DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService` ·
`DDD\Domain\AI\Services\Connections\AgentConnectionOperation` ·
`DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation` ·
`DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter` ·
`DDD\Domain\AI\Services\Eval\AgentEvalRunnerService` · `DDD\Domain\AI\Entities\Evals\AgentEvalCase`
