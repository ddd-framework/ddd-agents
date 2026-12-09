# Knowledge check 0.42.0

Version: 0.42.0
Since: v0.41.2

A minor release (host handoff): the inspection's tab "Conversation" and one Slack conversation render with the chat's
own renderer, read-only, and follow a running turn live (new GET routes `…/stepConfirmations/{id}`, `…/activity`,
`…/realtimeToken` on both views, realtime grant hooks that refuse by default). Additive DDL: the nullable column
`AgentConnectionThreadMessages.stepConfirmationId` (the code runs before it). New hook
`findChatConversationAccountLabels()`. Web: new exports in `./chat` and `./admin`, new text keys, one new role.

## Changelog entries

- **Added: the admin conversation views render with the chat's own renderer, read-only, and follow a running turn live.** The inspection's tab "Conversation" (`AgentConversationDetailScreen`) and one Slack conversation (`AgentConnectionChatConversationView`) show markdown, every widget of the registry (no window of older widgets), the person's files as `AttachedFiles` tiles through the host's `FilePreviewSource` (under the reader's drive rights) and an `OwnerStepConfirmation` with its stored outcome ("Run by %name% · %time%", "View only" in place of Run and Discard). The Slack envelope of a chat turn shows as a chip of its origin; the raw envelope only with debug. A running turn shows "%agentName% is working", its step lines (the owner's narrated line, else "Tool: %name%"; never a narrator call, so looking costs no model call) and the open background jobs. No write is reachable: the widgets read through a read-only conversation client that refuses every write (`READ_ONLY_TRANSCRIPT`). — `ddd-module-agents-specialist` › admin-views.md (section "Read-only conversation views and the live view"), routing row in SKILL.md; `ddd-module-agents-widgets-specialist` › interaction-contracts.md ("Widgets in a read-only transcript"), realtime-and-push.md ("Lines for a reader who only looks"), routing row in SKILL.md; web/README.md ("Read-only transcripts and the live view")
- **Added: read routes, all GET, behind the view's access hook (called first).** `AdminAgentConversationsInspectTrait`: `/{aiConversationId}/stepConfirmations/{stepConfirmationId}`, `/{aiConversationId}/activity` (lines and background jobs empty at the trace level RESULT), `/{aiConversationId}/realtimeToken`. `AdminAgentConnectionChatConversationsTrait`: `connections/{connectionId}/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}`, `…/activity`, `…/realtimeToken`; a DIRECT conversation of another person answers 404. One Slack conversation also answers `renderings` (`AgentConnectionChatMessageRenderings`), `aiConversationId` and `isRunning`; `AIConversationStepConfirmationGetResponseDto` gains `answeredByName` and `answeredVia` (null in the owner's read). New: `AgentConversationInspectService::findReaderActivity()` (`AgentReaderActivity`), `AgentActivityLinesService::findLinesForTurnWithoutNarrating()`, `AgentActivityLine::$stepName` (null on the owner's wire), `AgentStepConfirmationsService::findStepOfConversation()`, `findStepOfChatCard()`, `findNewestStepsOfConversationIgnoringRights()`, `AgentConnectionChatConversationsService::buildMessageRenderings()`, `findAnswerWayOfStep()`. — `ddd-module-agents-specialist` › admin-views.md (routes table, trait table); `ddd-module-agents-observability-specialist` › turn-trace-and-inspect.md (the inspect routes, `findReaderActivity()`, the RESULT level); `ddd-module-agents-tools-specialist` › slack-colleague-mode.md (the Slack routes, DIRECT 404, card steps read once)
- **Added: hooks** (all refuse or supply nothing by default): `buildInspectRealtimeTokenResponse()` and `buildChatConversationRealtimeTokenResponse()` (404: the views read at an interval), `findChatConversationAccountLabels()` (no name on a Slack card's outcome line). — `ddd-module-agents-specialist` › admin-views.md ("What the host provides", "The realtime grant is the change signal only", troubleshooting rows); slack-colleague-mode.md (`findChatConversationAccountLabels()`)
- **Added: `AgentConnectionThreadMessage::$stepConfirmationId` (DDL, additive, nullable).** A chat answer row (`STEP_APPROVED` / `STEP_CANCELLED`, click or text) names the step it answered; the admin's view takes it first and falls back to the step's stored answer (author and time within 120 s) only for rows without it. The code runs before the DDL (`AgentConnectionThreadMessageStepSchemaService`, `AgentConnectionThreadMessageStepSchemaRepoTrait`): the repositories leave the column out while it is missing. An agent post now also stores `conversationMessageIndex` (column of 0.33). DDL, with the host's table prefix: — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md ("The answered step": DDL, schema service, repo traits, 120 s fallback, `conversationMessageIndex` of a post)
- **Added (web):** from `./chat` `ConversationTranscriptScope`, `ConversationTranscriptMessage`, `createReadOnlyConversationClient`, `parseConnectionEnvelope`, `useIsReadOnlyTranscript`; from `./admin` `createAgentInspectReadClient`, `createAgentConnectionChatReadClient`, `readAgentInspectRealtimeToken`, `readAgentConnectionChatRealtimeToken`, `readAgentInspectRunState`, `readInjectedQuery`, `useInspectLiveSignal`, `ReadOnlyTurnActivity`, `ReadOnlyViewNote`, `ConnectionOriginChip`, `InspectOwnerMessage`, `isAgentConnectionChatAnswerFoldedIntoCard`, and their types. New props: `transcriptClient` of `AgentConversationDetailScreen`, `buildTranscriptClient` and `transcriptFrameAttributes` of `AgentConnectionsPanel`. New role `--agents-read-only-note-bottom`. New text keys (`i18n-keys.json`). — web/README.md ("Read-only transcripts and the live view"); widgets › interaction-contracts.md (`createReadOnlyConversationClient`, `ReadOnlyConversationReads`, `useIsReadOnlyTranscript`, `ConversationTranscriptScope`); admin-views.md (read clients, realtime token reads)
- **Host, to adopt:** run the DDL above (the code works before it); override the two realtime grants with a read-only grant of the conversation's change-signal node alone (never the typed channel's listener credential or a mailbox) and pass `subscribeToConversationChanges` to the read-only clients; bind `findChatConversationAccountLabels()` to the labels of `findInspectAccountLabels()`; pass `transcriptClient` / `buildTranscriptClient`; translate the new keys; set `--agents-read-only-note-bottom` above a floating composer of its own. — `ddd-module-agents-specialist` › admin-views.md ("What the host provides", the grant's limits); slack-colleague-mode.md (the DDL); web/README.md (the adoption list)
- **Open (not built):** the English pause footer at the step limit (`AgentRunReport::toPauseFooterText()`) cannot be translated by a host while `AgentEvalAnalyzeCase::STEP_BUDGET_STOP_TEXT` recognises the stop by its English text; the evaluation should read the stored stop reason first. Tool names in the step lines stay English ("Tool: find worlds"): the package has no localized label per tool. A person's Slack text goes into the envelope as written, so a line of it shaped like a message start of the same channel parses as a message of its own in the admin's chip (the model reads the same text). — admin-views.md ("Names": the same-channel envelope spoof); observability › turn-trace-and-inspect.md and widgets › realtime-and-push.md (step names stay English: "Tool: find worlds"); the pause footer stays a changelog note until the evaluation reads the stored stop reason

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationStepConfirmationGetResponseDto::$answeredByName` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStepConfirmationGetResponseDto.php | left out: *ResponseDto |
| `AIConversationStepConfirmationGetResponseDto::$answeredVia` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStepConfirmationGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionChatActivityGetRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChatActivityGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionChatConversationGetResponseDto::$aiConversationId` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChatConversationGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionChatConversationGetResponseDto::$isRunning` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChatConversationGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionChatConversationGetResponseDto::$renderings` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChatConversationGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationActivity()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionChatConversationsTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationRealtimeToken()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionChatConversationsTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationStepConfirmation()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionChatConversationsTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConnectionChatStepConfirmationGetRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChatStepConfirmationGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConversationActivityGetRequestDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationActivityGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConversationRealtimeTokenGetResponseDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationRealtimeTokenGetResponseDto.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConversationStepConfirmationGetRequestDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationStepConfirmationGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationActivity()` | src/Presentation/Api/Admin/Conversations/AdminAgentConversationsInspectTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationRealtimeToken()` | src/Presentation/Api/Admin/Conversations/AdminAgentConversationsInspectTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationStepConfirmation()` | src/Presentation/Api/Admin/Conversations/AdminAgentConversationsInspectTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentActivityLine::$stepName` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentActivityLine.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentActivityLinesService::findLinesForTurnWithoutNarrating()` | src/Domain/AI/Services/Conversations/AgentActivityLinesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentConnectionChatConversationsService::ANSWER_MATCH_SECONDS` | src/Domain/AI/Services/Connections/AgentConnectionChatConversationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionChatConversationsService::buildMessageRenderings()` | src/Domain/AI/Services/Connections/AgentConnectionChatConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentConnectionChatConversationsService::findAnswerWayOfStep()` | src/Domain/AI/Services/Connections/AgentConnectionChatConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentConnectionChatMessageRendering` | src/Domain/AI/Entities/Connections/Chat/AgentConnectionChatMessageRendering.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionChatMessageRenderings` | src/Domain/AI/Entities/Connections/Chat/AgentConnectionChatMessageRenderings.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentConnectionChatStepConfirmationArg` | web/public-api.json | left out: Agent*Arg |
| `AgentConnectionThreadMessage::$stepConfirmationId` | src/Domain/AI/Entities/Connections/AgentConnectionThreadMessage.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionThreadMessageStepSchemaRepoTrait` | src/Domain/AI/Repo/DB/Connections/AgentConnectionThreadMessageStepSchemaRepoTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionThreadMessageStepSchemaService` | src/Domain/AI/Services/Connections/AgentConnectionThreadMessageStepSchemaService.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConversationInspectService::findReaderActivity()` | src/Domain/AI/Services/Conversations/Trace/AgentConversationInspectService.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentInspectRealtimeTokenResponse` | web/public-api.json | web/README.md |
| `AgentInspectStepConfirmationArg` | web/public-api.json | left out: Agent*Arg |
| `AgentInspectStepConfirmationResponse` | web/public-api.json | web/README.md |
| `AgentReaderActivity` | src/Domain/AI/Entities/Conversations/Agent/Activity/AgentReaderActivity.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentStepConfirmationsService::MAXIMUM_CHAT_CARD_STEPS` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentStepConfirmationsService::findNewestStepsOfConversationIgnoringRights()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentStepConfirmationsService::findStepOfChatCard()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentStepConfirmationsService::findStepOfConversation()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `ConnectionEnvelope` | web/public-api.json | web/README.md |
| `ConnectionEnvelopeMarker` | web/public-api.json | web/README.md |
| `ConnectionEnvelopeMessage` | web/public-api.json | web/README.md |
| `ConnectionEnvelopePlace` | web/public-api.json | web/README.md |
| `ConnectionOriginChip` | web/public-api.json | web/README.md |
| `ConnectionOriginChipProps` | web/public-api.json | left out: *Props |
| `ConversationTranscriptMessage` | web/public-api.json | web/README.md |
| `ConversationTranscriptMessageProps` | web/public-api.json | left out: *Props |
| `ConversationTranscriptMessageRole` | web/public-api.json | web/README.md |
| `ConversationTranscriptScope` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `ConversationTranscriptScopeProps` | web/public-api.json | left out: *Props |
| `CreateAgentConnectionChatReadClientOptions` | web/public-api.json | web/README.md |
| `CreateAgentInspectReadClientOptions` | web/public-api.json | web/README.md |
| `DBAgentConnectionThreadMessageModel::$stepConfirmationId` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionThreadMessageModel.php | left out: DB* |
| `InjectedQueryDispatch` | web/public-api.json | web/README.md |
| `InspectLiveState` | web/public-api.json | web/README.md |
| `InspectOwnerMessage` | web/public-api.json | web/README.md |
| `InspectOwnerMessageProps` | web/public-api.json | left out: *Props |
| `ReadOnlyConversationReads` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |
| `ReadOnlyTurnActivity` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/realtime-and-push.md |
| `ReadOnlyTurnActivityProps` | web/public-api.json | web/README.md |
| `ReadOnlyViewNote` | web/public-api.json | web/README.md |
| `ReadOnlyViewNoteProps` | web/public-api.json | web/README.md |
| `createAgentConnectionChatReadClient` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `createAgentInspectReadClient` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `createReadOnlyConversationClient` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |
| `isAgentConnectionChatAnswerFoldedIntoCard` | web/public-api.json | web/README.md |
| `parseConnectionEnvelope` | web/public-api.json | web/README.md |
| `readAgentConnectionChatRealtimeToken` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `readAgentInspectRealtimeToken` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `readAgentInspectRunState` | web/public-api.json | web/README.md |
| `readInjectedQuery` | web/public-api.json | web/README.md |
| `useInspectLiveSignal` | web/public-api.json | web/README.md |
| `useIsReadOnlyTranscript` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a fresh session that neither built nor ingested the change, checked against the code (`git diff v0.41.2..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed.

- Review of the change:
  - Access: every new route calls the view's access hook first. The inspection's three routes call
    `throwForbiddenUnlessAgentInspectAllowed()` before `findInspectableConversation()` (covered by
    `AdminAgentConversationTranscriptReadsInspectTest`). The chat conversation's three routes go through
    `requireConnectionsAccount()` (feature switch, then `throwForbiddenUnlessConnectionsAccessAllowed()`) before the
    connection and the conversation are looked up; another person's DIRECT conversation and one without an agent
    conversation answer 404 (`requireReadableChatConversationText()`). That had no test: added
    `AdminAgentConnectionChatTranscriptReadsTest` (hook first, nothing looked up when it refuses; DIRECT 404 on step,
    activity and grant; the grant 404 by default). Both realtime hooks refuse by default (404); the docs bind the
    grant to the change-signal node alone, never the typed channel's listener credential or a mailbox.
  - Trace level: the inspection's `…/activity` empties lines and background jobs at RESULT, as `backgroundJobs`. The
    Slack `…/activity` has no trace level, by design: every reader of the conversation already gets each turn's tool
    names in `AgentConnectionChatTurnTraces`. Said so in admin-views.md (the row said "as the inspection's activity").
    A stored step (`…/stepConfirmations/{id}`) is served at every level: its card is part of the answer an inspector
    at RESULT reads.
  - Read-only: `createReadOnlyConversationClient()` rejects every required write (`READ_ONLY_TRANSCRIPT`) and leaves
    every optional write out (`executeStepConfirmation`, `discardStepConfirmation`, `stopTurn`, `stopBackgroundJob`,
    `answerClientToolRequest`, `changeConversationModel`, `startPurpose`); the admin read clients hand it GET reads only.
    The server routes are GET and claim, expire or run nothing (`findStepOfConversation()` reads with rights lifted,
    one conversation only).
  - Escaping: `answeredByName` passes `UnsafeNameCharacters::escapeUnsafeNameCharacters()` on both routes and
    `escapePlainTextForText` in the widget; the envelope's author name was escaped by the server already
    (`AgentConnectionInboundService`); admin-ui `t()` replacements and chip names render as React text. A person's
    text renders as plain text with composer-widget fences only, as in the owner's chat.
  - Envelope chip: a message-start line naming another provider or channel stays text of the message (spec "a line of
    a person's text that names another place stays text"); a forged line of the same channel parses as a message,
    listed under "Open" in the changelog and under "Names" in admin-views.md.
  - Schema and legacy rows: `AgentConnectionThreadMessageStepSchemaService` probes only `stepConfirmationId`, so the
    0.33 chat schema verdict (and the eval purge that asks it) is unaffected; entity and set repositories narrow the
    select and drop the column on write while it is missing (`AgentConnectionThreadMessageStepDatabaseTest`, both
    engines' path via the integration suite). Rows without the column fall back to the 120 s stored-answer match;
    older posts are matched by their text. `DBAgentConnectionThreadMessageModel.php` matches the generator
    (`app:generate-doctrine-models-for-entities` of the test kernel left it unchanged).
  - Queries: the transcript reads the conversation's assistant rows once and the newest steps once
    (`findNewestStepsOfConversationIgnoringRights()`, at most 200) for every card; no per-row query. Each card's
    step read is one request (as in the owner's chat); `findAnswerWayOfStep()` reads the thread's messages once per
    step request.
  - Conventions: no `private` / `final`, one class per file, typed VO and set (`AgentReaderActivity`,
    `AgentConnectionChatMessageRendering(s)`); `array<int, …>` only on protected helpers of one method chain. Example
    names in the docs are neutral.
- Skills new or updated, their `description` triggers: no new skill, no description change. Routing rows updated in
  `ddd-module-agents-specialist` (read-only transcripts, live view, realtime grant), `ddd-module-agents-observability-specialist`
  (the reader's activity), `ddd-module-agents-tools-specialist` (answered step, renderings) and
  `ddd-module-agents-widgets-specialist` (new row "A widget in an admin's read-only transcript"). The descriptions
  already route "mounting an agent admin screen", "the agent in a Slack channel", "wiring realtime", "who sees which
  trace level".
- References and READMEs updated: agents-specialist › admin-views.md (new section, trait table, troubleshooting;
  this pass: the Slack activity row names its missing trace level); observability › turn-trace-and-inspect.md;
  tools › slack-colleague-mode.md; widgets › interaction-contracts.md, realtime-and-push.md, chat-window-parts.md;
  web/README.md.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Searched skills and READMEs for "older content is hidden" / `WindowedWidget`: only the new text, which names
  the read-only scope as the place without the window (the chat keeps it). No other package links to these routes;
  the admin screens are this package's.
- Standards (`ddd-standards`): the realtime grant is a host-issued token of its transport, not a signed link of the
  package; no own HMAC, no secret, no setting or env variable added. Foreign names go through `UnsafeNameCharacters`.
  Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The admin inspect view shows a raw widget fence instead of the gallery." → `ddd-module-agents-specialist`
    (description: "mounting an agent admin screen"; routing row › admin-views.md, "Read-only conversation views and the
    live view"): the tab renders through `ConversationTranscriptScope`; pass `transcriptClient`.
  - "Watch live what the agent does from the admin." → `ddd-module-agents-specialist` › admin-views.md ("What the host
    provides": override `buildInspectRealtimeTokenResponse()` / `buildChatConversationRealtimeTokenResponse()`, pass
    `subscribeToConversationChanges`); the lines themselves: `ddd-module-agents-widgets-specialist` › realtime-and-push.md
    ("Lines for a reader who only looks").
  - "Who approved a step in Slack?" → `ddd-module-agents-tools-specialist` (description: "the agent in a Slack
    channel") › slack-colleague-mode.md ("The answered step", `stepConfirmationId`, `answeredVia`) and the hook
    `findChatConversationAccountLabels()` in admin-views.md.
  - "A widget must render read-only." → `ddd-module-agents-widgets-specialist` (routing row "A widget in an admin's
    read-only transcript") › interaction-contracts.md: `useIsReadOnlyTranscript()`, stored answer, "View only".
  - "Inspectors with only the answers level see the tool steps of a running turn." → `ddd-module-agents-observability-specialist`
    (description: "who sees which trace level") › turn-trace-and-inspect.md: `…/activity` is empty at RESULT.
  - "The Slack transcript breaks before we ran the 0.42 DDL." → `ddd-module-agents-tools-specialist` ›
    slack-colleague-mode.md: the code runs before the column (`AgentConnectionThreadMessageStepSchemaService`).
