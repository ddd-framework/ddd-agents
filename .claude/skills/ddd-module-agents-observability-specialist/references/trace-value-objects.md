# Value objects of the turn trace and the inspection

**Reader:** host developer and package maintainer

Contents: who builds them · the trace of a turn · steps and loads · sub-agents and delegation · the inspection ·
record changes and file changes · the text diff

The answers of the chat's trace routes and of the admin inspection are value objects of
`DDD\Domain\AI\Entities\Conversations\Trace` unless a row names another namespace. A screen reads them; a host builds
only the labels of `AgentInspectLabels` and its enricher's step facts. Marked DEBUG: the object (or its payload) is only built at the DEBUG detail level.

## Who builds them

| Service (`DDD\Domain\AI\Services\Conversations\Trace\`) | Builds |
|---|---|
| `AgentConversationTraceService` | the turn trace of a conversation: turns, steps, messages, loads, sub-agents |
| `AgentConversationInspectService` | the inspection: header, list page, metrics, segments, sandbox chronicle, context composition, sent payload |
| `AgentToolCallReplayService` | `AgentToolCallReplay`: a stored read-only tool call run once more, beside what it answered then; nothing stored |
| `AgentTraceStepEnricher` (port, tagged per tool package) | `AgentTraceTerminal` and other step facts a tool's own package knows |

## The trace of a turn

| Class | What |
|---|---|
| `AgentTraceTurnMessageGroups` | the messages of a conversation cut into turns, oldest first; a turn's position in this set (from 0) is its position among all turns |
| `AgentTraceTurnWindow` | the window of a trace read in the list of turns: first and last position, both null when empty |
| `AgentTraceTurnBuild` | one turn built as a trace plus the loaded sets the next turn starts from (never serialised) |
| `AgentTraceTurnEventGroup` / `AgentTraceTurnEventGroups` | the turn events of one turn, oldest first / of a window by turn position |
| `AgentTraceMessages` | the messages of a turn as the trace carries them, in order |
| `AgentTraceShownText` | a stored text as the trace shows it (`AgentTraceMessage::buildShownText()`) |
| `AgentTraceActivityLine` / `AgentTraceActivityLines` | the narrated line of a tool-call message (from an `activityLine` turn event), one per tool-call message |
| `AgentTraceQueuedOwnerMessageFact` / `AgentTraceQueuedOwnerMessageFacts` | an owner message that arrived while a turn ran: the turn it arrived in, the turn that took it up, the note that handed it to the model |
| `AgentTraceTaskPlanItem` / `AgentTraceTaskPlanItems` | the task plan after a TASK_PLAN step, in plan order (max 60): key, number, depth, title, status; at STEPS also `shownStatus` (tree-aware: a covering ancestor's verdict, blocked on the plan line, not_applicable, open, done), `statusNote` (secrets shortened), `requiresUserAction`, `retryable`, `isSeeded`, `isPreResolvedAtSeed`, `closesItself` (a leaf with a record-evidence gate), `wasClosedByPlatform`, `doneCriterion`, `customerProgressStepKey`; at DEBUG only `instruction` (the item text when it differs from the title, max 400), `skillNames`, `declarations`, `evidenceMessageIndex`, `platformResolvedAtMessageIndex` (`fromItemAddress($address, $title, $isDebug)`). Items carry no times: the web reads them from the plan updates |
| `AgentTraceTaskPlanItemDeclaration` / `AgentTraceTaskPlanItemDeclarations` | DEBUG: an item's seeded declarations as name, kind, value (max 300); the fields shown elsewhere (`ownerFacingTitle`, `doneCriterion`, `customerProgressStepKey`, `skillNames`) and unset ones are left out |
| `AgentTraceTaskPlanRejection` / `AgentTraceTaskPlanRejections` | DEBUG, on a TASK_PLAN step (`AgentTraceStep::$taskPlanRejections`): the lines a refused plan call told the agent, read back from the result text (`TaskPlanUpdateRejections::readLinesOfRenderedBlock`), each with the first quoted item key it names. RESULT empties all steps, so no plan there |
| `AgentTraceWidget` / `AgentTraceWidgets` | a widget a text shows: type and who wrote it (tool, platform, model); payload at DEBUG only |
| `AgentTraceCompaction` / `AgentTraceCompactions` | a compaction node: level, rows covered, size before and after, the model that wrote it; summary text at DEBUG only |
| `AgentTraceFileChanges` | the recorded file changes, oldest first |
| `AgentTraceEntityReference` / `AgentTraceEntityReferences` | a record a tool call names by id in its arguments (argument name plus one id), read from the arguments alone; the application maps argument names to its screens (`AgentTraceStep::$entityReferences`) |
| `AgentTraceCappedJson` | a stored value as capped JSON (`AgentTraceDecision::encodeCapped()`): text and whether it was cut |

## Steps and loads

| Class | What |
|---|---|
| `AgentTraceSteps` | the steps of a turn or of a window of turns, in order |
| `AgentTraceModelCall` | DEBUG: the facts of one model call, from the row with its usage and request snapshot |
| `AgentTraceModelCallStepBuild` | the step of a model call with the loaded set the next call is compared with (never serialised) |
| `AgentTraceDecision` | DEBUG: one decision of a turn: the site, who decided (decision model, rule, default after a call without an answer), the outcome in one line, what was sent and answered |
| `AgentTraceDecisionEventMatch` / `AgentTraceDecisionEventMatches` | a decision event paired with its record in the decision log, by event position |
| `AgentTraceDecisionRecordMatch` | the decision events of a turn paired with the records: the record of each event, and the records without an event |
| `AgentTraceSkillLoad` | what one step loaded: the cause, how many skills, at DEBUG each skill with weight and tools; told from the step row's loaded set against the row before |
| `AgentTraceSkillLoadEntry` / `AgentTraceSkillLoadEntries` | DEBUG: one skill (or single tool) of a load: loaded or not, cause, weight; in the order asked for |
| `AgentTraceLoadedSkill` / `AgentTraceLoadedSkills` | DEBUG: a skill loaded at a model call with its context cost and tools (`AgentTraceStep::$loadedSkills`) |
| `AgentTraceLoadedSkillTool` / `AgentTraceLoadedSkillTools` | DEBUG: a tool loaded at a model call, below the skill that brought it |
| `AgentTraceToolCatalogEntry` | what the tool catalog says about a tool: its MCP package and the skills that bring it (both null for an unknown name) |
| `AgentTraceTerminal` | a shell command of a tool call as a terminal block (command, where it ran, how it ended), set by the tool's own package through `AgentTraceStepEnricher` |
| `AgentMessageContextComposition` | what the model call that produced a message was made of: segments of the system content, tool schemas and message rows with label and tokens, and the compaction threshold |
| `AgentMessageSentPayload` | the payload of that model call: the stored one, else rebuilt from the stored rows and today's prompt (credentials shortened either way) |
| `AgentToolCallReplay` | the outcome of replaying a stored read-only tool call: the answer now beside the answer then |

## Sub-agents and delegation

| Class | What |
|---|---|
| `AgentTraceSubAgent` / `AgentTraceSubAgents` | a sub-agent a turn started: who, task, conversation, runs; at DEBUG model, cost, tokens; in `delegate` call order. Its steps are the trace of its own conversation |
| `AgentTraceSubAgentRun` / `AgentTraceSubAgentRuns` | one run: state, times (usable as a lane on a time axis), how it ended, cost, the tokens stamped on the run; oldest first |
| `AgentTraceStoredResultReading` | a stored answer of a run in readable form (`AgentTraceSubAgentRun::readResultOfStoredText()`) |
| `AgentTraceBackgroundJob` | the background job a tool call started (`AgentTraceStep::$backgroundJob`), at STEPS and DEBUG: id, kind, label, state, live status, start, end, deadline, due time, check count, last check, report kind and time; never the provider's reference, the workspace or the outcome. Its end is the signal step of its notification; the platform's result row of a detached `tool.call` is a step of its own with `AgentTraceStep::$resultOfBackgroundJobId` (not listed under the model step before it). Not to be confused with `AgentTraceStep::$backgroundJobKey`, the step of a background operation |
| `DelegationSubAgentRunTokens` | (`…\Messages\Delegation\`) the tokens of model-call rows added up, of a child conversation or of one run (`DelegationSubAgentRecord::buildTokensOfCurrentRun()`): sums of `inputTokens`, `outputTokens` and the cached input |

## The inspection

| Class | What |
|---|---|
| `AgentInspectedConversations` | one page of the list of inspected conversations, last activity first |
| `AgentInspectSegmentCount` / `AgentInspectSegmentCounts` | how many conversations each segment of the list holds under the other filters, in the order of `AgentInspectFilters::SEGMENTS` |
| `AgentInspectMetric` / `AgentInspectMetrics` | the metrics strip above the list: each figure for the period and the period of equal length before, over the selected root conversations with their trees |
| `AgentInspectLabel` / `AgentInspectLabels` | the application's label of an account or agent space (name, what it belongs to); the package knows ids only, the application's controller supplies the labels |
| `AgentInspectConversationHeader` | the header of one inspected conversation: who and what, model and run settings, tree cost, run progress, task plan, context fill |
| `AgentInspectDelegationBatch` / `AgentInspectDelegationBatches` | a delegation batch (the deadline row of a sub-agent's run, or a fork-join batch); its times bound the parent's waiting window; oldest first |
| `AgentInspectWaitingWindows` | the windows in which a conversation waited for sub-agents, oldest first |
| `AgentInspectSandboxChronicle` | the sandbox view from what is stored: shell commands and file changes in time order, touched files by mount with their history (live session events are not part of it) |
| `AgentInspectSandboxChronicleEntry` / `AgentInspectSandboxChronicleEntries` | one command or file change of the chronicle, oldest first |
| `AgentInspectTouchedMount` / `AgentInspectTouchedMounts` | the files a conversation touched in one mount (own drive, shared drive, external drive, scratch area) |
| `AgentInspectTouchedFile` / `AgentInspectTouchedFiles` | one touched file with the history of its changes, by path |

## Record changes and file changes

| Class | What |
|---|---|
| `ToolCallFieldChanges` | (`…\Conversations\Messages\`) the fields one tool call changed on one record (`ToolCallRecordChange::$fieldChanges`), in statement order |
| `ToolCallShortenedValue` | one side of a field change as stored (`ToolCallFieldChange::shortenValue()`): kept text and whether it was cut |
| `AgentToolCallWriteStatement` | (`DDD\Domain\AI\Repo\DB\Conversations\RecordChanges`) one write statement of a tool call as the record-change capture `AgentToolCallRecordChangeCapture` reads it: the statement audit's parser (`DatabaseWriteStatement`) without the normalisation of a recorded-run comparison, so values stay exact |
| `AIConversationFileChangeDrafts` | (`…\Conversations\FileChanges\`) the file changes one tool call hands over, in recording order (`AIConversationFileChangesService::recordFileChanges()`) |
| `AIConversationFileChangeSettings` | the settings of the recording (`AI.fileChanges`): diff limits, where a long diff is kept, what one call may spend on reading the sides; a missing or malformed key keeps its default |

## The text diff

`DDD\Domain\AI\Services\Files\AgentTextDiffService::buildDiff()` builds the line diff a file change shows; its value
objects live in `DDD\Domain\AI\Entities\Files`:

| Class | What |
|---|---|
| `AgentTextDiff` | the unified diff with its counts, or the reason there is none (one side is no text, one side is above the limits) |
| `AgentTextLines` | the lines of one text without line ends, and whether the last line had none |
| `AgentTextLineIds` | a number per line of both texts, equal lines share one (an unterminated last line gets its own), so the diff compares integers |
| `AgentTextChangedLines` | the lines the shortest edit removes and adds, by index, and whether the search finished within its limits (otherwise the middle is one block) |
| `AgentTextChangeBlock` / `AgentTextChangeBlocks` | one run of removed and added lines: start in old and new text, lines on each side; in text order |
| `AgentTextDiffHunk` / `AgentTextDiffHunks` | the change blocks close enough to share context lines, in text order |
