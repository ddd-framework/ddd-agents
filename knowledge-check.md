# Knowledge check 0.46.0

Version: 0.46.0
Since: v0.45.2

## Changelog entries

- **Added: what a tool call achieved, as data (`ToolCallOutcome`).** A call can report a structured outcome beside its text: an action key (`files.copied`, `chat.posted`, `web.pageSaved`), a target (URL, file, folder, record, channel, mailbox, command), a status (`DONE`, `PARTIAL`, `NOTHING`, `FAILED`, `STOPPED`), counts, issues (subject, reason code in upper snake case, severity), notes (key and up to four parameters), the readable order facts, an attempt key (`<what>@<host or record>`, `ToolCallOutcome::buildAttemptKey()`), phases with time budgets, and up to 50 file references (more are counted). Keys only, no sentences; every shown text is shortened and passed through `RequestSnapshot::shortenSecretsInText()`, an address keeps host and path only (`ToolCallOutcomeText`). A tool reports it through its result DTO (`MCPToolResponseOutcomeProvider::buildToolCallOutcome()`) or through `AgentToolCallProvenance::reportOutcome()`; phases through `startPhase()` / `endPhase()` (held live in the cache: `AgentToolCallLivePhasesService`). Stored on the call (`ToolCall::$outcome`, the existing JSON column, no DDL), carried over to a fork child and a background job's result (`adoptOutcomeOf()`). The model's text does not change. Reported by `copyFiles` (`files.copied`, via `AgentDriveFilesMcpResponseDto::reportOutcomeAs()`) and `postChatMessage` (`chat.posted`, its files with role `posted`). — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a "Outcomes, round summary and the workspace view" (the value objects, limits, `ToolCallOutcomeText::shortenAddress()`, the report paths, live phases, `ToolCall::applyOutcome()`) and `ddd-module-agents-tools-specialist` › references/results-and-their-size.md › "The outcome of a call" (the tool author's side); web: references/web-trace-exports.md sections 8 and 9 (`ConversationToolCallOutcome…`, `WireToolCallOutcome`).
- **Added: the round summary and the "notable" rules in the trace.** Every turn of a trace carries `AgentTurnTrace::$summary` (`AgentTurnSummary`: origin author, place and provider of a chat turn, outcome state, answer excerpt, duration, cost, files, runs, requests, steps, attempt groups, notable issues), the trace `AgentTurnTraces::$notableIssues` (attempts without success, a call over the detach window, files the drive did not release, a failed step), each step `outcome`, `attemptNumber` / `attemptCount`, `foregroundMs`, `detachWindowMs`, and each answer `AgentTraceMessage::$chatDelivery` (posted with time and, for a member of the channel, the permalink; or not posted). `AgentTurnSummaryService`, `AgentTraceChatFactsService`. RESULT keeps the summary without steps. — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a, paragraph "The round summary" (`AgentTurnSummary`, attempt groups, notable issues, the new step fields, `reduceToResult()`); web: web-trace-exports.md (`ConversationTurnSummary`, `ConversationTraceNotableIssue`, `TurnNotableLine`) and web/README.md › "The conversation's workspace, rounds and runs" (`RoundSummary`).
- **Added: the files of a conversation, downloads included.** `AIConversationFileChange` gets the change type `DOWNLOADED`, the source `WEB` and three nullable columns: `sourceUrl` (text, host and path), `agentBackgroundJobId` (integer, indexed), `fileRole` (up to 32 characters). A package that stores downloaded files outside the call reports them through the new tagged port `AgentConversationFilesRecorder` (`AgentConversationFileOrigin`, `AgentConversationDownloadedFiles`) or directly through `AIConversationFileChangesService::recordFileChangesOfOrigin()`; the drive's scan state of a page of files comes from the tagged port `AgentConversationFileStatesProvider` (`AgentConversationFileStates`: RELEASED, PENDING_SCAN, BLOCKED, QUARANTINED, missing (`STATE_MISSING`)), under the reader's own drive rights. One switch: `AI.conversationFiles.scanStateForEveryReader` (default true: everyone who may read the conversation sees the scan state; a file outside the reader's drive rights gets ONLY the state, by the provider's state-only read (`findFileStates(…, $withStateOutsideReaderRights)`), never node, space or reason, so no link, preview or download; false: such a file shows name and source only). The server never sends node, space, versions or diff preview of a file the reader may not see in the drive (workspace page and trace steps). — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a, paragraphs "The scan state of a file" and "Downloads" (ports, tags, states, the switch, what is stripped for a reader without drive rights); `ddd-module-agents-specialist` › references/config-map.md (row `conversationFiles.php`) and host-duties.md (optional duty "The conversation's files and runs in the inspection"); observability › debugging-a-turn.md › "File changes of a tool call" (source `WEB`, change type `DOWNLOADED`).
- **DDL (additive): `AIConversationFileChanges` gets three nullable columns and one index** (`sourceUrl`, `agentBackgroundJobId`, `fileRole`; index on `agentBackgroundJobId`). Run it through the schema diff of the entities (`DatabaseModelsControllerTrait` or the diff command), on MariaDB and PostgreSQL alike; no data migration, no backfill. **The code runs before the DDL:** `AIConversationFileChangeSchemaService` probes the three columns (cached verdict, rechecked every minute while missing); until they exist every read of the file changes (trace, sandbox chronicle, file-changes route, live strip, workspace files, runs) selects only the stored columns and leaves the three null, and every write leaves them out (`findDownloadColumnsOfRows()`), so a download is still recorded, without its address, job and role. — `ddd-module-agents-specialist` › references/tables-and-persisted-names.md (the exact MariaDB and PostgreSQL statements, schema diff, no backfill, code before schema) and `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a, paragraph "Code before schema".
- **Added: two inspect routes.** `GET …/{id}/workspaceFiles` (`AdminAgentConversationWorkspaceFilesGetRequestDto`: round, change types, states, only posted, only shown, job, step, page) answers `AgentInspectConversationFilesPage` (files with round, step, folder, state, shown and posted marks; counts per round; totals; the files the calls did not store; `stepOutcomes`, the outcome of each step of the page's files without its file list, for the group heads). `GET …/{id}/runs` answers the runs (every run of a background-job tool, detached with its job or ended in its step, `KIND_IN_STEP`) and the counts per round; the services return them as one `AgentInspectRunsPage`. Both empty for a RESULT-only reader. `AgentConversationWorkspaceService`, `AgentConversationInspectService::findConversationFiles()` / `findRuns()`, `AgentConversationTraceService::buildRounds()`. — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 9 (route list and the paragraph on `getInspectedAgentConversationWorkspaceFiles()` / `getInspectedAgentConversationRuns()` with their parameters) and section 10a "The workspace view"; `ddd-module-agents-specialist` › references/admin-views.md › trait table (the two routes); README.md › background jobs (the runs route).
- **Added: the live strip facts.** `AgentReaderActivity` gets `livePhases` (the phase each running call reported, with budget and detach window; `AgentToolCallLivePhasesService::findLivePhases()` answers `ToolCallLivePhases` by call id), `turnStartedAt`, `stepCount`, `pendingScanFileCount` and the task plan's progress (`taskPlanItemCount`, `taskPlanDoneItemCount`, `taskPlanCurrentItemTitle`). — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a, end of "The workspace view" (every new `AgentReaderActivity` field, `AgentReaderLivePhases`); admin-views.md › activity row; web: web-trace-exports.md (`ConversationLivePhase`, `WireReaderLivePhase`).
- **Added: the chat delivery in the trace.** A conversation the agent runs in a chat channel (AgentConnections, for example Slack) shows per round who asked where (`AgentTraceChatOrigins`, one `AgentTraceChatOrigin` per round) and per answer whether it reached the channel (`AgentTraceMessage::$chatDelivery`); the provider's permalink only for a member of the channel. — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › section 10a, end of "The round summary" (`AgentTraceChatFactsService::applyChatFacts()`, `AgentTraceChatDelivery`, permalink only for a channel member); web: web/README.md (`ChatDeliveryLine`, `convertChatLinkMarkup()`), web-trace-exports.md (`ConversationTraceChatDelivery`).
- **Added (web, `@mgamadeus/ddd-agents`): the conversation view of the agent's work.** The admin conversation screen gets the round summary (origin, outcome, files, runs, requests, collapsible), the notable line per round and for the conversation, the step sentences from the outcomes (action, target, counts, issues, notes, attempt `n/m`, scan chip "N in scan"), the live strip of the running round (phase, time and limit, what it waits for), the workspace tab (files by round and step with group heads, filters, state split, phone sheet) and the runs tab (timeline of the background-job runs). New i18n keys in `i18n-keys.json`; the texts say "the agent", a host names it. — web/README.md › "The conversation's workspace, rounds and runs (`/admin`, since 0.46.0)" (new in this pass: reads, screen props, every part, the words of the outcomes, the i18n contexts, rights) and the updated paragraph "Background jobs of a conversation"; web-trace-exports.md › sections 3, 8, 9.
- **Host steps.** Nothing is needed for the outcomes and the trace. For the files of downloads and their scan state: run the DDL above (the code before it is safe), register a recorder (`AgentConversationFilesRecorder`, ddd-clouddrive and ddd-agent-browser bring theirs) and a file-states provider (`AgentConversationFileStatesProvider`, ddd-clouddrive brings it), decide `AI.conversationFiles.scanStateForEveryReader` (default true), mount the admin routes above (`AdminAgentConversationsInspectTrait`) and the web screens, and translate the new web keys. — `ddd-module-agents-specialist` › references/host-duties.md › optional duties (added in this pass), tables-and-persisted-names.md, config-map.md; admin-views.md.
- **Hosts: move the companion packages with this release.** `mgamadeus/ddd-agent-sandbox` caps ddd-agents below the next minor (`conflict`), so a host on the sandbox needs its next release, which allows 0.46; `mgamadeus/ddd-clouddrive`, `mgamadeus/ddd-agent-browser` and `mgamadeus/ddd-agent-sandbox` raise their ddd-agents floor to 0.46.0 in their next releases (the recorder and the file-states provider are ports of this version). Update them together (`composer require … -W`); a host that keeps an older companion stays on 0.45.x. — this changelog entry (added in this pass); the floors and the sandbox conflict live in the companions' composer.json; release order: Core skill `ddd-module-orchestrator`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_FILE_STATE` | web/public-api.json | web/README.md |
| `AGENT_FILE_STATE_CONTEXT` | web/public-api.json | web/README.md |
| `AGENT_INSPECT_FILE_STATES` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_ACTION_TEXTS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_FACT_TEXTS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_NOTE_TEXTS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_PHASE_TEXTS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_REASON_LABELS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_STATUS` | web/public-api.json | web/README.md |
| `AGENT_OUTCOME_UNIT_TEXTS` | web/public-api.json | web/README.md |
| `AGENT_TURN_OUTCOME_STATE` | web/public-api.json | web/README.md |
| `AIConversationActivityGetResponseDto::$livePhases` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$pendingScanFileCount` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$stepCount` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$taskPlanCurrentItemTitle` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$taskPlanDoneItemCount` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$taskPlanItemCount` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationActivityGetResponseDto::$turnStartedAt` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationActivityGetResponseDto.php | left out: *ResponseDto |
| `AIConversationFileChange::$agentBackgroundJobId` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChange::$fileRole` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChange::$sourceUrl` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChange::CHANGE_DOWNLOADED` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChange::FILE_ROLE_MAX_CHARS` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChange::SOURCE_WEB` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChangeDraft::$agentBackgroundJobId` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangeDraft.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChangeDraft::$fileRole` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangeDraft.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChangeDraft::$sourceUrl` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangeDraft.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationFileChangeSchemaService` | src/Domain/AI/Services/Conversations/FileChanges/AIConversationFileChangeSchemaService.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AIConversationFileChangesService::recordFileChangesOfOrigin()` | src/Domain/AI/Services/Conversations/FileChanges/AIConversationFileChangesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AdminAgentConversationRunsGetRequestDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationRunsGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConversationRunsGetResponseDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationRunsGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConversationWorkspaceFilesGetRequestDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationWorkspaceFilesGetRequestDto.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AdminAgentConversationWorkspaceFilesGetResponseDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationWorkspaceFilesGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationRuns()` | src/Presentation/Api/Admin/Conversations/AdminAgentConversationsInspectTrait.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationWorkspaceFiles()` | src/Presentation/Api/Admin/Conversations/AdminAgentConversationsInspectTrait.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationDownloadedFile` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationDownloadedFile.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationDownloadedFiles` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationDownloadedFiles.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileOrigin` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationFileOrigin.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileReference` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationFileReference.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileReferences` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationFileReferences.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileState` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationFileState.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileStates` | src/Domain/AI/Entities/Conversations/FileChanges/AgentConversationFileStates.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileStatesProvider` | src/Domain/AI/Services/Conversations/FileChanges/AgentConversationFileStatesProvider.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFileStatesService` | src/Domain/AI/Services/Conversations/FileChanges/AgentConversationFileStatesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFilesRecorder` | src/Domain/AI/Services/Conversations/FileChanges/AgentConversationFilesRecorder.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationFilesRecorderService` | src/Domain/AI/Services/Conversations/FileChanges/AgentConversationFilesRecorderService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationInspectService::findConversationFiles()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationInspectService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationInspectService::findRuns()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationInspectService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationRound` | src/Domain/AI/Entities/Conversations/Trace/AgentConversationRound.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationRounds` | src/Domain/AI/Entities/Conversations/Trace/AgentConversationRounds.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationTraceService::buildRounds()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationTraceService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationTraceService::buildRoundsOfMessages()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationTraceService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationTraceService::findMessagesOfConversationInOrder()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationTraceService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConversationWorkspaceService` | src/Domain/AI/Services/Conversations/Trace/AgentConversationWorkspaceService.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AgentDriveFilesMcpResponseDto::OUTCOME_REASON_NOT_SAVED` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesMcpResponseDto.php | left out: *ResponseDto |
| `AgentDriveFilesMcpResponseDto::reportOutcomeAs()` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesMcpResponseDto.php | .claude/skills/ddd-module-agents-tools-specialist/references/results-and-their-size.md |
| `AgentInspectConversationFile` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectConversationFile.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectConversationFiles` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectConversationFiles.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectConversationFilesPage` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectConversationFilesPage.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectConversationFilesQuery` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectConversationFilesQuery.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectDriveFileReference` | web/public-api.json | web/README.md |
| `AgentInspectFileState` | web/public-api.json | web/README.md |
| `AgentInspectFilteredTab` | web/public-api.json | web/README.md |
| `AgentInspectHeadTileWithTaskPlan` | web/public-api.json | web/README.md |
| `AgentInspectMissingFile` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectMissingFile.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectMissingFiles` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectMissingFiles.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectRoundCount` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectRoundCount.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectRoundCounts` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectRoundCounts.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectRun` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectRun.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectRuns` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectRuns.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectRunsArg` | web/public-api.json | web/README.md |
| `AgentInspectRunsPage` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectRunsPage.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AgentInspectRunsResponse` | web/public-api.json | web/README.md |
| `AgentInspectStepOutcome` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectStepOutcome.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectStepOutcomes` | src/Domain/AI/Entities/Conversations/Trace/AgentInspectStepOutcomes.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentInspectStepWithRepeats` | web/public-api.json | web/README.md |
| `AgentInspectTabFilter` | web/public-api.json | web/README.md |
| `AgentInspectWorkspace` | web/public-api.json | web/README.md |
| `AgentInspectWorkspaceFile` | web/public-api.json | web/README.md |
| `AgentInspectWorkspaceFilesArg` | web/public-api.json | web/README.md |
| `AgentInspectWorkspaceFilesResponse` | web/public-api.json | web/README.md |
| `AgentReaderActivity::$livePhases` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$pendingScanFileCount` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$stepCount` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$taskPlanCurrentItemTitle` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$taskPlanDoneItemCount` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$taskPlanItemCount` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderActivity::$turnStartedAt` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderLivePhase` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderLivePhase.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentReaderLivePhases` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderLivePhases.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentRunStateFilter` | web/public-api.json | web/README.md |
| `AgentToolCallLivePhasesService` | src/Domain/AI/Services/Conversations/Agent/AgentToolCallLivePhasesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentToolCallProvenance::$reportedOutcome` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentToolCallProvenance::$reportedPhases` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentToolCallProvenance::endPhase()` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentToolCallProvenance::reportOutcome()` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentToolCallProvenance::startPhase()` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceAttemptGroup` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceAttemptGroup.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceAttemptGroups` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceAttemptGroups.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceChatDelivery` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceChatDelivery.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceChatFactsService` | src/Domain/AI/Services/Conversations/Trace/AgentTraceChatFactsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceChatOrigin` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceChatOrigin.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceChatOrigins` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceChatOrigins.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceFileChange::$agentBackgroundJobId` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceFileChange::$fileRole` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceFileChange::$sourceUrl` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceFileChange::removeDriveFactsBeyondReaderRights()` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceFileChange.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceMessage::$chatDelivery` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceMessage.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceNotableIssue` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceNotableIssue.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceNotableIssues` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceNotableIssues.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$attemptCount` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$attemptNumber` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$detachWindowMs` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$foregroundMs` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$outcome` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$pendingScanFileCount` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::$runsAsBackgroundJobTool` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTraceStep::exceedsDetachWindow()` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceStep.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTurnSummary` | src/Domain/AI/Entities/Conversations/Trace/AgentTurnSummary.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTurnSummaryService` | src/Domain/AI/Services/Conversations/Trace/AgentTurnSummaryService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTurnTrace::$summary` | src/Domain/AI/Entities/Conversations/Trace/AgentTurnTrace.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentTurnTraces::$notableIssues` | src/Domain/AI/Entities/Conversations/Trace/AgentTurnTraces.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ChatDeliveryLine` | web/public-api.json | web/README.md |
| `ConversationLivePhase` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallFileReference` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcome` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeCount` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeFact` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeIssue` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeNote` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeStatus` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeTarget` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallOutcomeTargetKind` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationToolCallPhase` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceAttemptGroup` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceChatDelivery` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceNotableIssue` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceNotableIssueKind` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTurnOutcomeState` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTurnSummary` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `DBAIConversationFileChangeModel::$agentBackgroundJobId` | src/Domain/AI/Repo/DB/Conversations/FileChanges/DBAIConversationFileChangeModel.php | left out: DB* |
| `DBAIConversationFileChangeModel::$fileRole` | src/Domain/AI/Repo/DB/Conversations/FileChanges/DBAIConversationFileChangeModel.php | left out: DB* |
| `DBAIConversationFileChangeModel::$sourceUrl` | src/Domain/AI/Repo/DB/Conversations/FileChanges/DBAIConversationFileChangeModel.php | left out: DB* |
| `DetachWait` | web/public-api.json | web/README.md |
| `DetachWaitBar` | web/public-api.json | web/README.md |
| `LiveRoundFactsContext` | web/public-api.json | web/README.md |
| `LiveRoundStrip` | web/public-api.json | web/README.md |
| `LiveRoundStripProps` | web/public-api.json | left out: *Props |
| `MCPToolResponse::getToolCallOutcome()` | src/Presentation/Mcp/Dtos/MCPToolResponse.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `MCPToolResponse::setToolCallOutcome()` | src/Presentation/Mcp/Dtos/MCPToolResponse.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `MCPToolResponseOutcomeProvider` | src/Domain/AI/Entities/MCPPackages/MCPToolResponseOutcomeProvider.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `NARROW_SCREEN_MAX_WIDTH_PX` | web/public-api.json | web/README.md |
| `NotableIssueChip` | web/public-api.json | web/README.md |
| `OutcomeFileList` | web/public-api.json | web/README.md |
| `OutcomePhaseTimeline` | web/public-api.json | web/README.md |
| `OutcomeTranslate` | web/public-api.json | web/README.md |
| `ROUND_FILTER_MAX_CHIPS` | web/public-api.json | web/README.md |
| `RoundFilter` | web/public-api.json | web/README.md |
| `RoundFilterProps` | web/public-api.json | left out: *Props |
| `RoundSummary` | web/public-api.json | web/README.md |
| `RoundSummaryProps` | web/public-api.json | left out: *Props |
| `RunsTimeline` | web/public-api.json | web/README.md |
| `RunsTimelineBar` | web/public-api.json | web/README.md |
| `RunsTimelineLayout` | web/public-api.json | web/README.md |
| `RunsTimelineProps` | web/public-api.json | left out: *Props |
| `StepOutcomeFacts` | web/public-api.json | web/README.md |
| `ToolCall::$outcome` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCall::applyOutcome()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallLivePhase` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallLivePhase.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallLivePhases` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallLivePhases.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcome` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcome.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `ToolCallOutcomeCount` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeCount.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeCounts` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeCounts.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeFact` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeFact.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeFacts` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeFacts.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeFileReference` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeFileReference.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeFileReferences` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeFileReferences.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeIssue` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeIssue.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeIssues` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeIssues.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeNote` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeNote.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeNotes` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeNotes.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeTarget` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeTarget.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallOutcomeText` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallOutcomeText.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallPhase` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallPhase.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolCallPhases` | src/Domain/AI/Entities/Conversations/Messages/Outcomes/ToolCallPhases.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ToolResult::$outcome` | src/Domain/AI/Entities/MCPPackages/ToolResult.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `TurnNotableLine` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TurnNotableLineProps` | web/public-api.json | left out: *Props |
| `WireReaderLivePhase` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireToolCallOutcome` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireToolCallPhase` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTraceAttemptGroup` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTraceChatDelivery` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTraceNotableIssue` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTurnSummary` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WorkspacePanel` | web/public-api.json | web/README.md |
| `WorkspacePanelProps` | web/public-api.json | left out: *Props |
| `buildStepOutcomeMap` | web/public-api.json | web/README.md |
| `composeOutcomeSentence` | web/public-api.json | web/README.md |
| `convertChatLinkMarkup` | web/public-api.json | web/README.md |
| `convertChatLinkMarkupToPlain` | web/public-api.json | web/README.md |
| `describeNotableIssue` | web/public-api.json | web/README.md |
| `describeNotableIssueShort` | web/public-api.json | web/README.md |
| `describeOutcomeAction` | web/public-api.json | web/README.md |
| `describeOutcomeCount` | web/public-api.json | web/README.md |
| `describeOutcomeIssue` | web/public-api.json | web/README.md |
| `describeOutcomeNote` | web/public-api.json | web/README.md |
| `describeOutcomePhase` | web/public-api.json | web/README.md |
| `describeRoundNow` | web/public-api.json | web/README.md |
| `describeTurnNotableIssue` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `filterChipClassName` | web/public-api.json | web/README.md |
| `foldRepeatedSteps` | web/public-api.json | web/README.md |
| `formatByteSize` | web/public-api.json | web/README.md |
| `groupWorkspaceFiles` | web/public-api.json | web/README.md |
| `hasChatLinkMarkup` | web/public-api.json | web/README.md |
| `hasRunHint` | web/public-api.json | web/README.md |
| `initialsOfName` | web/public-api.json | web/README.md |
| `isRunRunning` | web/public-api.json | web/README.md |
| `layoutRunsTimeline` | web/public-api.json | web/README.md |
| `mapAgentInspectRoundCounts` | web/public-api.json | web/README.md |
| `mapAgentInspectRuns` | web/public-api.json | web/README.md |
| `mapAgentInspectWorkspace` | web/public-api.json | web/README.md |
| `mapWireReaderLivePhase` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireToolCallOutcome` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireTraceChatDelivery` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireTraceNotableIssue` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireTraceNotableIssues` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireTurnSummary` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `readDetachWait` | web/public-api.json | web/README.md |
| `useIsNarrowScreen` | web/public-api.json | web/README.md |
| `useLiveRoundFacts` | web/public-api.json | web/README.md |
| `wordsOfOutcomeKey` | web/public-api.json | web/README.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new developer skill. `ddd-module-agents-observability-specialist`
  (description 1,013 characters, quoted, no `#`; changed in the feature commit) names "tool-call outcomes
  (ToolCallOutcome, phases), round summary, workspace files and runs of the inspect view" and the triggers "a step shows
  no outcome", "a workspace file lacks its scan state", "a run is missing"; its routing row points at
  turn-trace-and-inspect section 10a. The other nine skill descriptions are unchanged (1,015–1,024 characters, all
  quoted, no `#`).
- References and READMEs updated in this pass: turn-trace-and-inspect.md (section 10a rewritten with every new class and
  member; section 9 routes and their parameters; section 10 and the background-jobs paragraph), web-trace-exports.md
  (sections 3, 8, 9), debugging-a-turn.md, tables-and-persisted-names.md (exact DDL), admin-views.md (trait row,
  activity row), config-map.md (`AI.conversationFiles`), host-duties.md (optional duty), web/README.md (new section,
  background-jobs paragraph), README.md (runs route), CHANGELOG ("Hosts" entry).
- Stale knowledge: `ConversationFileChangeType` listed without `DOWNLOADED` (web-trace-exports.md) and the file-change
  sources without `WEB` (debugging-a-turn.md) — fixed; the route lists of section 9 and admin-views.md lacked the two
  routes — fixed; the background-jobs tab was described as listing only the jobs of the tree (web/README.md,
  turn-trace-and-inspect.md) — now says it lists every run, detached or in its step, when the runs route is mounted;
  tables-and-persisted-names.md said "the release after 0.45.0" — now 0.46.0. No text said the file changes have no
  download kind beyond these. Tab label "Files" is now "Workspace": no knowledge named the old label. The companion
  packages' own docs (clouddrive, browser, sandbox) are written with their releases that implement the ports.
- `ddd-standards` / untrusted input: no token, signed link, secret or env variable. The one new setting
  `AI.conversationFiles.scanStateForEveryReader` is a config key with a package default (no env variable). Addresses in
  outcomes and in `AIConversationFileChange::$sourceUrl` go through `ToolCallOutcomeText::shortenAddress()` (host and
  path; query string and fragment dropped, also for an address without a host); shown texts through
  `RequestSnapshot::shortenSecretsInText()`. A file state for a reader outside the file's drive rights is stripped of
  `driveNodeId`, `driveSpaceId` and `refusalReason` in `AgentConversationFileStatesService::findFileStates()` (state
  only with the switch on, nothing with it off), and trace steps and workspace pages drop node, space, versions and diff
  preview of such a file, so no preview, link or download. The Slack permalink reaches only a member of the channel.
  Slack markup is converted to markdown / plain text in the web view, not executed (`convertChatLinkMarkup()`).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "My download tool should show in the admin view what it saved and which logo it could not find — how does a tool
    report that?" → `ddd-module-agents-observability-specialist` (description: "tool-call outcomes (ToolCallOutcome,
    phases)"; turn-trace-and-inspect 10a → results-and-their-size "The outcome of a call").
  - "The workspace tab shows downloaded files without scan state and without source address after the update — what
    is missing?" → `ddd-module-agents-observability-specialist` ("a workspace file lacks its scan state"; 10a "Code
    before schema" and "The scan state of a file": the DDL not applied yet, no `AgentConversationFileStatesProvider`
    registered) → `ddd-module-agents-specialist` tables-and-persisted-names.md for the statements.

## Review findings

- No blocking finding.
- Not blocking: `AgentConversationFileStatesService::isScanStateShownToEveryReader()` reads the switch with
  `Config::get()` and a class default; the standard for settings is `Config::getSetting()` (application config, stage
  files, package default). Same result while no legacy env variable exists; worth aligning in a later patch.
- Not blocking: no config file `config/app/AI/conversationFiles.php` ships; a host that wants to change the default
  creates it (documented in config-map.md).

## Checks

- `php tests/Support/bin/phpunit.php`: 10,299 tests, 61,455 assertions, OK (390 skipped; 8 deprecations, 2 notices, none failing).
- `vendor/bin/ddd-knowledge-check release --since v0.45.2 --dir .` (composer.json version set to 0.46.0 for the run,
  restored after): 232 new symbols, 212 named, 20 left out with a reason, 0 not named; consistency 0
  findings; OK.
