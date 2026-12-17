# The turn trace in the browser: exports of `./chat`, `./contract` and `./client`

**Reader:** host developer

Every export the npm side ships for the turn trace (the rows under a turn-starting message, the panes beside the chat,
an analysis view), with what a host does with it. How the server builds the trace and its routes:
[turn-trace-and-inspect](turn-trace-and-inspect.md); how the chat mounts it (`TurnTrace` slot, view modes, host
bindings): `web/README.md` › "The trace of a turn in the chat". Every export here is part of the package's public API
(`web/public-api.json`); a `…Props` type is the props of the component of the same name and is not listed again.

Contents: 1. Three layers · 2. Mounting and reading (`./chat`) · 3. Blocks (`./chat`) · 4. Block data (`./chat`) ·
5. Collectors and focus (`./chat`) · 6. Labels and formatting (`./chat`) · 7. Diffs (`./chat`) · 8. The contract
(`./contract`) · 9. Wire shapes and mappers (`./client`) · 10. Host extension points and the slim entry (`./trace`)

## 1. Three layers

| Layer | Entry | Shapes | Who fills it |
|---|---|---|---|
| Wire | `./client` | `Wire…` (the server's value objects as the HTTP binding reads them; every field optional) | the server's trace routes |
| Contract | `./contract` | `Conversation…` (what the conversation client port returns: `getTurnTraces`, `getFileChangeDiff`, `stopTurn`, `getMessageContextComposition`) | the HTTP client, through the mappers of `./client`; an adapter of its own maps its answers the same way |
| Blocks | `./chat` | `Trace…` (what the presentational blocks render: the contract's shapes with every field optional that a block can do without, so a contract value is a valid block value) | the ready-made `ConversationTurnTrace`, or a host that maps a list of its own |

The level of a read is the contract's `ConversationTraceLevel` (`RESULT`, `STEPS` or `DEBUG`); fields marked "debug
level" are null or absent at `STEPS`, and a `RESULT` read carries the answers without steps. Which levels a reader may
see comes with every read as `ConversationTraceViewPolicy` (section 2, "Who sees which view mode").

## 2. Mounting and reading (`./chat`)

| Export | Kind | What |
|---|---|---|
| `ConversationTurnTraceClient` | type | the part of the conversation client the turn trace uses: the trace read, the stop, the stored diffs |
| `ConversationTurnTracePlan` | interface | a task plan whose items the host knows (the conversation's working state), shown while the turn runs |
| `useConversationTurnTrace()` | hook | the trace of the turn one message started, through the conversation's shared loader: every turn on screen shares its reads, a live turn is followed until it ends, a change of the conversation reads again |
| `UseConversationTurnTraceOptions` | interface | `client`, `conversationId`, `turnMessageId` (null reads nothing), `level`, `isLive` (followed while true), `pollIntervalMs`, `conversationRevision` |
| `ConversationTurnTraceRead` | interface | the hook's answer: `turn` (null while unread, for a message that started none, after a failed read), the loader's `state`, `refresh()` |
| `UseConversationTracesOptions` | interface | options of `useConversationTraces` (a pane beside the chat): `client`, `conversationId` (null reads nothing), `level`, `followsWhileLive` (a sub-agent's trace no chat follows; default false), `pollIntervalMs`, `conversationRevision` |
| `useConversationTraceRevision()` | hook | where the conversation of the surrounding chat stands (the given value, else the message count and newest message id of the chat's store; null outside a chat): what the loader compares to read again after a change |
| `ConversationTraceClient` | type | the part of the conversation client the loader reads through |
| `ConversationTraceLoaderOptions` | interface | `level` (default `STEPS`; the server answers at most the level the reader may read), `pageSize` (default 20, the server's default window) |
| `ConversationTraceState` | interface | what the loader holds of a conversation at one moment (the turns read so far, oldest first, without gaps); a new object after every change |
| `releaseConversationTraceLoaders()` | function | drops the loaders of a client (a test, a sign-out): their timers stop, the next read starts over |
| `findTurnsInFlight()` | function | from the loaded messages: the turn in flight and the owner's messages queued behind it (the activity read's `namedTurnMessageId`, else the oldest candidate after the agent's newest answer) |
| `TurnsInFlight` | interface | its answer: `liveTurnMessageId` (null when none runs or it is not known yet), `queuedMessages` (sent while the turn ran, read after the current step) |
| `isTurnInitiatorMessage()` | function | whether a message can start a turn: the owner's own message or a signal that owes work (a widget click, a nudge); tool-result reports, bookkeeping rows (ERROR, CHECKPOINT) and signals that owe no work never do |

Who sees which view mode (the server's `AgentTraceViewPolicy`, decided by the host's `AgentTraceViewPolicyService`):

| Export | Kind | What |
|---|---|---|
| `TraceViewModeSwitch` | component | the Short / Normal / Verbose switch; `allowedViewModes` (one mode or none: no switch), `isVerboseAllowed` deprecated, only the fallback without `allowedViewModes` |
| `TraceViewModeMenu` | component | the same choice as a round icon button with a menu, for a narrow bar; `viewModes`, `icon` (widgets skill, chat-window-parts.md) |
| `resolveAllowedTraceViewModes()` | function | the modes on offer: the policy's when the read carries one, else Short and Normal (and Verbose with `isVerboseAllowed`) |
| `traceViewModesOfPolicy()` | function | the modes a policy allows, Short first: every mode up to its `maxDetailLevel` |
| `defaultTraceViewModeOfPolicy()` | function | the mode a reader starts in when they chose none: the policy's `defaultDetailLevel` |
| `clampTraceViewMode()` | function | the mode shown: the chosen one while it is allowed, else the most detailed allowed one below it |
| `TRACE_VIEW_MODE_OF_LEVEL` / `traceLevelOfViewMode()` | constant / function | RESULT ↔ `summary`, STEPS ↔ `normal`, DEBUG ↔ `verbose`, in both directions |

## 3. Blocks (`./chat`)

Presentational components; each takes its data as props (section 4) and renders nothing it is not given.

| Export | What it renders |
|---|---|
| `ToolStepGroup` | the steps of one turn as a fold, head "7 steps · 16.8 s" (the length only from 30 s, `MIN_SHOWN_TURN_DURATION_MS`; the Short chip of `ConversationTurnTrace` too; verbose always); how much it shows follows the view mode (`summary` the result only, `normal` the narrated steps folded, `verbose` every step opened with tool names, thinking and the turn's figures) |
| `TraceStepRow` | one step as its row: the narrated line (normal) or the tool name with its object (verbose), the chips of the records it names, duration and changed lines; every row opens (terminal and file edits, plain facts, in verbose the details) |
| `ToolStepRow` | the calm line itself (icon, verb or narrated line, the object in monospace, chips, figures); with children a disclosure (`aria-expanded`, click, Enter or Space) |
| `ToolStepDetail` | the open step in the verbose view: arguments (indented JSON) and result side by side (stacked when narrow), each with size, a shortened mark and copy; below, the skills the call loaded and the facts of the model call |
| `TraceCodePanel` | one monospaced text of a step (arguments, result, payload) with title, size, shortened mark and copy button |
| `StepFactsLine` | the plain facts of a step for a reader who is no debugger (what it used, what that does to data, where it stands, start and duration); the open row in the normal view |
| `TurnNotableLine` / `describeTurnNotableIssue()` / `mergeTurnNotableIssues()` / `NOTABLE_ISSUE_TEXT_CONTEXT` | the quiet line of a round's notable issues under its turn in the chat (`issues` = `turn.summary.notableIssues`; nothing without any; `locale` picks the plural form) / one issue in words ("3 attempts for Logo without a result", "A step held the round for 3:31 min"), asked with the analysis view's keys (the ICU plural `{count, plural, one {# step failed} other {# steps failed}}` …) in the context `agent-notable-issue`, so one translation serves the chat and the inspector / the issues as the line shows them: an issue listed twice once, every failed step in one count of distinct steps ("2 steps failed") / the context of those texts |
| `CompactionDetail` / `describeTraceCompaction()` | a compaction opened (messages folded, tokens before and after, the summary) / in one line "42 messages · 18.2K → 1.2K tokens" |
| `DecisionDetail` | a decision of the loop opened: its outcome in one line, who decided and how sure, why the loop went on without an answer, and what was sent and answered as JSON |
| `SignalDetail` | a signal opened: where it came from and the note the platform wrote into the conversation |
| `SkillLoadDetail` | a skill load opened: why (the model asked, a preload without a call, another tool's call), the names asked for, each skill with its tokens, tools and cause, and what was not loaded and why |
| `TaskPlanStepDetail` / `buildTaskPlanItems()` | the task plan after a step as a checklist / the items of a `TASK_PLAN` step as checklist items (done or open) |
| `WidgetDetail` | a widget opened: type, who emitted it, title, summary and its payload as JSON |
| `ThinkingBlock` | the model's thinking as one quiet collapsed row "Thought · 4.0 s · 1.2K tokens"; it opens the provider's summary when there is one, never the reasoning itself |
| `TerminalBlock` | a shell command as a terminal: `$` command with working directory, duration and exit chip (green for 0), the output monospaced, the error output coloured, "Show n more lines" past `maxLines` |
| `LoadedSkillsDisclosure` | the skills loaded at a call: "5 skills · 3.4K tokens" opening each skill with its token weight and a new/always-loaded mark, and each skill its tools with their call counts |
| `ContextRing` | how full the model's context window is, as a ring with its percentage ("Context 71 % full" for assistive technology), amber from 80 %, red from 95 %, a button with a click handler |
| `SubAgentStepGroup` / `SubAgentStepRow` / `SubAgentWaiting` | the sub-agents of a delegation: head "3 sub-agents · 2 done · 1 running" folding one row per sub-agent (`describeSubAgentCounts()` writes the head) and a waiting row (`SubAgentWaiting`: the parent waits); one row opens to task, result, skills, tokens, the link to its conversation and its trace when the host renders one |
| `BackgroundTasksList` | what runs beside the turn (sub-agents, schedules, background shell commands, calls), one row each with state, a running clock or duration and a type badge; rows are `BackgroundTask` (`key`, `type`, `title` as data, `detail`, `state`, `startedAt`, …), `BackgroundTaskType` `subAgent` / `schedule` / `command` / `call` |
| `BackgroundJobFacts` / `describeBackgroundJobState()` | the background job a tool call started, as pills in the facts of its step (`StepFactsLine`): its number, its state (the hint while it waits for the host), its checks and its deadline / a job state (`RUNNING` … `LOST`) in the reader's language (context `background-job-state`) |
| `RunningBackgroundJobLines` / `RunningBackgroundJobsContext` / `useRunningBackgroundJobs()` / `RunningBackgroundJobsContextValue` | one status line per job whose end is not reported yet (spinner, label — never the job's number, which stays in `data-background-job-id` —, its clock or "rings in …" for a wake-up, the hint while it waits for the host, a Stop for that job alone, accessible name "Stop the background job %name%") / the context the chat controller provides (`conversationId`, `anchorTurnMessageId`: the turn the lines stand under, `backgroundJobs`, optional `stopBackgroundJob`, `refresh`), read by `ConversationTurnTrace`; without a provider no line is shown |
| `TaskPlanPane` | the conversation's task plan as it stands, for a pane: title, "6 of 9 done · step 2 of 3" over the leaves with a segment bar, then the plan as a tree — part progress "4/5" with mini segments on every container, done branches folded, the path of the running and blocked step open, the running step ringed (`data-plan-item-state` `done` / `skipped` / `blocked` / `next` / `open`), "Waits for you" on a blocked step with `requiresUserAction`. A row click opens the item's `TaskPlanDrawer`, "Plan details" the plan's; beside the tree from a 44rem wide pane (container query), in its place below. Props add `itemFirstSources`, `rejections`, `defaultDetail`; `onSelectItem` now sits in the drawer ("in the trace") |
| `TaskPlanDrawer` / `TaskPlanDetailTarget` | the detail view of the plan (`{kind: "plan"}`: goal, ring with counts, result with every step's note once finished or the top-level steps, times and origin, rejections) or of one item (`{kind: "item", key}`: state with its note — a container names the running or blocked step below —, flags, subtasks with part progress, "Done when" by subtasks / record (`closesItself`) / the agent's tick with `doneCriterion`, origin, created and last changed from the plan updates; DEBUG sections instruction, fields, rejections naming the item when sent). Navigation: back to the plan, up to the parent, previous / next in plan order, close |
| `TaskPlanMark` / `TaskPlanSegments` | the state ring of a tree node (filled to its share for an open container) / one segment per leaf |
| `buildTaskPlanTree()` / `TaskPlanTree` / `TaskPlanTreeNode` / `TaskPlanNodeState` / `readShownStatus()` / `readDefaultExpandedKeys()` / `readVisibleNodes()` / `readNeighbours()` | the plan items as a tree (parent by depth; `shownStatus` wins, else a container derives from its children and covers its open children when blocked or skipped; the first open leaf and its open ancestors run; leaf counts, current top-level position) and the folding / navigation helpers |
| `TaskPlanRow` | the plan as a checklist under a turn, head "Plan · 2 of 5"; item states `TaskPlanItemState` `done` (quiet), `current` (ringed) or `open` |
| `QueuedMessageChip` | the mark of an owner message sent while a turn runs (the agent reads it at its next step): one quiet line under the message, or a quote of it with `text` (above a composer) |
| `FileChangesSummary` | what a turn did to files in one line, "3 commands · 4 files · +3 −1"; parts without a figure are left out, nothing when none is left |
| `EntityChip` | the chip of a record a step names: the host's label and icon, a link when the host has a route, plain otherwise |
| `TraceMountChip` | the chip naming the mount of a file (the host's label and tint, else the mount's name) |
| `TracePath` | a file path on one line that keeps the file name when too long (the folders give way first) |
| `TraceStateIcon` / `readTraceStateLabel()` | the icon of a state (spinner, check, cross, clock) named for assistive technology / the word of a state ("Running", "Done") for a label or badge |
| `TraceCopyButton` | a small copy button that says "Copied" for a moment |
| `ChangeSetChange` | one field row of `ChangeSetCard` (what a turn changed on one record: old value struck through, new one highlighted, Undo when the host can take it back): `label` in the reader's language, `before`, `after` |
| `FileEditDiffMode` | the view of a `FileEditBlock` diff: `unified` or `sideBySide` (the narrow variant shows unified only) |

## 4. Block data (`./chat`)

The shapes the blocks read (`chat/trace/trace-types.ts`), the contract's with optional fields. A host that renders a
list of its own maps onto them.

| Export | What |
|---|---|
| `TraceStep` / `TraceStepKind` | one step of a turn as its row and detail read it / its kind: `THINKING`, `MODEL_CALL`, `TOOL_CALL`, `SKILL_LOAD`, `SUB_AGENT`, `WIDGET`, `COMPACTION`, `SIGNAL`, `DECISION`, `TASK_PLAN`, … (the contract's `ConversationTraceStepKind`) |
| `TraceStepState` | where a step or task stands as its row shows it: `running`, `done`, `failed`, `waiting`, `cancelled` |
| `TraceToolEffect` | what a tool declared it does to data: `READ`, `WORKSPACE`, `WRITE`, `DELETE` |
| `TraceEntityReference` / `TraceEntityDescription` | a record a step names by id (`argumentName`, `id`) / how the host describes it for its chip (label, icon, route) |
| `TraceLinkComponent` | a link as the host's router draws it (a Next.js link, a router link); without one the blocks render a plain anchor |
| `TraceDescribeMount` / `TraceMountDescription` | names the mount of a file change (a string is a label with the default tint of its kind) / label and chip tint of a mount |
| `TraceFileChange` / `TraceFileChangeType` / `TraceFileDiffState` | one file change (path, previous path, mount, sizes, diff) / its operation (as the contract's `ConversationFileChangeType`) / what it carries as diff (`NONE`, `INLINE`, `STORED`, `BINARY`, `TOO_LARGE`, `UNAVAILABLE`) |
| `TraceTerminal` | the shell command of a call (the output at debug level) |
| `TraceModelCall` | the facts of one model call (debug level) |
| `TraceDecision` | a decision the loop took beside the model |
| `TraceCompaction` | the compaction of a `COMPACTION` step |
| `TraceSignal` | the signal of a `SIGNAL` step |
| `TraceWidget` | the widget of a `WIDGET` step |
| `TraceSkillLoad` / `TraceSkillLoadEntry` | what a step loaded / one skill (or single tool) of it |
| `TraceLoadedSkill` / `TraceLoadedSkillTool` | a skill loaded at a model call / one of its tools with its resident tokens and call count |
| `TraceSubAgent` / `TraceSubAgentRun` | the sub-agent of a `SUB_AGENT` step / one of its runs |
| `TraceBackgroundJob` | the background job a tool call started (`TraceStep.backgroundJob`): id, kind, label, state, live status, times, checks, report |
| `TraceTaskPlanStepItem` | one item of a `TASK_PLAN` step: `key`, `numberPath`, `depth`, `title`, `status`, and optionally the server's item fields (`shownStatus`, `statusNote`, `requiresUserAction`, `retryable`, `isSeeded`, `isPreResolvedAtSeed`, `closesItself`, `wasClosedByPlatform`, `doneCriterion`, `customerProgressStepKey`; DEBUG `instruction`, `skillNames`, `declarations`, `evidenceMessageIndex`, `platformResolvedAtMessageIndex`) |
| `TraceTurnTotals` | the figures of a turn (tokens, cost, model and effort; optional `modelCallCount` and `newestModelCallInputTokens`, the context of its last model call, mirrored on `ConversationTurnTraceTotals`) |

## 5. Collectors and focus (`./chat`)

| Export | What |
|---|---|
| `collectTraceChangedRecords()` / `TraceChangedRecord` | the tool calls of the turns that changed or deleted records (declared effect `WRITE` / `DELETE`), newest first; a call a gate refused never ran and is left out, a failed call or one waiting for the owner's approval stays with its state / one such call |
| `collectTraceTaskPlan()` / `TraceTaskPlanSnapshot` / `TraceTaskPlanItemSource` | the conversation's task plan after its newest plan update (null without one; counts from the server where it sends them) / that plan / the plan update that last changed an item (where the trace shows it, with its `startedAt`). The snapshot also holds `itemFirstSources` (the update an item first appeared in; reset when its title changes) and `rejections` (`TraceTaskPlanRejection`: line, item key, tool name and source of every refused plan call the DEBUG trace sends) |
| `TraceTurnFileChanges` | the file changes of one turn (what `collectTraceFileChangesByTurn` answers per turn) |
| `selectVisibleTraceSteps()` | the steps a view mode shows: all in `verbose`, the ones an owner reads in `normal`, none in `summary` |
| `focusTraceStep()` | scrolls to the row of the step that last changed a plan item and highlights it; where the view does not draw it (summary), to its turn; answers whether anything was found |
| `TRACE_STEP_ANCHOR_ATTRIBUTE` / `TRACE_TURN_ANCHOR_ATTRIBUTE` / `TRACE_HIGHLIGHT_ATTRIBUTE` | the data attribute a step row carries with the server's step id / a turn's trace with its turn number (the fallback) / set for a moment on the row a plan item pointed to |

## 6. Labels and formatting (`./chat`)

Texts in the reader's language through the chat's text store; `TraceLabelTranslate` is the translate function a caller
passes (the chat's `translateText` is the default; an admin screen passes `(text, replacements) => t(text, { replacements })`).

| Export | What |
|---|---|
| `TRACE_CONTEXT_SEGMENT_LABELS` / `describeTraceContextSegment()` | the fixed label part of every context segment type / the name of a segment type (known key, else the server's label, else the type) |
| `TRACE_DECISION_SITE_LABELS` / `describeTraceDecisionSite()` / `describeTraceDecision()` / `describeTraceDecisionStatus()` | the decision sites of the loop and the event kinds told like a decision / a site's name (known key, else `decision.siteLabel`, else the id in words; null for neither) / a decision's name / its status in words ("applied", "fallback") |
| `TRACE_SIGNAL_SOURCE_LABELS` / `TRACE_SIGNAL_TAG_LABELS` / `describeTraceSignal()` | the package's signal sources by stored value / the tags of a platform note (`[SIGNAL:<tag>]`, sent as the signal's kind) / a signal's name (tag first, else the source in words) |
| `TRACE_WAKE_CONDITION_LABELS` / `describeTraceWakeCondition()` | when a delegation wakes its conversation (`ALL`, `ANY`, `QUORUM`, `BACKGROUND`) as a whole sentence |
| `describeTraceBackgroundJob()` / `isTraceBackgroundJobLabel()` | the label of a background job (the tool's name read out of the server's "Background job: run tool …" label) / whether a label is one |
| `TraceFormat` / `createTraceFormat()` / `useTraceFormat()` | the formatters of one locale / built for a locale (undefined: the runtime's) / those of the owner's locale (`AgentsEnvironment.useOwnerSettings`) |
| `describeTraceModelName()` | a stored model name in words as the server writes `modelLabel` (provider prefix dropped, underscores as spaces) |
| `describeTraceMount()` | the label and tint of a mount (the host's description, else the name with the tint of its kind) |
| `describeTraceSkillCause()` | what loaded a skill in words (`DECISION_MODEL` and `decisionModel` both read) |
| `describeChangedFieldName()` / `describeChangedRecord()` | a stored column name in words (`validUntil` → "valid until") / a changed record without the host's words (`SupportDirectives` 41 → "Support directives 41") |
| `formatShortSha256()` / `formatTraceClock()` / `prettyPrintTraceJson()` | `9f2c…a41e` / minutes:seconds of a running clock (4:07) / JSON indented for reading (non-JSON stays) |
| `readTraceMoment()` | a server date-time as a moment: the server writes UTC without a zone, which a browser would read as local time |
| `readTraceIdInWords()` | a server id in words (`skillPreload` → "skill preload") |
| `readTraceFileChangeIcon()` / `readTraceFileChangeLetter()` / `readTraceFileChangeWord()` | the icon, the one-letter mark (A, M, D, R, + for a new folder) and the word of a file operation |
| `readTraceStepIcon()` / `readTraceStepState()` / `readTraceStateOfStatus()` / `readTraceSubAgentState()` | a step row's lead icon / where a step stands (held for consent waits, an error step failed, else its status) / a stored status as a row state (unknown reads as done) / a sub-agent's state from its newest run |
| `readTraceRunResultText()` | a sub-agent run's result as text (a background tool job's `content: [{ type: "text", text }]` answer read out) |

## 7. Diffs (`./chat`)

| Export | What |
|---|---|
| `parseUnifiedDiff()` / `UnifiedDiff` / `UnifiedDiffHunk` / `UnifiedDiffLine` | parses the unified diff of one file, pure and tolerant (headers read or skipped, CRLF stripped, the no-newline marker kept out) / `oldPath`, `newPath`, `hunks`, `linesAdded`, `linesRemoved`, `isBinary` / one hunk / one line with old and new line numbers |
| `buildSideBySideDiffRows()` / `SideBySideDiffRow` | the lines of a hunk as side-by-side rows (a removed run paired with the added run after it) / one row, a side without a line is null |
| `readContentFromUnifiedDiff()` / `ContentFromUnifiedDiffOptions` | the whole new file rebuilt from the diff of one change, or null when the diff does not hold the whole file / `changeType`, `sizeAfter` (for a file that is not new, the proof that the hunks reach its end) |

## 8. The contract (`./contract`)

The trace as the conversation client port returns it (`contract/conversation-trace.ts`); server names kept where
neutral, renamed where they carry the server's entity vocabulary (`initiatorMessageId` → `turnMessageId`,
`wasHeldForOwnerConsent` → `isHeldForConsent`, `fileChangeId` → `id`).

| Export | What |
|---|---|
| `ConversationTraceLevel` / `CONVERSATION_TRACE_LEVELS` | `RESULT` (the answers only, no steps), `STEPS` (the steps as the owner may read them) or `DEBUG` (the debug facts beside them) / the three from the least to the most |
| `ConversationTraceViewPolicy` | which levels the reader may see (`maxDetailLevel`, `defaultDetailLevel`, `isSwitchShown`): on `ConversationTurnTraces.traceViewPolicy` and on the conversation read (`AgentsConversation.traceViewPolicy`) |
| `ConversationTurnTracesOptions` / `ConversationTraceWindowMode` | which turns a read returns (without options: the newest, as many as the server's default window) / how it was asked: the newest page, a page from a turn number, or the follow-up read of a running conversation (no page) |
| `ConversationTurnTraces` | the answer of a trace read (turns and paging facts) |
| `ConversationTurnTraceTotals` | the figures of one turn (tokens, cost; model and effort at debug level) |
| `ConversationTraceMessage` | a message of a turn (the starter, or a text the assistant wrote): the stored text with widget blocks and line breaks, credentials shortened, cut when long (`isTextCut`) |
| `ConversationTraceStep` / `ConversationTraceStepKind` / `ConversationTraceStepStatus` | one step / its kind / the stored status of its call, or `ERROR` for an error row |
| `ConversationTraceToolEffect` | what a tool declared it does to data |
| `ConversationTraceRefusalReason` | why a control call was refused (`step.refusalReason`); `other` for a text the server does not know |
| `ConversationTraceEntityReference` | a record a call's arguments name by id; the host maps the argument name to a label and a route |
| `ConversationTraceRecordChange` / `ConversationTraceRecordChangeOperation` / `ConversationTraceFieldChange` | one record a call created, changed or deleted, captured at the call's own write statements / what it did / one field with the stored column name and its value before and after, as text |
| `ConversationTraceTerminal` | the shell command of a call (the output at debug level) |
| `ConversationTraceModelCall` | the facts of one model call (debug level) |
| `ConversationTraceDecision` / `ConversationTraceDecisionProbability` | a decision of the loop beside the model (a `DECISION` step; debug level) / one probability stored beside its answer |
| `ConversationTraceCompaction` | the compaction of a `COMPACTION` step (the summary at debug level) |
| `ConversationTraceSignal` | the signal of a `SIGNAL` step: a note the platform wrote into the conversation |
| `ConversationTraceWidget` | the widget of a `WIDGET` step (the payload at debug level) |
| `ConversationTraceSkillLoad` / `ConversationTraceSkillLoadEntry` | what a step loaded (a `SKILL_LOAD` step or a tool call that loaded skills; entries at debug level) / one skill or single tool |
| `ConversationTraceLoadedSkill` / `ConversationTraceLoadedSkillTool` | a skill loaded at a model call with its tools (debug level) / one tool: `name`, `residentTokens`, `usageCount` |
| `ConversationTraceSubAgent` / `ConversationTraceSubAgentRun` / `ConversationTraceSubAgentTaskKind` | the sub-agent of a `SUB_AGENT` step / one run (`runNumber`, `status`, times, `verdict`, `failureReason`, cost and tokens) / its task: a task in words, a background job (one tool, no model call), a run that exists already |
| `ConversationTraceBackgroundJob` | the job at the step of the call that started it (`AgentTraceBackgroundJob`); the step's `resultOfBackgroundJobId` marks the platform's result row of a detached call |
| `ConversationTraceTaskPlanItem` / `ConversationTraceTaskPlanItemDeclaration` / `ConversationTraceTaskPlanRejection` | one item of a task plan (with the STEPS and DEBUG fields of `AgentTraceTaskPlanItem`) / a seeded declaration of it / a line of a refused plan call (`ConversationTraceStep.taskPlanRejections`, DEBUG) |
| `ConversationFileChange` / `ConversationFileChangeType` / `ConversationFileChangeDiffState` / `ConversationFileChangeDiff` | one file a call changed (diff preview at debug level; a download also `sourceUrl`, host and path, `agentBackgroundJobId`, `fileRole`) / `ADDED`, `MODIFIED`, `DELETED`, `RENAMED`, `DIRECTORY_CREATED`, `DOWNLOADED` / what it carries as diff: `NONE`, `INLINE`, `STORED` (whole diff through `getFileChangeDiff`), `BINARY`, `TOO_LARGE`, `UNAVAILABLE` / the whole diff of a `STORED` change |
| `ConversationToolCallOutcome` / `ConversationToolCallOutcomeStatus` | what a call achieved (`ToolCallOutcome`; `step.outcome`): `actionKey`, target, status, counts, issues, notes, order facts, attempt key, phases, file references and `omittedFileReferenceCount` / `DONE`, `PARTIAL`, `NOTHING`, `FAILED`, `STOPPED` |
| `ConversationToolCallOutcomeTarget` / `ConversationToolCallOutcomeTargetKind` | what the call worked on: `label` (an address as host and path), `kind`, `reference` / `URL`, `FILE`, `FOLDER`, `RECORD`, `CHANNEL`, `MAILBOX`, `COMMAND` |
| `ConversationToolCallOutcomeCount` / `ConversationToolCallOutcomeIssue` / `ConversationToolCallOutcomeNote` / `ConversationToolCallOutcomeFact` | a counted result (`unitKey`, `value`) / an issue (`subjectKey`, `subjectLabel`, `reasonCode`, `severity`) / a note (`noteKey`, up to four parameters) / a readable argument of the order (`labelKey`, `value`) |
| `ConversationToolCallPhase` / `ConversationToolCallFileReference` | one phase of a call (`phaseKey`, start, end, `budgetSeconds`, `inForeground`, `followedByKey`) / one file the outcome names (path, mount, role, size, type; the drive node only for a reader with drive rights) |
| `ConversationTurnSummary` / `ConversationTurnOutcomeState` | the round summary of a turn (`AgentTurnSummary`; `turn.summary`): origin, outcome state, answer excerpt, duration, cost, file, run, request and step counts, attempt groups, notable issues / `ANSWERED`, `STOPPED`, `CANCELLED`, `FAILED`, `AWAITING_APPROVAL`, `RUNNING` |
| `ConversationTraceAttemptGroup` | the calls of one attempt key in a round (`attemptCount`, `hasDone`, `stepIds`, subject, last reason) |
| `ConversationTraceNotableIssue` / `ConversationTraceNotableIssueKind` | what deserves a look (on the summary and the whole trace's `notableIssues`) / `ATTEMPTS_WITHOUT_SUCCESS`, `OVER_DETACH_WINDOW`, `FILES_NOT_RELEASED`, `STEP_FAILED` |
| `ConversationTraceChatDelivery` | whether an answer reached the chat channel (`message.chatDelivery`: `POSTED` with `postedAt` and, for a member of the channel, `permalink`; `isPermalinkHidden` otherwise; or `NOT_POSTED`) |
| `ConversationLivePhase` | (`contract/conversation.ts`) the phase a running call reported, on the activity (`AgentReaderLivePhase`): call, tool, step, phase, detach window, target, start |
| `ConversationContextComposition` / `ConversationContextSegment` | what one model call was sent, by segment (debug level; the context ring's and composition bar's data) / one part (system prompt, a skill, the tool schemas, the history, …) |
| `ConversationTurnStop` | the answer of a stop of the running turn |

## 9. Wire shapes and mappers (`./client`)

`client/http/agents-http-trace-wire.ts`: the value objects the trace routes serialize (`GET …/{id}/trace`,
`GET …/{id}/messages/{messageId}/contextComposition`, `GET …/fileChanges/{fileChangeId}/diff`, `POST …/{id}/stop`), as
far as the binding reads them. Every field is optional; the mappers default each one and ignore unknown ones.

| Export | Server value object / meaning |
|---|---|
| `WireTurnTracesResponse` / `WireTurnTraces` / `WireTurnTrace` / `WireTurnTraceTotals` | the trace read (the traces, or a response DTO carrying them in a field) / `AgentTurnTraces` (an object set: turns under `elements`, paging facts beside) / `AgentTurnTrace` (totals on the turn) / totals written as an object of their own |
| `WireTraceMessage` / `WireTraceStep` | `AgentTraceMessage` / `AgentTraceStep` |
| `WireTraceEntityReference` / `WireTraceFieldChange` / `WireTraceRecordChange` / `WireTraceRecordChanges` | `AgentTraceEntityReference` / `ToolCallFieldChange` / `ToolCallRecordChange` / `ToolCallRecordChanges` (an object set with the count of the left-out records) |
| `WireTraceFileChange` / `WireTraceTerminal` / `WireTraceModelCall` / `WireTraceDecision` / `WireTraceCompaction` / `WireTraceWidget` | `AgentTraceFileChange` / `AgentTraceTerminal` / `AgentTraceModelCall` / `AgentTraceDecision` / `AgentTraceCompaction` / `AgentTraceWidget` |
| `WireTraceSkillLoad` / `WireTraceSkillLoadEntry` / `WireTraceLoadedSkill` / `WireTraceLoadedSkillTool` | `AgentTraceSkillLoad` / `AgentTraceSkillLoadEntry` / `AgentTraceLoadedSkill` / `AgentTraceLoadedSkillTool` |
| `WireTraceSubAgent` / `WireTraceSubAgentRun` / `WireTraceTaskPlanItem` / `WireTraceTaskPlanItemDeclaration` / `WireTraceTaskPlanRejection` | `AgentTraceSubAgent` / `AgentTraceSubAgentRun` / `AgentTraceTaskPlanItem` / `AgentTraceTaskPlanItemDeclaration` / `AgentTraceTaskPlanRejection` (`mapWireTraceTaskPlanRejections()`) |
| `WireTraceBackgroundJob` / `mapWireTraceBackgroundJob()` | `AgentTraceBackgroundJob` / it mapped to `ConversationTraceBackgroundJob` (null when absent) |
| `WireContextCompositionResponse` / `WireContextComposition` / `WireModelCallComposition` / `WireContextSegment` / `WireCompactionThreshold` | the composition read (`AIConversationMessageContextCompositionGetResponseDto`; `composition`, or `contextComposition` on an older application route, or a flat answer) / `ModelCallComposition` (segments of the system message, the tool schemas and the wire messages) / `AgentContextSegment` / `CompactionThresholdBreakdown` as far as the context fill reads it |
| `WireFileChangeDiffResponse` | the whole diff of a file change (`AIConversationFileChangeDiffGetResponseDto`) |
| `mapWireTraceViewPolicy()` | `AgentTraceViewPolicy` (the field `traceViewPolicy` of the trace and conversation reads) → `ConversationTraceViewPolicy`, or null when absent or unknown |
| `WireToolCallOutcome` / `WireToolCallPhase` / `mapWireToolCallOutcome()` | `ToolCallOutcome` / `ToolCallPhase` (`agents-http-wire.ts`) / the outcome mapped to `ConversationToolCallOutcome` (null when absent or without action key) |
| `WireTurnSummary` / `WireTraceAttemptGroup` / `WireTraceNotableIssue` / `mapWireTurnSummary()` / `mapWireTraceNotableIssue()` / `mapWireTraceNotableIssues()` | `AgentTurnSummary` / `AgentTraceAttemptGroup` / `AgentTraceNotableIssue` / the summary and the issues mapped to the contract (an unknown kind is left out) |
| `WireTraceChatDelivery` / `mapWireTraceChatDelivery()` | `AgentTraceChatDelivery` / mapped to `ConversationTraceChatDelivery` |
| `WireReaderLivePhase` / `mapWireReaderLivePhase()` | `AgentReaderLivePhase` of the activity read (`agents-http-wire.ts`) / mapped to `ConversationLivePhase` (`agents-http-mappers.ts`) |
| `WireTurnStopResponse` | the answer of the stop route |
| `mapWireTurnTrace()` / `mapWireTraceStep()` / `mapWireTraceMessage()` / `mapWireTraceFileChange()` / `mapWireTraceTaskPlanItems()` | one `AgentTurnTrace` as the contract's turn / one step (a kind the binding does not know maps to null and is left out; `position` keys a step without id) / a message (null for a non-object) / a file change / the plan items of a step (key from `key`, else `numberPath`, else the position; depth 0 by default) — the building blocks of `mapWireTurnTraces` for an adapter of its own |

## 10. Host extension points and the slim entry (`./trace`)

A host that renders sessions of its own (a command-line agent's run, mapped onto `TraceStep`) with the package's
blocks. How to mount them: `web/README.md` › "The trace blocks alone (`/trace`)".

| Export | Kind | What |
|---|---|---|
| `TraceStepRenderersProvider` | component | `renderers` (`TraceStepRenderer[]`: `{ match: { kind?, toolName? }, render(step, renderDefault) }`), asked in order by `ToolStepGroup` before it draws a step: the first match wins, none keeps the package's `TraceStepRow`; `renderDefault()` draws that row, so a renderer wraps or replaces it. `kind` compares `TraceStep.kind`, `toolName` the tool's name (a string exactly, a regular expression by `test`); both given, both must match. A step a renderer takes is never folded into a sub-agent group. Options beside: `showIntermediateText`, `changedFilesLabel` (an inner provider keeps the outer options it does not set) |
| `TraceStepRenderer` / `TraceStepRendererMatch` / `TraceStepRenderersOptions` | types | a renderer / its match / what the provider holds |
| `useTraceStepRenderers()` / `findTraceStepRenderer()` / `matchesTraceStep()` | hook / functions | (`./chat` only) the renderers and options in reach / the first renderer naming a step / whether a match names it |
| `ToolStepGroup` `showIntermediateText` | prop | the text a model call wrote before its tools ran (`TraceStep.assistantText`; also of a model call the view does not show) as a row of its own at its place, in `normal` and `verbose` (test id `trace-intermediate-text`, " …" for `isAssistantTextCut`); the head still counts the steps. Default the provider's option, else false: the chat shows those texts as messages, so an existing host sees no change. `ConversationTurnTrace` passes it through |
| `changedFilesLabel` | prop | of `StepFactsLine`, `TraceStepRow`, `ToolStepGroup` and `ConversationTurnTrace` (and the provider's option): the words of the chip of a step whose declared effect is `WRITE` (default the text key "changes data", context `tool-effect`); the other effects keep their words |

`./trace` exports the blocks alone: `ToolStepRow`, `ToolStepGroup`, `FileEditBlock`, `ChangedFilesPane`,
`ThinkingBlock`, `SubAgentStepGroup`, `TaskPlanPane`, `TerminalBlock`, `RunStatusLine`, `TraceStepRenderersProvider`
with their props, the block data of section 4 a host maps onto, and the theme (`followHostColorScheme`,
`AGENTS_THEME_ATTRIBUTE_NAME`, `HostColorSchemeSource`, `AGENTS_FONT_SIZE_BASE_PROPERTY`,
`AGENTS_FONT_SIZE_BASE_DEFAULT`). It registers no widget and imports no chart library: `src/entries/_trace-entry-purity.spec.ts`
walks its source imports, and `scripts/check-package.mjs` (check 12, `boundary.json` › `pureSubpaths`) walks the built
entry and its chunks by their source maps. ApexCharts loads behind a dynamic `import()` in every entry
(`loadApexChart()` of the kit's chart, as KaTeX and Mermaid); no built file imports it statically. The look is the
one stylesheet `styles.css`; its sizes derive from `--agents-font-size-base` (default 16 px, not the root's font size)
and the terminal's command line takes `--agents-terminal-command`, else `--agents-terminal-fg` (README › "Stylesheet
and theme").
