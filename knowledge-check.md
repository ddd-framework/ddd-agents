# Knowledge check 0.48.0

Version: 0.48.0
Since: v0.47.0

## Changelog entries

- feat(inspect): the round view of a conversation (workspace and runs inside the round). —
  `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md, section 10a, per part:
  - One count of the files (`AgentConversationWorkspaceService::countFilesByStepId()`,
    `AgentConversationWorkspaceService::countFilesByStepIdOfFileChanges()`, `AgentTraceStep::$fileCount`,
    `AgentTurnTrace::$fileCount`, `AgentTurnSummary::$fileCount`, `allFileCount`, `roundCounts`) — "The round summary",
    "One count of the files" (this pass: a file change without a known call row counts in `allFileCount` only).
  - Runs and the rule of the counted runs (`ToolCallOutcome::announcesBackgroundJob()`,
    `ToolCallPhase::FOLLOWED_BY_BACKGROUND_JOB`, `AgentInspectRun::countsAsRun()`, `ToolCallOutcome::carriesNotice()`,
    `AgentInspectRun::$isCounted`, `AgentInspectRunsPage::$countedRunCount`, `AgentInspectRunsPage::$hasRunningRun`,
    `AgentTraceStep::$isCountedRun`) — "The round summary", "The workspace view".
  - The state split of the matching files (`matchingByteCount`, `matchingReleasedCount`, `matchingPendingScanCount`,
    `matchingBlockedCount`) — "The workspace view".
  - web: `RoundWorkspaceBlock`, `RoundRunLine` (trace binding `renderStepFooter`), `RoundSideFacts`,
    `RoundWorkspaceSheet`, the tiles with `renderFileThumbnail` (`AgentInspectRenderFileThumbnail`), the jobs tab, the
    job sentence `describeBackgroundJob()` (context `agent-background-job-kind`) — web/README.md › "The conversation's
    workspace, rounds and runs" ("The round.", the parts table).
  - No DDL, no new route, answers only gain fields — CHANGELOG; turn-trace-and-inspect.md "Routes (section 9)".
- feat(connections): a Slack conversation and its analysis, two views with one round block and links per round. —
  `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md, section 10b, per part:
  - Workspace links (`SlackWorkspaceLinks`, `AgentConnectionSlackBotIdentity::$teamUrl`,
    `AgentConnectionSlackWorkspaceService::findWorkspaceUrl()`), never `app_redirect` — "Links into Slack" (this pass:
    the fallback to the link Slack named, the cache of the bot identity, members only in the chat conversation route
    too).
  - The chat thread of a trace and the origin of each round (`AgentTurnTraces::$chatThread`, `AgentTraceChatThread`,
    `AgentConnectionThread::findWatchEnd()`, `AgentTurnSummary::$originText`, `$originLink`, `$isOriginLinkHidden`,
    `$originThreadMessageId`, `$readAlongAfter`, `AgentTraceChatReadAlong`) — "The trace", "The names of this part".
  - The chat conversation read (`link`, `isLinkHidden`, `watchedUntil`, `peerConversations`,
    `AgentConnectionChatTurnTrace::$turnNumber`, `roundCount`, `readAlongCount`, `workspaceUrl`) — "Counts", "The names
    of this part".
  - The conversation list: origin `SLACK` (`AgentInspectFilters::ORIGIN_SLACK`, `chatChannelId`), `OWNER` without
    Slack, `AgentInspectedConversation::$chatPlace` — "The list".
  - web: `AgentConversationRoundTrace`, `renderRoundTrace`, `?round=n`, `buildChatConversationHref`, `AgentSlackScreen`
    (`readAgentSlackPageLocation()`, `buildAgentSlackPageQuery()`), the Slack detail without "Overview" — "web" of
    section 10b; web/README.md (the Slack page and the link table); `ddd-module-agents-specialist` ›
    references/admin-views.md › "The Slack bot's channels and people" (this pass: the tab list).
- Ingest reshape: `AgentConnectionChatConversationsService::findReadCounts()` answers `AgentConnectionThreadReadCounts`
  (`AgentConnectionThreadReadCount`), `AgentTraceChatFactsService::collectReadAlongAfterRequests()` answers
  `AgentTraceChatReadAlongs` (`AgentTraceChatReadAlong::$requestMessageIndex`) — turn-trace-and-inspect.md section 10b,
  "The trace" and "Counts".

## New symbols

112 new public symbols since v0.47.0 (53 members of classes the tag had): 97 named by the knowledge, 15 left out by the
existing `knowledge-check.json` patterns (request/response DTOs, props, API option and argument types), 0 not named.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-observability-specialist`:
  description gains "round view (workspace, runs, file count)", "Slack vs analysis view" and the symptoms "file counts
  do not add up", "a Slack link opens the wrong workspace" (1,020 characters, quoted, no `#`; shortened elsewhere:
  command and fixture lists); routing table: the 10a row names the round view, a new row for section 10b. Every
  SKILL.md description is at most 1,024 characters and quoted.
- References and READMEs updated in this pass: turn-trace-and-inspect.md (10a: steps without a call row; 10b: links,
  fallback, members-only rule in both routes), admin-views.md (Slack detail tabs: Overview removed, the last error under
  the header, `AgentSlackScreen`), CHANGELOG (what a host passing the tab `"overview"` changes).
- Stale knowledge: admin-views.md still listed the tabs "Overview, Channels, Linked accounts, Log" and the Overview
  naming the last error; fixed. No other doc names the removed tab, `app_redirect` as a way, or the arrays of the
  ingest reshape. web-trace-exports.md and slack-colleague-mode.md hold.
- `ddd-standards`: no token or link signing, no env variable, no setting added (the workspace address is read from
  Slack `auth.test`).
- Trigger questions:
  - "In the analysis of a Slack conversation, the step counts of files do not add up to the round, and the link to
    the Slack message opens the wrong workspace. Where is that decided?" → `ddd-module-agents-observability-specialist`
    (turn-trace-and-inspect, 10a "One count of the files", 10b "Links into Slack").
  - "Why does a colleague see a lock instead of the Slack link of a round, and how does the host show the round of a
    Slack answer next to the transcript?" → `ddd-module-agents-observability-specialist` (10b: members of the channel
    only; `renderRoundTrace` with `AgentConversationRoundTrace`).

## Review findings

No blocking finding. Verified by reading code:

- (a) holds: a link to a message or thread goes to a member only. `AgentTraceChatFactsService::isReaderMemberOfChannel()`
  (src/Domain/AI/Services/Conversations/Trace/AgentTraceChatFactsService.php:119: opened the thread or wrote in it) is
  the switch for the origin link (:94-96), the thread link (:157-160) and the post permalinks (:224-226); the chat
  conversation route uses the same function and hides `permalink` of every message and turn for others
  (src/Presentation/Api/Admin/Connections/AdminAgentConnectionChatConversationsTrait.php:121-133). The web renders
  `isLinkHidden` as a locked chip (web/src/admin/conversations/chat-links.tsx:138). Lists carry only `workspaceUrl` and
  channel links, no message links.
- (b) holds: `SlackWorkspaceLinks` (src/Domain/AI/Libs/Connections/Slack/SlackWorkspaceLinks.php) builds
  `https://<workspace>.slack.com/archives/…` from the `auth.test` `url` (validated to a `*.slack.com` https host); no
  code builds `app_redirect` (only comments name it). Without a workspace the fallback is the stored Slack
  `chat.getPermalink` link (AgentConnectionChatConversationsService.php:250-258, :268-269), which is workspace-bound.
  Note: post deliveries keep the stored permalink rather than a rebuilt one (AgentTraceChatFactsService.php:224) — same
  workspace, no change needed. After the update a cached bot identity without `teamUrl` keeps the fallback for up to
  `BOT_NAME_SECONDS` (one day).
- (c) holds: one counting function. The trace (`AgentConversationTraceService::applyFileCounts()`,
  AgentConversationTraceService.php:337-348, over `countFilesByStepIdOfFileChanges()` :360), the summary
  (`AgentTurnSummaryService::countFilesOfStep()` reads `AgentTraceStep::$fileCount` first) and the workspace page
  (`buildConversationFiles()`, AgentConversationWorkspaceService.php:160) share the same dedupe by mount and path.
  Non-blocking: a file change whose `aiConversationMessageId` is null (call row not resolved,
  `AIConversationFileChangesService::resolveToolCallMessageIdOfCall()`) has no step and counts in `allFileCount` only
  (AgentConversationWorkspaceService.php:85 vs :263-267); documented in this pass.
- (d) holds: chat facts, the SLACK filter and the list's places are gated by `isChatConnectionAvailable()`
  (connections on and `isChatSchemaComplete()`; AgentTraceChatFactsService.php:57, AgentConversationInspectService.php:215,
  :235, :278), SLACK without the tables answers `1 = 0`, OWNER then filters on `initiatorType` only; the chat facts are
  fail-open (logged warning). `findWorkspaceUrl()` answers null for another provider or a failed `auth.test`. The file
  count reads the existing file changes table (read by the trace before this release; download columns stay behind
  `AIConversationFileChangeSchemaService`); a trace at RESULT skips it. `renderFileThumbnail`, `renderRoundTrace`,
  `renderStepFooter` and `buildChatConversationHref` are optional. No DDL.
- Web type change: `AgentConnectionSlackTab` lost `"overview"` (0.x minor, breaking only for a host that passes that
  literal); the CHANGELOG now names it.

## Checks

- `php tests/Support/bin/phpunit.php`: 10,363 tests, 61,916 assertions, OK (392 skipped without a
  database; 8 deprecations, 3 PHPUnit deprecations, 2 notices, none failing).
- `vendor/bin/ddd-knowledge-check release --since v0.47.0 --dir .` (composer.json version set to 0.48.0 for the run,
  restored after): 112 new symbols, 97 named, 15 left out with a reason, 0 not named; consistency 7,684 symbols and 250 links, 0 findings;
  OK.
