# The turn trace and the inspection of conversations

**Reader:** host developer and package maintainer

Contents: 1. What it is · 2. The trace service · 3. The three levels and the trace view policy · 4. The window and its paging facts · 5. A turn and
its texts · 6. Step kinds and step ids · 7. The enricher port · 8. The inspect service · 9. The routes · 10. File
changes and worked records · 11. For the package maintainer · Full class names

## 1. What it is

The turn trace is a read model: it shows what the agent did in each turn of one conversation as a list of steps. It is
built on every read from rows that exist anyway (messages, turn events, file changes, compaction nodes, the cost rows
of the tree and the conversation's decision log) and stores nothing. Two audiences read it:

- the owner of a conversation in the chat (`AgentConversationTraceTrait`), under the owner's read rights;
- an inspector in an admin API (`AdminAgentConversationsInspectTrait`), behind a gate of the application, with the
  entity rights lifted after the gate.

Both get the same value objects. The console still has its own readers (`app:agent:inspect`, `app:agent:diagnose`);
the trace does not replace them.

## 2. The trace service

`AgentConversationTraceService::buildTurnTraces()` takes the conversation and an `AgentTraceOptions` and answers an
`AgentTurnTraces`. The caller has decided who may read; the service checks nothing.

| Step of the build | Method |
|---|---|
| read the rows of the conversation in position order | `findMessagesInOrder()` |
| cut them into turns: a turn starts at a row of the owner or at a signal that started work | `sliceMessagesIntoTurns()` |
| pick the window of turns the options ask for | `buildTurnTraces()` |
| set the paging facts | `applyPagingFacts()` |
| build one turn: its texts, its steps, its totals, its outcome | `buildTurnTrace()` |
| read the whole text of one message that the trace cut | `findMessageWithWholeText()` |

Every read of the service is a protected or public method of its own, so a test replaces the reads with fixtures and
runs the build without a database.

## 3. The three levels and the trace view policy

`AgentTraceOptions::$detailLevel` is `DETAIL_LEVEL_RESULT`, `DETAIL_LEVEL_STEPS` or `DETAIL_LEVEL_DEBUG`, ordered
lowest first in `AgentTraceOptions::DETAIL_LEVELS` (RESULT < STEPS < DEBUG; `rankOfDetailLevel()`,
`lowerDetailLevel()`).

- **RESULT** is the answers only: each turn keeps its initiator, its answer texts, its queued owner messages, its times
  and its outcome; `steps` is empty and every step figure (`modelCallCount`, `toolCallCount`, `subAgentCount`,
  `commandCount`, `fileCount`, `linesAdded`, `linesRemoved`) is 0
  (`AgentConversationTraceService::reduceTurnTraceToResult()`). The file changes of the chat and the inspection answer
  an empty list at RESULT, the chat's diff of one change 403.
- **STEPS** is what the owner may always see: which tools ran, which skills were loaded by a call, sub-agents, widgets,
  the task plan, errors, the texts of the turn. No arguments, no results, no model name.
- **DEBUG** adds the model calls with their usage, decisions, compactions, signals, the skills loaded without a call of
  the model, arguments and results. A field of the DEBUG level is not built at STEPS: it is absent from the answer,
  not null.

The kinds that exist at DEBUG only are `AgentTraceStep::DEBUG_ONLY_KINDS`; a skill load without a call of the model is
a DEBUG step as well. A link to such a step therefore resolves only in a trace read at DEBUG.

**Who reads which level is the application's decision, in one place:** `AgentTraceViewPolicyService` (a public service,
replaced by a same-path subclass `App\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService` or a
container definition). Its override point:

```php
public function findPolicyForReader(Account $reader, ?AIConversation $conversation, string $surface = self::SURFACE_CHAT): AgentTraceViewPolicy
{
    $maxDetailLevel = $this->readerHoldsTheDebugRight($reader) ? AgentTraceOptions::DETAIL_LEVEL_DEBUG : AgentTraceOptions::DETAIL_LEVEL_STEPS;
    return AgentTraceViewPolicy::of($maxDetailLevel, AgentTraceOptions::DETAIL_LEVEL_STEPS);
}
```

- `$surface` is `SURFACE_CHAT` (the chat's trace routes and the conversation read) or `SURFACE_INSPECT` (the
  inspection routes). `$conversation` is null only for the parameterless hooks below.
- Package default (the behaviour before the policy): CHAT → `of(STEPS)`, INSPECT → `of(DEBUG)`; no signed-in account
  (`findPolicyWithoutReader()`) → `of(STEPS)` on both surfaces. The controllers enter through
  `findPolicyForSignedInReader()`.
- `AgentTraceViewPolicy` (value object, `DDD\Domain\AI\Entities\Conversations\Trace`): `maxDetailLevel`,
  `defaultDetailLevel`, `isSwitchShown`. Build it with `AgentTraceViewPolicy::of($max, $default = null)`: the default
  is lowered to the maximum (null = the maximum), an unknown maximum reads as RESULT (fails closed), `isSwitchShown` is
  false when only one level is allowed (a maximum of RESULT). `getAllowedDetailLevels()`, `allowsDebug()`,
  `isResultOnly()`, `resolveDetailLevel(?string $requested)`.
- **The lock sits on the server.** Every trace read is built at `$policy->resolveDetailLevel($requestDto->detailLevel)`
  (`AgentTraceOptions::resolveDetailLevel($requested, $max, $default)`): a request above the maximum is lowered to it,
  a request below it is kept, a request that names no level (or an unknown one) gets the default. The context
  composition, the sent payload and the whole result of a tool call need `allowsDebug()` (403 otherwise; checked after
  the conversation is found, so an unknown id answers 404 first).
- **The client gets the policy** as `traceViewPolicy`, JSON `{"maxDetailLevel":"DEBUG","defaultDetailLevel":"STEPS","isSwitchShown":true}`
  (plus the serializer's `objectType`), on: the conversation read `GET /{aiConversationId}` of
  `AgentConversationReadsTrait` (`AIConversationGetResponseDto::$traceViewPolicy`, nullable: null on the write routes
  that answer the same DTO), the chat trace `AIConversationTraceGetResponseDto`, the inspection header
  `AdminAgentConversationGetResponseDto` and the inspection trace `AdminAgentConversationTraceGetResponseDto`. A
  client builds its view switch from it (show it only with `isSwitchShown`, offer the levels up to `maxDetailLevel`,
  open at `defaultDetailLevel`).
- **The old hooks are thin delegations:** `AgentConversationTraceTrait::isAgentDebugAllowed()` and
  `findAllowedTraceDetailLevel()` (policy of CHAT without a conversation), `AdminAgentConversationsInspectTrait::findInspectTraceDetailLevel()`
  (INSPECT). No route asks them; the routes ask `findTraceViewPolicy($conversation)` /
  `findInspectTraceViewPolicy($conversation)`, which ask the service. An override of an old hook in a host controller
  no longer changes the level: move it into the service.

Every text of the trace passed the secret shortener (`RequestSnapshot::shortenSecretsInText()`), at every level. A text
that was cut carries a flag beside it.

## 4. The window and its paging facts

A conversation can have hundreds of turns, so a read asks for a window. `AgentTraceOptions::getWindowMode()` names the
three read modes; the answer repeats the mode in `AgentTurnTraces::$windowMode`.

| Mode | Asked with | Answer |
|---|---|---|
| `WINDOW_MODE_NEWEST` | no position | the newest turns, at most `getTurnLimit()` |
| `WINDOW_MODE_FROM_TURN` | `$fromTurnNumber` (and `$limit`) | the turns from that number on, at most the limit |
| `WINDOW_MODE_FOLLOW_UP` | `$afterMessageIndex` | every turn that holds a row after that position, whole, through the newest turn |

The follow-up position wins when a request names both. The limit defaults to `DEFAULT_TURN_LIMIT` and is capped at
`MAX_TURN_LIMIT`.

The facts hold in every mode:

- A turn number (`AgentTurnTrace::$turnNumber`, `$firstTurnNumber`, `$lastTurnNumber`) is the position of the turn
  among all turns of the conversation, from 1, oldest first. It is never a position in the answer.
- `$totalTurnCount` counts all turns of the conversation at the read, also when the answer holds none.
- `$hasOlderTurns` and `$hasNewerTurns` are facts of the two page reads: whether turns exist before the first and after
  the last turn of the page. A page asked beyond the last turn holds no turn and says that older turns exist.
- A follow-up read is no page. Both flags are false there; a client keeps the flags of its page reads and replaces the
  turns from `$firstTurnNumber` on.
- `$newestMessageIndex` is the position a client passes as `$afterMessageIndex` on its next follow-up read.

The steps of a turn do not depend on the window the turn is read in: a step has the same id in all three modes.

## 5. A turn and its texts

`AgentTurnTrace` carries who started the turn, when it ran, its totals (model calls, tool calls, sub-agents, tokens,
cost of the tree), its outcome and its steps. The texts stand on the turn, not on a step:

- `$initiatorMessage` is the message that started the turn (an `AgentTraceMessage`); its `authorKind` is one of the
  `INITIATOR_AUTHOR_*` constants of the turn.
- `$answerMessages` holds one `AgentTraceMessage` per id of `$answerMessageIds`: every text the assistant wrote in the
  turn, in order. `isInterim` is true for a text whose model call also issued a tool call (the model said something and
  went on working); the last text without it is the answer.
- A model-call step whose call wrote such an interim text carries it as `AgentTraceStep::$assistantText`, so the text
  stands in the timeline where it was written.

A text is the stored one: line breaks and widget blocks are kept (`widgetTypes` names the blocks), only the status-line
marker of the model is removed. It is cut at `AgentTraceMessage::TEXT_MAX_CHARS` with `isTextCut` and `textChars` (the
length of the whole text); the admin route of section 9 reads the whole text of one message. `modelName` is a DEBUG
field, `modelLabel` (the model in words) exists at both levels.

`signalSource` on a message says that the platform wrote the text in the agent's name. A turn the owner stopped ends on
such a row (`AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER`): the turn then has `$isStoppedByOwner` and the
outcome `AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER`, also when its turn-end event was not written. That outcome
is no error: no statistic of failed turns counts it.

## 6. Step kinds and step ids

The kinds are `AgentTraceStep::KINDS`:

| Kind | Level | Built from |
|---|---|---|
| `KIND_THINKING` | STEPS | the row a model call produced |
| `KIND_MODEL_CALL` | DEBUG | the same row, with usage, cost, the loaded skills and the tools the call issued |
| `KIND_TOOL_CALL` | both | a tool-call row; arguments and result at DEBUG |
| `KIND_SKILL_LOAD` | both for a load call of the model, DEBUG for a load without a call | the load call, or the change of the loaded set between two model calls |
| `KIND_SUB_AGENT` | both | the sub-agent record of a delegate row, one step per sub-agent |
| `KIND_WIDGET` | both | a widget block of an assistant text or a widget row |
| `KIND_TASK_PLAN` | both | a plan tool call |
| `KIND_ERROR` | both | a failed row |
| `KIND_COMPACTION`, `KIND_SIGNAL`, `KIND_DECISION` | DEBUG | compaction nodes, signal rows, turn events and the decision log |

`AgentTraceStep::$stepId` is stable and unique within the conversation, so a client links to one step. Its forms:

```
m<messageId>.model          a model call (THINKING and MODEL_CALL share the id)
m<messageId>.call           a tool call, a load call, a plan call
m<messageId>.agent<number>  a sub-agent of a delegate row
m<messageId>.widget<n>      the n-th widget of a row
m<messageId>.error          a failed row
m<messageId>.signal         a signal row
m<messageId>.preload        skills loaded without a call of the model, before the model call of that row
e<eventId>                  a step from a turn event
d<messageIndex>.<site>.<n>  a decision that exists in the decision log only
c<nodeId>                   a compaction node
```

The part after the dot is one of the `STEP_PART_*` constants. Steps stand in row order; a client never re-sorts them.

## 7. The enricher port

A package that owns a tool adds what only it knows to the step of a call of that tool: the terminal block of a shell
command, the mark of a file edit. It implements `AgentTraceStepEnricher` and registers the class as a service; the
interface carries the tag (`AgentTraceStepEnricher::TAG`), and the trace service receives every tagged service.

- `enrichTraceStep()` is called once for every tool-call step with the step, the stored message and the options.
- An enricher leaves the step of a tool it does not own untouched.
- It reads the stored call only and makes no query.
- What it writes at STEPS is free of arguments, results and output; those belong to DEBUG and pass the secret
  shortener.

## 8. The inspect service

`AgentConversationInspectService` is the admin side: every method takes `$liftRights` and, when true, reads with the
entity rights lifted and restores them in a `finally`. The caller's gate has run before.

| Read | Method |
|---|---|
| one page of root conversations with the figures of each tree | `findInspectedConversations()` |
| the metrics of a period | `buildInspectMetrics()` |
| one conversation inside the caller's scope | `findConversation()` |
| its header | `buildConversationHeader()` |
| its turn trace | `buildTurnTraces()` |
| its sub-agents, their groups and the windows it waited in | `buildDelegationTree()` |
| its sandbox chronicle | `buildSandboxChronicle()` |
| the background jobs of its root, newest first, at most `BACKGROUND_JOBS_MAX_ROWS` (200), every field of the row with the outcome (a sub-agent's conversation lists its root's jobs; `startedByConversationId` names the one that started each) | `findBackgroundJobs()` |
| its file changes, one diff | `findFileChanges()`, `readFileChangeDiff()` |
| its compaction nodes | `findCompactionNodes()` |
| the context composition and the sent payload of a model call | `buildContextComposition()`, `buildSentPayload()` |
| the whole result of a tool call, the whole text of a message | `readToolCallResult()`, `readMessageWithWholeText()` |
| what the running turn does, for a reader who only looks: the step lines without a narrator call (`AgentActivityLinesService::findLinesForTurnWithoutNarrating()`, each with `AgentActivityLine::$stepName`), whether the turn runs, the background jobs of the root whose end is not reported (without `reference`, `workspaceKey`, `outcome`, `toolCallId`) | `findReaderActivity()` → `AgentReaderActivity` |

The list is set-based: one statement selects the page, one aggregate reads the figures of the page's trees, and one
statement reads the two text excerpts of every listed conversation
(`AgentInspectedConversation::$firstOwnerTextExcerpt`, `$lastAnswerTextExcerpt`; widget blocks left out, white space
collapsed, cut at `TEXT_EXCERPT_CHARS`). No read runs per row. `AgentInspectFilters` carries the filters of the
request and `AgentInspectScope` what the caller may read at all; a conversation outside the scope is not found.

The waiting windows of the delegation tree are derived from two sources, and each window names its own in
`AgentInspectWaitingWindow::$source`: the groups of sub-agents that hold the conversation
(`SOURCE_DELEGATION_BATCHES`), and the runs of sub-agents that have no group row because the run was driven inside the
turn (`SOURCE_SUB_AGENT_RUNS`). A background sub-agent holds nobody and forms no window. Overlapping waits are one
window; `AgentInspectDelegationTree::$waitingWindowSource` sums the sources up for the tree.

## 9. The routes

The chat trait is mounted on the application's conversation controller, the two admin traits on one admin controller
of the application, which sets the path prefix and the tag. The hooks and their defaults are in
`ddd-module-agents-specialist` › references/host-duties.md (section 10).

`AgentConversationTraceTrait` (below the conversation routes of the chat):

```
GET  /{aiConversationId}/trace
GET  /{aiConversationId}/fileChanges
GET  /{aiConversationId}/workedSubjects
GET  /fileChanges/{fileChangeId}/diff
GET  /{aiConversationId}/messages/{messageId}/contextComposition   DEBUG
GET  /{aiConversationId}/messages/{messageId}/sentPayload          DEBUG
GET  /{aiConversationId}/toolCalls/{messageId}/result              DEBUG
POST /{aiConversationId}/stop
```

`AdminAgentConversationsInspectTrait`:

```
GET /list
GET /metrics
GET /{aiConversationId}
GET /{aiConversationId}/trace
GET /{aiConversationId}/delegations
GET /{aiConversationId}/backgroundJobs                            empty at RESULT
GET /{aiConversationId}/fileChanges
GET /{aiConversationId}/fileChanges/{fileChangeId}/diff
GET /{aiConversationId}/workedSubjects
GET /{aiConversationId}/sandbox
GET /{aiConversationId}/compactionNodes
GET /{aiConversationId}/messages/{messageId}/contextComposition   DEBUG
GET /{aiConversationId}/messages/{messageId}/sentPayload          DEBUG
GET /{aiConversationId}/toolCalls/{messageId}/result              DEBUG
GET /{aiConversationId}/messages/{messageId}/text
GET /{aiConversationId}/stepConfirmations/{stepConfirmationId}       a stored step, with who answered it
GET /{aiConversationId}/activity                                    lines and jobs empty at RESULT
GET /{aiConversationId}/realtimeToken                               404 unless the host grants it
```

The last three serve the read-only transcript of the tab "Conversation" (the chat's renderer, no write reachable) and
its live view: `getInspectedAgentConversationStepConfirmation()` reads a step of that conversation only
(`AgentStepConfirmationsService::findStepOfConversation()`: nothing claimed, expired or run; `answeredByName` from
`findInspectAccountLabels()`, hidden characters as code points); `getInspectedAgentConversationActivity()` answers like
the owner's activity read but never narrates and follows the reader's level (RESULT: no lines, no background jobs, as
`backgroundJobs`); `getInspectedAgentConversationRealtimeToken()` hands out the host's grant of the change signal
(`buildInspectRealtimeTokenResponse()`). Each calls `throwForbiddenUnlessAgentInspectAllowed()` first. The host's part
and the grant's limits: `ddd-module-agents-specialist` › admin-views.md, "Read-only conversation views and the live
view".

`AdminAgentConversationsDriveTrait` (a gate of its own, every action recorded):

```
POST /{aiConversationId}/drive
POST /{aiConversationId}/truncate
POST /{aiConversationId}/runSettings
POST /{aiConversationId}/toolCalls/{messageId}/replay
POST /{aiConversationId}/stop
POST /{aiConversationId}/cancel
```

The trace routes take the level and the window as query parameters named like the properties of `AgentTraceOptions`
(`detailLevel`: `RESULT`, `STEPS` or `DEBUG`, never answered above the reader's `traceViewPolicy.maxDetailLevel`;
section 3). Every trace answer, the conversation read and the inspection header carry `traceViewPolicy`. Both trace
routes also take `onlySubjectEntityClass` + `onlySubjectEntityId` (`AgentTraceOptions::$onlySubject`): only the steps
that worked on that record and the turns of the window that hold one (section 10, worked records); ignored at
RESULT, where the kept turns would tell which records the run changed.

**Background jobs.** `GET /{aiConversationId}/backgroundJobs` is
`AdminAgentConversationsInspectTrait::getInspectedAgentConversationBackgroundJobs()`; the admin screen shows the jobs in
the tab "Background jobs" of the conversation detail (`BackgroundJobsPanel`, `useBackgroundJobsQuery`,
`web/README.md`). In the trace a job appears at the step of the call that started it (`AgentTraceStep::$backgroundJob`,
levels STEPS and DEBUG, one read per trace window through `AgentBackgroundJobsService::findJobsOfToolCallMessageIds()`
under the reader's rights), its notification as a signal step, and the result row of a detached `tool.call` as a step
with `$resultOfBackgroundJobId` (not listed as a call of the model step before it). The owner's stop of one job is a
route of its own (`AgentConversationBackgroundJobsTrait`, `POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop`).

Stop and cancel differ: a stop ends the running turn and leaves the conversation open, a cancel closes it
(`ddd-module-agents-loop-specialist` › references/run-claims-release-and-recovery.md, section 9).

## 10. File changes and worked records

A tool that changes a file records an `AIConversationFileChange` (path, kind, lines added and removed, a diff in the
object store). The trace reads the changes of the window's tool-call rows in one query and puts them on the step of
their call as `AgentTraceFileChange`; the turn sums them up (`$fileCount`, `$linesAdded`, `$linesRemoved`). The diff of
one change is its own read. How a tool records a change: [debugging-a-turn.md](debugging-a-turn.md), section "File
changes of a tool call".

**Record changes.** While a WRITE or DELETE tool runs, `AgentToolCallExecutionService` installs
`AgentToolCallRecordChangeCapture` (an SQL logger on the default connection, chained after any other logger, removed
in `finally`). For every INSERT / UPDATE / DELETE of one row by id it reads the stored row right before the statement
(`SELECT <written columns> … WHERE id = ?`, same connection and transaction) and keeps the fields that change:
`ToolCall::$recordChanges` (`ToolCallRecordChanges` → `ToolCallRecordChange` per record: operation CREATED / CHANGED /
DELETED, table, id → `ToolCallFieldChange` per field: name, before, after, `isCut`). It lives in the message's
`toolCall` JSON column (no own column) and reaches the trace as `AgentTraceStep::$recordChanges` at both levels; the
web package renders it as a `ChangeSetCard` per record under the call in `ChangedRecordsList`. Caps: 10 records, 12
fields per record, 160 characters per value; a column named like a credential keeps 4 characters, any other value
runs through `RequestSnapshot::shortenSecretsInText()`. Left out: bulk writes without an id, SQL-expression values,
the change-history columns, the agent's own tables (`BOOKKEEPING_MODEL_CLASSES`, collected at construction by the
protected `collectBookkeepingTableNames()`; a model class that does not exist, a dependency installed without its
generated models, is skipped and its table captured like any other, the tool call is never refused) and the host's
tables written alongside every call (`config/app/AI/toolCallRecordChanges.php`, `bookkeepingTables`, e.g. an audit
log of the calls). A call held for the owner's approval writes nothing and carries none; a call stored before the capture shows
its row only.

**Worked records.** After every WRITE or DELETE call the loop binds the records the call worked on
(`AIConversationWorkedSubjectsService::recordWorkedSubjectsOfToolCall()`; which tools declare what: `ddd-module-agents-tools-specialist`
› references/worked-records.md): one row per conversation and record in `AIConversationWorkedSubjects`
(`AIConversationWorkedSubject`: `rootConversationId`, `writeCallCount`, `heldCallCount`, first and last call id,
created/updated = first and last touch), and the stamp `ToolCall::$workedSubjects` (an `AIConversationSubjects` set),
which the trace copies to `AgentTraceStep::$workedSubjects`. Reads: `findWorkedSubjectsOfConversation()` (a run with its
sub-agents; the rows follow the conversation the caller read), `findWorkOnSubject()` (the runs on one record: the
reader's own, every account's only where `AgentAccountRightsService::isAccountReaderOfWorkOnSubject()` says so, default
no), `describeWorkedSubjects()` (`AIConversationWorkedSubjectEntries` with the describer's name and link; records the
reader cannot read are left out), `findWorkedSubjectsOfRun()` for a worker, `findAllWorkedSubjectsOfRun()` (every page) for a derivation over a whole run.
Reads come in keyset pages of at most 500 rows. The routes `GET /{aiConversationId}/workedSubjects` (chat and inspect;
query `afterId`, `limit`) answer the entries and `nextAfterId` (null on the last page), empty at RESULT. `GET …/listConversationsOfSubject?…&includeWorkedOn=1` (`AgentConversationSubjectsTrait`) lists the runs that worked
on a record beside those about it. The table is additive DDL (schema diff, then regenerate the models); a host without
it keeps working: nothing is bound, the reads answer empty (`isWorkedSubjectTableAvailable()`; the installation check
reports the missing table as a WARNING). The rows go with their conversation (foreign key, cascade).

## 10a. Outcomes, round summary and the workspace view

**The outcome of a call** (`ToolCallOutcome`, folder `Messages/Outcomes`) is data beside the call's text: action key,
target (`ToolCallOutcomeTarget`), status, counts, issues, notes, order facts, attempt key, phases, file references
(at most `ToolCallOutcome::MAX_FILE_REFERENCES`, the rest counted). Keys only; shown texts go through
`ToolCallOutcomeText::shorten()` (secrets shortened) and addresses through `ToolCallOutcomeText::shortenAddress()`
(host and path). A tool reports it through its result DTO (`MCPToolResponseOutcomeProvider`) or
`AgentToolCallProvenance::reportOutcome()`; a long tool reports phases with `startPhase()` / `endPhase()`, held live by
`AgentToolCallLivePhasesService` while the call runs (`findLivePhases()` answers `ToolCallLivePhases`, one
`ToolCallLivePhase` per running call, `findPhaseOfCall()`). It is stored on `ToolCall::$outcome` and reaches the step
(`AgentTraceStep::$outcome`).

**The round summary** (`AgentTurnSummaryService::applySummary()`) fills `AgentTurnTrace::$summary`: numbers the
attempts of one attempt key (`AgentTraceStep::$attemptNumber`, groups of two or more), counts files and runs and
derives the notable issues (`AgentTraceNotableIssue`: attempts without success once the round ended, a call over the
detach window, a failed step outside a group, files the drive did not release). `AgentTraceChatFactsService` adds the
chat origin of each turn (`AgentTraceChatOrigins`, one `AgentTraceChatOrigin` per round, `findOfTurnNumber()`) and `AgentTraceMessage::$chatDelivery` of each answer; the permalink only for a member of the
channel (`isReaderMemberOfChannel()`, the one switch). The file-state rule asks the tagged
`AgentConversationFileStatesProvider` once per trace (`AgentConversationFileStatesService`; switch
`AI.conversationFiles.scanStateForEveryReader`, default true: a file outside the reader's drive rights gets ONLY its
scan state through the provider's state-only read, the service strips node, space and reason, so preview and download
stay bound to the reader's own drive rights; false: no state outside them). For such a file the server also removes
node, space, versions and diff preview from the step (`AgentTraceFileChange::removeDriveFactsBeyondReaderRights()`,
`ToolCallOutcomeFileReference::removeDriveFactsBeyondReaderRights()`); the workspace page does the same. Each tool
step also carries `AgentTraceStep::$pendingScanFileCount` (the step's scan chip).

**The workspace view** (`AgentConversationWorkspaceService`): `findConversationFiles()` lists one file per
`AIConversationFileChange` (downloads included: change type `DOWNLOADED`, `sourceUrl`, `agentBackgroundJobId`,
`fileRole`) plus each file only an outcome names, with round (`AgentConversationTraceService::buildRounds()`), step,
folder, state for the reader, shown (a widget block names path or node) and posted (a `chat.posted` outcome carries
it); filters in `AgentInspectConversationFilesQuery`; the files the calls did not store in
`AgentInspectMissingFiles`; `stepOutcomes` carries the outcome of each step of the page's files without its file
list (the group heads). `findRuns()` answers an `AgentInspectRunsPage`: every run of a `MCPToolRunsAsBackgroundJob`
tool, detached (`AgentInspectRun::KIND_JOB`) or ended in its step (`KIND_IN_STEP`), and the counts per round. `applyLiveStripFacts()` adds to
`AgentReaderActivity` the live phases, the turn's step count and start, the files waiting for the scan and the task
plan's progress. Routes: `GET …/{id}/workspaceFiles` and `GET …/{id}/runs` of the inspect trait; both answer empty
for a RESULT-only reader.

**Downloads stored outside the call** (a job's slice, a browser sink) are recorded through the tagged
`AgentConversationFilesRecorder` (`AgentConversationFilesRecorderService`, first recorder wins, fail-open) or
`AIConversationFileChangesService::recordFileChangesOfOrigin()` with an `AgentConversationFileOrigin`.

**Code before schema.** The download columns of `AIConversationFileChanges` (`sourceUrl`, `agentBackgroundJobId`,
`fileRole`, one index) arrive by an additive DDL the host runs through its schema diff. Until then
`AIConversationFileChangeSchemaService` (an `AgentConnectionAddedColumnsSchemaService`) reports them missing: the
repositories (`DBAIConversationFileChange` with `AgentConnectionAddedColumnsRepoTrait`, the set with
`AgentConnectionAddedColumnsRepoSetTrait`) select only the stored columns, so every reader (trace, sandbox chronicle,
file-changes route, live strip, workspace files, runs) gets the rows with the three fields null instead of a 500, and
the writer leaves them out (`AIConversationFileChangesService::findDownloadColumnsOfRows()`): a download is recorded
without its address, job and role. A missing verdict is probed again after a minute, a complete one is cached.

## 11. For the package maintainer

- **Only additions.** A field of a step, a turn or the trace keeps its name and meaning; clients read every field as
  optional (the serializer leaves null out).
- **No query per step and none per listed row.** A new fact comes from the reads the build already makes, or from one
  set-based read for the window or the page.
- **A new step kind** gets a constant in `AgentTraceStep::KINDS`, a stable id form in section 6, a test in
  `tests/Domain/AI/Services/Conversations/Trace/` and, when it shows arguments or output, a place in
  `DEBUG_ONLY_KINDS` or a DEBUG guard on those fields.
- **The same step in every window.** State that is carried from turn to turn (the loaded set of the model call before)
  is carried through the turns before the window as well; a test reads one turn in all three modes and compares the
  step ids.
- **A statement of the inspect list** is built by a method that returns an `AgentInspectSqlStatement`, binds every
  value and runs on both database engines; its test asserts the SQL without a database.

## Full class names

`DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService` ·
`DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService` ·
`DDD\Domain\AI\Services\Conversations\Trace\AgentTraceStepEnricher` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy` ·
`DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceMessage` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectFilters` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectScope` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversation` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectDelegationTree` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindow` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSqlStatement` ·
`DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange` ·
`DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangeSchemaService` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRunsPage` ·
`DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatOrigins` ·
`DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallLivePhases` ·
`DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationTraceTrait` ·
`DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait` ·
`DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsDriveTrait`
