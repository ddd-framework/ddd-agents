# Changelog

## Unreleased

- **feat: the hits of `findFiles` as a widget bound to the call (`FileSearchResults`).** A `findFiles` answer with hits
  carries a ready block `{"type":"FileSearchResults","query":…,"hitsFromToolCallId":…}` and the platform note tells
  the model to copy it after one short sentence and never list the hits again (one clear file: `showFiles`; no block
  for a plain answer). On the phone line and in a conversation that answers in a chat thread of a connection the call
  names no block (`AgentFilesMCPPackage::isFileSearchBlockRenderedForCall()`, overridable;
  `AgentConnectionsService::isAnsweredInChatThread()`): the note asks for the best hits in words. The call stores its search (`AgentDriveFindMcpResponseDto` is a
  `ComposedViewBindableResult`): `AgentFileSearchResult` with the arguments, the places searched and left out with
  their reason (`AgentDriveSearchedPlace(s)`, `AgentDriveSkippedPlace(s)`), duration, time, the below-cut count and the
  ranked hit fields of ddd-clouddrive ≥ 2.9.0 (`AgentDriveFile::$rankClass`, `$searchScore`, `$matchedPart`,
  `$matchedPageKind`, `$matchedLine`, `$nameHighlights`, `$passageHighlights` as `AgentDriveTextRanges`, `$isBelowCut`,
  `$meaningMatchText`; `AgentDriveFindResult::$belowCutCount`, `$scope`). `AgentFileSearchResultsService` reads it with
  the VIEWER's rights (a hit the viewer may not open is counted in `hiddenHitCount`, never shown) and runs it again
  without a new message. Routes of `AgentConversationReadsTrait`: `GET /{aiConversationId}/fileSearches/{toolCallId}`,
  `POST /{aiConversationId}/fileSearches/{toolCallId}/searchAgain`. Web: the contract type `ConversationFileSearch`
  (`./contract`), the optional client operations `getConversationFileSearch` / `searchConversationFilesAgain` (HTTP and
  in-memory bindings, the polling wrapper; the read-only transcript client takes `getConversationFileSearch`),
  `DriveFileCard.openAtLocation` (`DriveFileLocation`: a store's canvas opener may open a file at a page, slide, sheet
  or line). Skill `Agent.Files` provides the widget type. Widgets skill › references/file-search-results.md.
- **feat(web): the `FileSearchResults` widget and its canvas** (`registerFileSearchResultsWidget` of
  `./admin/chat-widgets`; web README › "File search results"): forms by the number of hits (empty with places and
  next steps, one, 2–5, best three + canvas, picture grid of 11 + "+N"), "As of HH:MM", "Search again", hidden hits as
  a number, choosing hits for the next message (`AttachedFiles`), listbox with one tab stop and a live region.
  **Host notes:** a host that calls `registerCloudDriveCanvases` of `@mgamadeus/ddd-clouddrive/canvas` gets the
  widget with it (next ddd-clouddrive release; option `fileSearchResults: false` to leave it out); any other host
  calls `registerFileSearchResultsWidget()` once beside its other chat widgets. The peer range of
  `@mgamadeus/ddd-admin-ui` is now ≥ 0.21.0 (the rows of `./search-hit`); a hit opens at its page or line with
  admin-ui ≥ 0.22.0 (`FileViewer` `openAt`).
- **docs: the model-facing texts say "file widget", not "file card"** (`showFiles`, `findFiles`, `DriveFiles`, the
  files skill).
  **Host notes:** a host that mounts `AgentConversationReadsTrait` has both routes; a host with its own conversation
  client binding adds the two optional operations. The web widget itself (`registerFileSearchResultsWidget` of
  `./admin/chat-widgets`, rows of `@mgamadeus/ddd-admin-ui/search-hit`) needs `@mgamadeus/ddd-admin-ui` ≥ 0.21.0;
  `registerCloudDriveCanvases` of ddd-clouddrive registers it, else the host does.
- **fix: an AI picture's description holds only what it shows.** The drive's search read the whole generation prompt
  from the description ("… precise, expressive hand-drawn artwork, vocabulary card …"), so style words made almost
  every AI picture match "hand" or a card word. The description is now the subject
  (`AgentImageGenerationService::buildDescription()`): a set item's own `prompt` (`generateImageSet` passes it as
  `subject`), the new optional `subject` argument of `generateImages`, else the file name hint, else "AI image". The
  operation, model, size, the whole prompt, sources and conversation are the version comment
  (`buildProvenance()`, up to 2000 characters), which the drive keeps and does not index. Files written before stay as
  they are. Needs ddd-clouddrive with the 2000-character comment for the full prompt (an older one cuts it at 500).
- **perf: the items of a picture set read the results' folder reference once.** `findFolderReference()` keeps a found
  reference `FOLDER_REFERENCE_MEMO_SECONDS` (30) per agent space, workspace and folder; the lookup was six drive calls
  per picture. Forgotten on a scope switch and per job (`kernel.reset`).

- **fix(web): a `DriveFiles` card in the read-only view of a conversation no longer stays loading for ever.** The
  agent inspect view ("View only, you are watching live") renders rows without the agent window, so a card source
  that needs the host's store (ddd-clouddrive's, bound only in the agent window) waited without a request and the
  card kept its skeleton. `DriveFileCardsSource.useSourceBinding` (optional hook) is now called wherever a card
  renders (`DriveFileCardsSourceBinding`, before the read), and a read that has not settled after
  `DRIVE_FILE_CARDS_READ_TIMEOUT_MS` (20 s) fails (`DRIVE_FILE_CARDS_READ_TIMED_OUT`): the card shows its error state
  with a retry. A file the viewer may not open shows "No file to show", as before. Exported from `./widgets`:
  `DriveFileCardsSourceBinding`, `readFileCardsWithinTimeout`, both constants.
  **Host notes:** with ddd-clouddrive's source pass `useStoreDispatch` to `createCloudDriveCardsSource` (the next
  ddd-clouddrive release); an own source that needs the page's store implements `useSourceBinding`.
- **perf: the item turns of a picture set run in several processes.** An item's turn after its provider call is mostly
  the file store (the drive sink: folder, free name, reserve, the bytes, complete, tags, then the wait for the drive's
  scan polled every second, the sandbox's pull mark, the folder's reference; about 3 s per picture in the field), and
  the set run drove those turns one after the other in its one worker: a wave of 27 took 27 × ~3.2 s however fast the
  provider was. The set run now starts helper runners (`AgentToolRunSetsService::startHelperRunnersOfSet()`): console
  processes of the new hidden command `app:agent:run-tool-run-set` (`AgentRunToolRunSetCommand`) that run the same
  loop over their share of the items (`AgentToolRunSetsService::findMaxHeldItemsOfRunner()`): each claims its items,
  starts their calls, books each picture once in its own item turn and drives the turn. The set run waits for them,
  adds their contact-sheet tiles (a result file each) and then shows ONE sheet in item order and resumes the parent
  once, as before. New setting `AI.concurrency.maxConcurrentToolRunSetRunners` (default 4 runners in all, the
  worker included; 1 = the old behaviour). Helpers start only where the parallel tool calls start child processes
  (the console script of `agentToolCallChildProcess.php`) and on the default database scope; otherwise every turn runs
  in the worker. Host: nothing to change; each helper boots a kernel (plan about 100–200 MB per helper), and up to that
  many pictures are stored at once (the drive sink's write slots still apply).
  Measured with a fake provider (15 s per call) and a sink of 3.2 s per picture, 27 pictures with the pool of 12:
  one runner 102.6 s (ends 3.2 s apart, as in the field), four runners 55.5 s — then the pool bounds it (three
  provider rounds); with `maxConcurrentToolRuns` 27, four runners 38.1 s and six runners 31.6 s.

## 2.24.0 (2026-12-13)

- **feat(web): a text file's card shows its first lines.** `DriveFileCard.previewExcerpt` (optional, plain text: the
  first lines of a text, code, CSV or Markdown file the store read, at most 8 lines / 600 characters) is drawn in a
  `DriveFiles` row's tile when the card has no picture: a text node in a small monospace `<pre>` (test id
  `drive-files-widget-excerpt`), clipped by the tile; never markup, never Markdown. A picture wins over it.
  `driveFileExcerptOf()` (with `DRIVE_FILE_EXCERPT_MAX_LINES`, `DRIVE_FILE_EXCERPT_MAX_CHARACTERS`) says what a tile
  draws. Office documents with a first-page picture of the store (`tileUrl`) show it like a PDF, no change needed.
  Host: nothing to change; a card source that passes the drive's `previewExcerpt` on shows it, without it the type
  tile stays.

## 2.23.0

- **fix: tool call metrics (follow-ups of 2.22.0).** A call that throws or times out keeps the metrics it reported
  before (`ToolCall::applyReportedMetrics()` runs in the clean-up of the execution; the dispatch stores the row FAILED
  with them). A metric key needs a package prefix (`<package>.<name>`, `ToolCallMetric::normalizeMetricKey()`), a
  negative value is dropped, and `ToolCallMetrics::findMetric()` trims the key like a report. A call's own row stores
  no `callCount` (`ToolCallMetric::$callCount` is null for one call, `ToolCallMetric::getCallCount()`; rows stored
  with `callCount: 1` read the same). Documented: steps run by an owner's click, eval-harness calls and direct console
  calls store no metrics (no tool row).
- **feat(web): a click on a file card's picture or text opens its preview.** In `DriveFiles` the thumbnail (or type
  tile), the name and the facts line of a row are ONE button ("Preview <name>", Enter and Space, test id
  `drive-files-widget-preview`) that does exactly what the row's open button does: the store's canvas when it
  registered an opener, the file viewer for a picture without one, else a new tab. A row that opens nothing has none.
  Download and "show in the drive" stay separate buttons beside it. In `AttachedFiles` without the design language, a
  chip of the owner's message whose file has a preview (a picture, a file that opens) is the same preview button on
  its picture and name (`attached-files-widget-preview`); the design language's tiles were buttons already, composer
  chips are unchanged. Accessibility: its accessible name is a hidden "Preview" plus the visible name, its description the facts and state (`aria-labelledby` / `aria-describedby`, no `aria-label`); a failed open or download is an alert under the text, outside the button; the open button (eye or new tab) stays clickable but leaves the tab order (`tabIndex={-1}`), so a keyboard has one stop per row for the preview. `WidgetListRow` gains the optional `primaryAction`
  (`{ onActivate, actionLabel, testId }`) that makes the leading and the text one button beside the trailing actions,
  and `note` (a line under the text, outside that button, for an alert); the button is the shared
  `PrimaryActionButton`. The provider's `Button` gains the optional `tabIndex` (a host's replacement `Button` should
  pass it on to its element, else the open button keeps its tab stop). Package default, no host switch. Visible
  change: the pointer cursor, the hover tint and the focus ring on that part; a failure text sits under the row's
  facts instead of at the end of the facts line.
- **fix: a picture of a set is called and booked once on the worker path.** The set run starts each item's provider
  call ahead of the item's turn; the turn took that call only when the request fingerprints matched. A set with a
  named `folder` asks for png in the turn (`runImageCallIntoFolder()`), but the call started ahead asked for no type:
  the fingerprints differed, the started call was completed for its cost and dropped, and every item's turn called
  the provider again — two calls and two `AI.ImageGeneration` bookings per picture (`bookingCount: 2` on the item's
  tool row, the turn cost brake reached early), the second calls one after the other instead of side by side. The
  start now applies the folder's picture type as the tool does
  (`AgentImageGenerationService::applyPictureTypeOfNamedFolder()`), and a turn whose request still differs takes the
  started call anyway (a warning with both fingerprints), never a second provider call.

### Host / operator

- No setting, no schema change; no method signature changed or removed (`git diff v2.22.0 -- src`:
  `applyPictureTypeOfNamedFolder()`, `ToolCallMetric::normalizeMetricKey()` and `ToolCallMetric::getCallCount()`
  added). One public property type changed: `ToolCallMetric::$callCount` is `?int` (null = one call) instead of `int`;
  a host that reads it directly reads `ToolCallMetric::getCallCount()` instead, a subclass that redeclares it follows
  the type.
- Behaviour change for a host or package that reports tool call metrics: a key without a package prefix (`latencyMs`
  instead of `myPackage.latencyMs`) and a negative value are now dropped without an error, where 2.22.0 stored them.
  Check the keys a package reports with `app:agent:inspect <id> --tool-metrics`.
- Drive file cards and message chips: the picture and name part is now a button (a second tab stop beside the open
  button); a host test that clicks the row's name or counts its buttons may need the new test ids
  (`drive-files-widget-preview`, `attached-files-widget-preview`).
- The ledger of earlier versions holds double bookings for set pictures on the worker path (sets with a `folder`,
  since 2.13.0): two `AI.ImageGeneration` rows per item conversation, about one generation's length apart; the turn
  costs and picture totals of those turns read both.

## 2.22.0

- **fix: the turn's picture count counts saved pictures on every path and every run.** The count of
  "Pictures of this turn so far" (`AIConversationTurnPictureTotals::$pictureCount`) is now the pictures that were
  saved (stored or still in the malware scan), on every path: a direct call counts its saved file lines
  (`ToolCall::countResultSavedFileLines()`, `ToolCall::countSavedFileLinesOfText()`) and its written files, a picture
  run its verdict's saved file lines or its pictures line plus the files in the scan. A paid picture that could not
  be saved is in the cost only, also when every save of a call failed. Before, a direct call counted unsaved pictures
  and a run did not. A continued sub-agent counts the pictures of every run, as its cost already did
  (`DelegationSubAgentRecord::countPicturesOfRuns()`, `findPictureReferencesOfVerdict()`, `findFilesInTheScanOfVerdict()`).
  Pictures made by a `delegate` agent task (not a tool run) stay outside the totals: the run's cost holds model and
  pictures as one sum and the picture rows live in the child's conversation (documented limit).
  `ToolCall::countResultFileLines()` is unchanged and no longer read by the totals.
- **feat: tool calls store measured facts, summed per turn.** A tool reports whole numbers of its call (a count,
  milliseconds, a flag as 0 / 1, key `<package>.<name>`) with `AgentToolCallProvenance::reportMetric()`; the loop stores
  them on `ToolCall::$metrics` (`ToolCallMetrics` of `ToolCallMetric`, inside the `toolCall` JSON column, no DDL, never
  on the wire; forked children and background job results carry them through `ToolCall::adoptOutcomeOf()`). The
  `turnEnd` payload gains `toolCallMetrics` (per key the sum and the reporting calls,
  `AIConversationTurnMessages::sumToolCallMetrics()`), and `app:agent:inspect <id> --tool-metrics` prints the sums per
  turn and one line per reporting call (`AgentInspectConversationCommand::buildToolCallMetricLines()`). Nothing to adopt;
  a package that reports none changes nothing.

### Host / operator

- No public or protected signature changed (`git diff v2.21.0 -- src`: additions only); no setting, no schema change.
- The picture count of "Pictures of this turn so far" can differ from 2.21.0: lower where a paid picture was not saved
  (it stays in the cost), higher where a sub-agent was continued (its earlier runs count now). The cost is unchanged.
- `ToolCall` gains `$metrics`: stored inside the `toolCall` JSON only when a tool reports a metric; old rows load with
  null. It is never sent to the model, but a host endpoint that serialises a whole `ToolCall` shows it, as it shows
  `$outcome`.
- The `turnEnd` payload gains `toolCallMetrics` (null when no call reported); a reader that does not know the key is
  unaffected. Metrics reach the row only for calls run through the tool executor (inline, forked, background job);
  a call that throws out of the executor (a timeout) keeps none.

## 2.21.0

- **feat: every picture result names the turn's picture count and cost.** Under COST a model wrote a picture total of
  its own and invented calls to explain it: eight results named single costs, none the sum. Now the last line of every
  picture result is "Pictures of this turn so far: 8, $0.204 …" (`AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE`,
  `AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine()`): `generateImages`, `editImage`, `enhanceImage`,
  `removeBackground`, the `generateImageSet` start, a set's summary, the end of an item that wakes the model per picture
  and of a `delegate` tool run of a picture tool. The figures come from the turn's own rows, the bookkeeping the cost
  brake reads (`AIConversationTurnMessages::buildPictureTotalsOfToolNames()` → `AIConversationTurnPictureTotals`): the
  booked cost and the listed files of each picture call (`ToolCall::countResultFileLines()`), the cost and the named
  pictures of each ended picture run, children included; `delegate` tool runs of `generateImages`
  (`DelegationSubAgentRecord::isToolRunOfToolNames()`) now count toward `getCostInUSDOfToolNames()` too. Calls forked
  beside each other get the line at the join (`AgentToolCallForkJoinService::addTurnPictureTotalsToForkedResult()`), a
  running total whose last names the whole. The amount-only `buildTurnPictureCostLine()` stays; no result carries it.
- **feat: under a cost goal the model names only cost figures it read.** When the goals name COST, the goals tail adds
  `AgentOptimisationGoalsService::COST_FIGURES_RULE` (`buildCostFiguresRuleLine()`): name only figures read in a result
  or a fact, never add costs up or multiply a price, say there is no figure instead of estimating. The picture prices
  stay for choosing a quality.

### Host / operator

- No public or protected signature changed (`git diff v2.20.0 -- src`: additions only); no setting, no schema change.
- The cost brake is unchanged: it reads `AIConversationTurnMessages::getCostInUSD()`, which counted the spend of
  `delegate` runs before. What changes is `AIConversationTurnMessages::getCostInUSDOfToolNames()`: a host that reads it
  (no package code does now) gets the cost of `delegate` tool runs of the named tools on top, so its figure for a turn
  with such runs is higher than under 2.20.0.
- The picture tools' results gain a last line ("Pictures of this turn so far: …"); a host that parses these results
  reads the line before it as the end. `buildTurnPictureCostLine()` and `TURN_PICTURE_COST_LINE` stay; no result
  carries them.
- Pictures made by a model sub-agent (a `delegate` agent task that calls `generateImages` itself) are not in the
  parent's totals; its own results name the totals of its own turn.

## 2.20.0

- **fix: under COST the picture tools keep the goal's quality.** The skill `Agent.ImageGeneration` and the
  `listImageModels` closing line said "`medium` unless the owner asks for print quality", so some models passed
  `quality: "medium"` under COST and overrode the goal's `low`. The text now says to leave `quality` out (its default
  follows the conversation's goals, `medium` without goals) and to name one only when the owner asks for a quality or
  the goals fact says so. A fence holds it: when `COST` is the most important goal, `generateImages`, `editImage` and
  `generateImageSet` lower a named quality above the goals' pick to that pick
  (`AgentImageGenerationMCPPackage::findPictureQualityLoweredByCostGoal()`), unless the row that opened the owner's
  turn (message or form submit) asks for a quality — the overridable hook
  `AgentImageGenerationMCPPackage::doesOwnerTextAskForPictureQuality()`, by default a word check
  over the protected constant `OWNER_PICTURE_QUALITY_TERMS` (by language: EN, DE, FR, ES, IT, NL, PT, PL, RO, TR —
  the quality words such as qualité, calidad, qualità, kwaliteit, qualidade, jakość, calitate, kalite; high-resolution,
  print, poster and big-screen terms; 4k / hd / hq; "high / best / maximum quality" phrases), case- and accent-insensitive
  (`AgentImageGenerationMCPPackage::foldTextForPictureQualityTerms()`); a host adds languages by extending the constant.
  The result says so in one line (`QUALITY_LOWERED_BY_COST_GOAL_LINE`); a set prices and runs every picture at the
  lowered quality.
  - A sub-agent of any kind — a `delegate` tool-run item, the path the skill sends picture lists through, as much as a
    model sub-agent — reads the owner turn of its ROOT conversation
    (`AIConversationMessagesService::findTextOfNewestOwnerTurnStart()`), never its own seed or task: a tool-run item's
    seed holds its arguments as JSON, so a named `quality` read as asked for and those items were never lowered.
  - Calls run side by side reserve the quality they run with: execution and reservation share
    `AgentImageGenerationMCPPackage::resolvePictureQualityOfCall()`, the loop reaches it through the new interface
    `MCPToolCallCostArgumentsResolver` (`AgentToolCallFork::$conversation`).
  - The default terms name a quality only: a bare "high", "best", "sharp", "detailed", "maximum" (and their forms in the
    other languages) no longer keep a named quality; "high / best / maximum quality", "high resolution" and the
    explicit terms do.
- **fix: the outside calls of a turn driven inline are recorded.** `app:agent:chat`, evaluations and the HTTP sync
  drive write no `turnEnd` (that terminal is the worker release's; its readers — decision statistics by outcome and
  arm, quality failure groups, the A2A failed-turn read, the voice trace — count worker turns only, so these turns
  keep writing none), so `app:agent:inspect --outbound-calls` found nothing there. Such a turn now writes an
  `outboundCalls` turn event (`AIConversationTurnEvent::KIND_OUTBOUND_CALLS`, always on, subject `sync`) with the same
  payload when it called an outside service (`AIConversationTurnEventsService::recordOutboundCallsEventOfSyncRun()`);
  inspect prints it as `(inline)` beside the worker turns' `turnEnd`.

### Host / operator

- A host whose owners write in a language the default terms do not cover (other than EN, DE, FR, ES, IT, NL, PT, PL,
  RO, TR) extends `OWNER_PICTURE_QUALITY_TERMS` in a subclass of `AgentImageGenerationMCPPackage` (or overrides
  `doesOwnerTextAskForPictureQuality()`), else an owner's own quality request in that language is lowered under COST.
- No public or protected signature changed (`git diff v2.19.0 -- src`: additions only). `AIConversationTurnEvent::KINDS`
  and `ALWAYS_ON_KINDS` gain `outboundCalls`: a host reader that walks every kind or every event of a turn now meets
  it (the package's own statistics read `decision`, `preloadOutcome` or `turnEnd` by kind and are unchanged). No
  setting, no schema change.
- A package of the host whose tool runs with other arguments than the model named may implement the new
  `MCPToolCallCostArgumentsResolver`, so calls run side by side reserve what they spend.

## 2.19.0

- **fix: a judged case runs under its `optimisationGoals`.** The case key applied only to the plain (`call`) flavor:
  the judged run (`AgentEvalJudgedRunService::prepareConversationOfSimCase()`) set compaction, retention and run
  settings but never the goals, so every judged goal case ran under the host's default. Both flavors now apply them
  through one helper (`AgentEvalRunnerService::applyOptimisationGoalsOfCase()`, set by the evaluation: no account, a
  set time) before the run identity is stored, so tool calls in child processes and workers read them from the row;
  `AgentEvalSimCase::getOptimisationGoals()` reads the key (a tools case keeps it when run judged).
- **feat: the result row names the goals the conversation ran under.** `optimisationGoals` in every tools row (both
  flavors) is read back from the conversation row (`AgentEvalRunnerService::findOptimisationGoalsConversationRanUnder()`,
  `DBAIConversation::findStoredRunSettingsDocument()`), not from the case; when it differs from the case's goals the
  row adds `optimisationGoalsOfCase` and `optimisationGoalsMismatch` (`AgentEvalCaseRow::recordOptimisationGoalsOfRun()`),
  printed as `GOALS` by the run and, for every case, by `app:agent:eval-analyze`.
- **feat: the calls of outside services per turn.** The `turnEnd` event carries `outboundCalls`: per service (the
  drive, …) the calls the turn's run sent, the reads the package's memo answered, and the most called routes
  (`{"clouddrive": {"calls": 31, "memoHits": 14, "routes": {"GET /spaces/{id}/resolve": 6, …}}}`).
  `app:agent:inspect <id> --outbound-calls` prints one line per turn and service. A package reports with a service
  tagged `AgentOutboundCallCountsProvider` (`ai.agent_outbound_call_counts_provider`, the cumulative counts of its
  process); `AgentRun` takes the reading at the run's start (`AIConversationTurnTimings::$outboundCallCountsAtRunStart`)
  and `AgentOutboundCallCountsService` stores the difference. ddd-clouddrive reports its drive routes beside this
  version. Telemetry only: a failing provider is logged and left out; providers that report the same service name add
  up per route (`AgentOutboundCallCounts::addCounting()`).
- **feat: read caches of the process are emptied when other processes may have written.** A package that keeps answers
  of an outside service in the turn's process (ddd-clouddrive's read memo) implements `AgentProcessReadCachesInvalidator`
  (tag `ai.agent_process_read_caches_invalidator`); `AgentProcessReadCachesService` tells every one at the start of each
  step (`REASON_STEP_START`: sub-agents, background jobs, tool runs and the last step's children wrote elsewhere) and
  once after the forked tool calls of a step joined (`REASON_FORKED_TOOL_CALLS_JOINED`), so the model never reads its
  own write of a parallel tool call stale. A failing invalidator is logged, the turn goes on.

### Host / operator

- Judged goal runs before 2.19.0 ran WITHOUT their goals (on the host's default): their figures do not compare COST
  against SPEED. Rerun them; older result rows carry no `optimisationGoals`. A plain (`call`) goal case now stamps
  `optimisationGoalsSetAt` (by no account) as the judged one does.
- No public or protected signature changed (`git diff v2.18.1..HEAD -- src web`: additions only). New: the `turnEnd`
  payload key `outboundCalls` (additive; null when nothing was counted), the result-row keys `optimisationGoalsOfCase` / `optimisationGoalsMismatch`, the option
  `app:agent:inspect --outbound-calls`. No setting, no schema change.
- `outboundCalls` counts the calls of the turn worker's own process: tool calls the turn ran in child processes
  (fork-join, `AI.agentToolCallChildProcess`) and in other workers are not in it, and calls of another conversation
  running in the same process at the same time are. A host's own outside service reports with a service implementing
  `AgentOutboundCallCountsProvider` (autoconfigured by the interface).

## 2.18.1

- **fix: the retry a busy service asks for is no longer blocked by the repeat guard.** A tool whose service refused
  with a retry time (a `ServiceUnavailableException` with `Retry-After` anywhere in the chain, e.g. a drive's 429) was
  answered "a service it needs is busy right now … retry the same call in about 24 s" but recorded as a plain failure,
  so its retries counted as identical calls: the third was refused with "the work IS done" and stored COMPLETED, and the
  model told the owner a PDF did not exist. Now:
  - such a failure is a TEMPORARY refusal (`MCPToolResponse::temporaryRefusal()`,
    `MCPToolExecutorService::isTransientServiceRefusalOfFailure()`), stored with `ToolCall::$wasRefusedTemporarily`, which the
    repeat guard never counts (as for `AgentToolCallRefusedTemporarilyException` and a busy shell); no plan note asks to
    hold it back, since its answer names the retry (`MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK`);
  - the repeat guard says "the work IS done" only when an identical call of the turn completed earlier
    (`AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE`); otherwise it says none succeeded, nothing is done, and
    asks for something different (`REPEAT_WITHOUT_SUCCESS_CORRECTIVE`, `buildRepeatGuardCorrective()`,
    `hasEarlierSucceededIdenticalCallInTurn()`);
  - the guarded call is stored FAILED with `wasRefusedAsDuplicate` (nothing ran), not COMPLETED.
- **fix: retries of a refusal for now are bounded.** With the guard no longer counting them, only the step budget
  stopped a cause that never heals (a configuration fault answered with a constant retry time). Now:
  - an identical call refused for now `AI.toolCallRepeats.maxTemporaryRefusalsPerTurn` times in the turn (default 4,
    `AgentRepeatedToolCallCheck::DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN`, new `config/app/AI/toolCallRepeats.php`) is
    not run again: `AgentRepeatedToolCallCheck::TEMPORARY_REFUSAL_CAP_REFUSAL` says the work is not done, to stop
    retrying, and to tell the owner or mark the item blocked (stored FAILED with `wasRefusedAsDuplicate`);
  - an identical retry before the retry time the refusal named has passed is not run:
    `AgentRepeatedToolCallCheck::EARLY_RETRY_REFUSAL` names the seconds left; it is stored as a refusal for now and
    counts toward the cap. The retry time travels as `MCPToolResponse::getRefusalRetryAfterSeconds()`
    (`MCPToolResponse::temporaryRefusalWithRetryAfter()`), `ToolResult::$refusalRetryAfterSeconds` and
    `ToolCall::$refusalRetryAfterSeconds` (`ToolCall::findRetryNotBeforeUnixTime()`, from the end of the call's execution);
  - the fork admission runs such a call inline (`AgentRepeatedToolCallCheck::wouldInterceptBeforeAppend()`).
- **fix: the checked-stop bounce tells a busy service's refusal to wait and retry.** It listed it under "do not repeat
  it — mark its item blocked" while the refusal said "retry … do not mark the work blocked". A refusal with a retry time
  (`ToolCall::isRefusedByABusyServiceWithRetryTime()`, `AIConversationTurnMessages::getToolNamesOfStandingBusyServiceRefusals()`)
  is named apart: wait the named time and call again, mark the item blocked once the cap refused it
  (`AgentCheckedStopPolicy::buildCheckedStopBounceTextWithBusyServiceRefusals()`).
- **fix: a guarded repeat is no failure of the tool.** `AIConversationToolCallHistory::countFailedCallsWithSignature()`
  leaves out rows with `wasRefusedAsDuplicate`, so a guard row no longer ends a state-refreshing tool's exemption or
  the failed-read streak one row early.

### Host / operator

- No breaking change: no public or protected PHP signature changed since 2.18.0 (new: the constants
  `AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE`, `REPEAT_WITHOUT_SUCCESS_CORRECTIVE` and
  `MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK`, the methods `buildRepeatGuardCorrective()` and
  `hasEarlierSucceededIdenticalCallInTurn()` and the protected hook `isTransientServiceRefusalOfFailure()`; with the
  bounded retries the cap, early-retry and retry-time members named above and the protected hooks
  `findRetryAfterSecondsOfTransientRefusal()` and `AgentRepeatedToolCallCheck::readCurrentUnixTime()`); no wire field or
  schema change. One new setting: `AI.toolCallRepeats.maxTemporaryRefusalsPerTurn` (default 4).
- Stored rows change, which can move a host's dashboards and eval counts: a call the repeat guard answered at the cap
  is now FAILED with `wasRefusedAsDuplicate` (it was COMPLETED). A report that counts FAILED tool calls without
  excluding `wasRefusedAsDuplicate` now counts these rows, and one that counted COMPLETED calls no longer does (the
  eval failure classes read the status too). Rows stored before stay COMPLETED.
- A busy service's refusal (a `ServiceUnavailableException` with a retry time anywhere in the chain) is now flagged
  temporary: still FAILED, now with `wasRefusedTemporarily` (`AgentTraceStep::$wasRefusedTemporarily` in a trace).
  A report that shows refusals for now apart from failures now shows these calls there; their retries are bounded by
  `AI.toolCallRepeats.maxTemporaryRefusalsPerTurn` (4 per turn and identical call), and a retry before the named time
  is refused without running. A stored refusal with a retry time carries `refusalRetryAfterSeconds`.
- A host whose `MCPToolExecutorService` subclass overrides `buildTransientServiceRefusalText()` keeps
  `MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK` in its text, else such a refusal gets the plan note again.

## 2.18.0

- **feat: under the cost or the speed goal the advisor answers once per turn.** The goals' advisor line alone did not
  steer a cheap model (one run under COST consulted four times, after each fix again). When the conversation's MOST
  IMPORTANT goal is COST or SPEED, the second `consultAdvisor` of the turn is now refused with
  `AgentAdvisorConsultationsService::GOAL_LIMIT_REFUSAL` ("The cost goal allows one consultation per turn and it is
  used: check the fix yourself …"): no model call, not counted (`MAX_CONSULTATIONS_PER_TURN_BY_GOAL`,
  `findGoalLimitingConsultations()`). QUALITY and no goal keep `AI.advisor.maxConsultationsPerTurn` (3). The advisor
  line (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`) now follows the most important goal, as the limit
  does, and names that a second call is refused; the Advisor skill and the tool description name the limit.
- **fix: a supervisor's correction no longer restarts the advisor cap; the count goes by the call's status.** The
  count ran over the turn of the loop, which a supervisor's correction (`SUPERVISOR_CORRECTION`, a turn initiator)
  starts anew: after a correction the model could consult three more times inside one owner turn. It now restarts at
  every turn start except a supervisor's correction and a model switch's continuation (which carries on the owner's
  request): the owner's message or form submit and every work order (a purpose kickoff, an application's work order)
  still start a new count (`AgentAdvisorConsultationsService::findRowsOfCurrentConsultationTurn()`,
  `restartsConsultationCount()`). It counts a completed `consultAdvisor`
  row as answered even when its result text was rewritten (only an answer completes the call); refused, failed and
  busy-workspace calls still do not count. A delegation child keeps its own count.
- **fix (web): a refused goals change is told apart from a failed read.** `ConversationOptimisationGoalsState` gains
  `hasRefusedChange`, set only when `changeGoals` was refused or failed (cleared by the next change and by another
  conversation); `hasFailed` keeps its meaning (a failed read or change). After a failed read the started goals stay
  shown with `hasRefusedChange` false, so a "could not be saved" message no longer appears without a save. A change
  refused after a failed read now shows the started goals again instead of the refused ones.
- **test (web): the web suite runs with a 60 s test and hook timeout,** so a generator-heavy spec (`_i18n-keys.spec.ts`
  "is fresh", `_drive-files.spec.ts`) no longer fails a release on a loaded runner (the v2.16.0 publish failed that
  way and was never on npm).

### Host / operator

- No breaking change: no public or protected PHP signature changed (new: the constants `GOAL_LIMIT_REFUSAL` and
  `MAX_CONSULTATIONS_PER_TURN_BY_GOAL`, the methods `findGoalLimitingConsultations()`,
  `findRowsOfCurrentConsultationTurn()` and `restartsConsultationCount()` and the protected hook `findOptimisationGoalsService()` of
  `AgentAdvisorConsultationsService`; the texts of `ADVISOR_USE_FACTS_BY_GOAL` changed), no setting, no wire field, no
  schema change.
- Behaviour change of the cap: a turn with supervisor corrections now has ONE cap of `AI.advisor.maxConsultationsPerTurn`
  (3), not 3 again after each correction, and the continuation of a model switch shares the count of the owner's
  request. Every other turn start (the owner's message or form submit, each work order) still starts a new count.
- Under COST or SPEED (the conversation's most important goal) the limit is 1 per turn (a lower
  `maxConsultationsPerTurn` still applies); the second call is refused, not billed. A host that wants more consultations puts
  QUALITY first (or sets no goal).
- Since 2.17.0 (`FilePreviewVariant` gained `TILE`): a host whose `FilePreviewSource` passes the variant into a
  call of its generated SDK regenerates that SDK, else the generated `variant` type lacks `TILE` and the call fails the
  typecheck.
- Web: `ConversationOptimisationGoalsState` has the new flag `hasRefusedChange`. A host that shows "could not be saved"
  for the goals reads `hasRefusedChange` instead of `hasFailed` (`hasFailed` is also true after a failed read, when
  nothing was saved); `hasFailed` keeps its meaning, so a host that does not change stays as before.

## 2.17.0

- **feat (web): gallery tiles read the 960 px `TILE` picture, small tiles the thumbnail.** `FilePreviewVariant` gains
  `TILE` (Core's file route from ddd 4.6.0, which serves a source's ready pictures such as the drive's WebP
  derivatives instead of rendering on every request). An `ImageGallery` tile up to 200 CSS pixels reads `THUMBNAIL`, a
  wider one `TILE` (`filePreviewVariantOfTileWidth()`, `FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH`); the attached-files
  block reads `TILE` where it read `PREVIEW`; the viewer stays on `PREVIEW`. `useFilePictureUrl` reads a `TILE` the
  host rejects with 400 or without a status again as `PREVIEW` (`isTileVariantRefusal()`), so a host on an older Core
  keeps working. A host's `FilePreviewSource` passes the variant through to `variant=`; a source that maps variants
  itself adds `TILE`.

### Host / operator

- **`TILE` is served by Core 4.6 and later:** a host on `mgamadeus/ddd` ≥ 4.6 answers `variant=TILE` (with
  ddd-clouddrive 2.6, from the drive's READY derivatives). A host on an older Core refuses `TILE` with 400; the widgets
  read that picture again as `PREVIEW` by themselves, once per picture, so nothing breaks and nothing is to do. A host
  whose `FilePreviewSource` maps the variants to its own sizes adds `TILE` there (else it may keep rejecting it with a
  400 and the `PREVIEW` is read).

## 2.16.0

- **fix: `consultAdvisor` no longer fails with an internal error while the workspace is busy.** A check render named
  in `files` right after a `shell` or `viewWorkspaceImages` of the same step met the sandbox's busy shell
  (`SHELL_BUSY`, 409) and ended the call as an internal error. `AgentWorkspacePicturesService` now tries a failing
  workspace read again a few times with a short pause (`WORKSPACE_BUSY_READ_ATTEMPTS`,
  `WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS`); still failing, the call is refused temporarily
  (`AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL`: "call consultAdvisor again"), asks nothing and does not count
  against the turn's cap. A reader's 400 / 404 / 403 is final at once; a reader that keeps failing for another reason
  is logged once.
- **fix(eval): the advisor's cost is its own part.** The consultations are booked on the `consultAdvisor` call
  (`ToolCall::$executionCosts`), so they sat in the agent's part and `toolCostUsd` beside the pictures and
  `AgentEvalRunCosts::$advisorCostUsd` stayed 0. The case's costs now read the advisor scope off the tool calls of its
  conversation tree and move it to the advisor's part (`AgentEvalRunCosts::moveToolCallCostsOfOwnPartsOutOfAgentCost()`),
  counted once; the total is unchanged.
- **feat: the goals steer how often the advisor is asked.** The goals' facts carry an advisor line while an advisor
  model is configured (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`,
  `AgentOptimisationGoalsService::buildAdvisorUseFactLine()`; the most important goal that names one): under SPEED the
  final check is the model's own look, a consultation only when unsure; under COST at most one consultation; under
  QUALITY as before. The skill Agent.Advisor and `FINAL_CHECK_FACT` point to that line instead of "always on a cheap
  model or under cost".
- **feat: the last picture result of a turn names the turn's picture total.** A picture call's result and a picture
  set's summary carry "Pictures of this turn so far: $… in all" (`AgentImageGenerationMCPPackage::buildTurnPictureCostLine()`,
  `AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES`, `AIConversationTurnMessages::getCostInUSDOfToolNames()`): every
  single picture call and every set's ended runs of the turn, so the model reports a grounded sum.

### Host / operator

- Nothing to do. A host's own `AgentWorkspacePictureReader` may throw `AgentToolCallRefusedTemporarilyException` for a
  passing state; any other exception is now tried again before the call is refused. Eval runs written before this
  version keep the advisor's cost inside the agent's part. The sandbox's workspace reader and `viewWorkspaceImages`
  checked a file through the shared files shell before ddd-agent-sandbox 3.4.1, so they could meet the same busy
  shell; this package absorbs it for the advisor with any sandbox version.

## 2.15.1

- **fix: the advisor is judged by the model the turn runs on.** A run on a named model (a per-turn pick,
  `app:agent:chat --model`, the eval suite's `--models`) was judged by the conversation's stored model or the agent
  default, so the advisor's own model (or a stronger one) was offered Agent.Advisor and consulted itself, at about
  double the cost and time. The run carries its model (`AgentRun::$modelNameOverride`); the offer
  (`AgentAdvisorConsultationsService::isAdvisorOfferedToConversationOnModel()`) and the tier facts in `delegate`'s
  description read it.
- **fix: whether the model can see is judged by the model the turn runs on.** `AIConversation::findEffectiveModelHasVision()`
  read only the conversation's stored model and treated a conversation without one as seeing; it now follows the
  advisor's order: the run's model (`AIConversation::findEffectiveModelHasVisionOfRun()`, `AgentRun::$modelNameOverride`),
  else the conversation's, else the agent default. The skill offer and the rail check of a delegation read the run's
  model (`AIConversation::findVisionCapableSkillNamesOfRun()`); an unknown or unresolvable model still counts as seeing.
- **fix: `consultAdvisor` refuses the strongest model.** A call made by the advisor's model or a stronger one (the
  model stamped on the calling row) is refused first with `AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL`
  (`AgentAdvisorConsultationsService::refuseConsultationOutsideLimitsOfCallingModel()`): nothing is called and it does
  not count against the turn's cap.
- **fix(web): the goals chip keeps the chosen goals through a start.** `useStartOptimisationGoals` no longer clears
  the choice when the start reads it: `chosenGoals` stays shown while the start runs and resets when the start's
  conversation id arrives; a failed start gives the choice back (`AgentChatStartOptimisationGoalsSource.reportStartFailed`,
  called by the chat), so the next send does not run on the default unseen.
- **fix(web): a started conversation shows its goals at once.** `useConversationOptimisationGoals` is seeded from the
  start's answer instead of showing nothing until `GET …/optimisationGoals` answers: the chat store keeps the answer's
  goals (`AgentsChatState.startedOptimisationGoals`, `AgentsChatStartedOptimisationGoals`) for a hook inside its
  provider, and the option `initialGoals` takes them for a chip outside it; `onNewConversation` now also hands over the
  start's answer (`onNewConversation(conversationId, started)`). A "new conversation" from an empty chat (the id stays
  null) resets nothing by itself: the host calls `resetGoals()` there.
- **docs: `calledTools` of an eval row.** An item of a picture set appears as `delegate` (`itemOf: generateImageSet`)
  plus `generateImages`; they are not single pictures.

### Host / operator

- **Floors unchanged; no schema step, no new setting, right, route, cron or command.**
- **Behaviour change: a blind agent default makes a conversation without its own model blind.** The vision check used
  to treat a conversation without a stored model as seeing; it now falls back to the agent default, so with a default
  the catalog knows as blind (`hasVisionCapabilities` false) such a conversation is offered no vision skill load
  (vision skills stay offered and their load is refused) and a delegation on the skill rail is cut to the skills that
  model can use. An unknown or unresolvable model still counts as seeing. A host that wants pictures there sets a
  seeing default or a model per conversation.
- **Advisor:** a run on a named model (a per-turn pick, `app:agent:chat --model`, an eval `--models` run) on the
  advisor's tier or above is no longer offered Agent.Advisor, and a `consultAdvisor` call from such a model is refused
  with `STRONGEST_MODEL_REFUSAL` (no model call, no cost, not counted against the turn's cap).
- **Web: a goals chip outside the chat store's provider** (beside `AgentChat`, not inside it) wires `initialGoals` of
  `useConversationOptimisationGoals` from `onNewConversation(conversationId, started)` (`started.optimisationGoals`),
  for that conversation only (web README, "Goals before the conversation exists"); without it the chip shows nothing
  until the goals read answers, as before. A chip inside the provider needs nothing.
- **Web: a "new conversation" from an empty chat** (the id stays null) resets nothing by itself: the host's
  new-chat action calls `resetGoals()` of `useStartOptimisationGoals` there.
- **No breaking change.** PHP: every changed public or protected method keeps its signature and now delegates to a new
  `…OfRun()` / `…OnModel()` / `…OfCallingModel()` variant, which the package's own callers use; a subclass that
  overrides one of the old methods (`AIConversation::findEffectiveModelHasVision()`,
  `findVisionCapableSkillNames()` for the offer and the delegation rail, `findSkillNamesWithheldFromModel()`,
  `putDelegationModelTiersIntoOfferedToolsInputs()`, `AgentAdvisorConsultationsService::isAdvisorOfferedToConversation()`
  in the offer, `refuseConsultationOutsideLimits()` in `consultAdvisor`) is no longer reached on those paths and moves
  its override to the new variant. Web: `onNewConversation`'s second argument is optional and a one-argument callback
  still fits; `reportStartFailed` is optional on a host's own `AgentChatStartOptimisationGoalsSource`;
  `AgentsChatState` gained the field `startedOptimisationGoals` (a host that builds a whole state object by hand, not
  from `INITIAL_AGENTS_CHAT_STATE`, adds it).

## 2.15.0

- **feat: a start answers the whole goals state.** Beside `optimisationGoals` the start's answer carries
  `conversationOptimisationGoals`, `defaultOptimisationGoals` and `mayChangeOptimisationGoals`
  (`AIConversationStartWithMessagePostResponseDto`, filled by `AgentConversationStartTrait::addOptimisationGoalsStateToStartedResponse()`),
  what the goals route answers, so a client shows the new conversation's goals without a second read.
- **feat(web): `StartedConversation.optimisationGoals`.** The answer of `startConversation` carries the goals that apply,
  mapped with `mapWireConversationOptimisationGoals` (absent from a server before 2.14.0 or a binding that does not
  answer them; from a 2.14.0 server only `goals` is filled, the conversation's and the default goals stay empty and
  `mayChange` false).
- **feat(web): `useStartOptimisationGoals` holds the goals before a conversation exists.** It keeps the choice for one
  start (`chosenGoals`, `chooseGoals`, `resetGoals`), feeds `AgentChat`'s `startOptimisationGoalsSource`; the start that reads it takes
  the choice, and it goes back to the host's default when the shown conversation changes (a new conversation): a host
  needs no holder of its own.
- **feat(web): `findAgentComposerRowElement`.** The composer row an element sits in (the closest ancestor with
  `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else its parent), exported so a host anchors a layer of its own chip at the row.
- **docs(web): `startConversation` no longer says 403.** A start never fails because of goals: the server ignores them
  for an account without the right and answers the goals that apply.

## 2.14.0

- **fix: a document with drawn pictures preloads Agent.ImageGeneration beside the document skill.** Each preload pass
  picks one skill, so an order for illustrations, a picture per card or a cover got the document skill only, and every
  such run drew its pictures in SVG and failed (every run that had the picture skill made pictures). A root names the
  skills it is a companion of (frontmatter `companionOf`, `AISkill::$companionOf`); at the end of a turn's preload
  chain the deepest pick with an offered companion that is not loaded gets one companion pass
  (`AgentSkillPreloadDecisionsService::decideCompanionSkillPreload()`, subject `companion:<pick>`), and a pick loads it
  beside. Agent.ImageGeneration is the companion of `Agent.Sandbox.Documents`, `Agent.Sandbox.Pptx` and
  `Agent.Sandbox.Pdf`. The question builder and the follow-up request are separate override points now
  (`buildSkillPreloadQuestionOverSkillNames()`, `askAndApplySkillPreloadFollowUpQuestion()`).
- **fix: `app:agent:eval-suite` checks `expect.performance.lowerThanCase`.** Each case runs in a child process of its
  own, so the comparison between two cases never ran in the suite. The suite now applies the comparisons once all rows
  of a run (one model in one flavor) are in, on the means over the repetitions of `--repeat`
  (`AgentEvalPerformanceComparison::applyComparisonsOfFixturesToRows()`), prints one line per figure under
  "comparisons between cases" (`AgentEvalSuiteRecordRun::$performanceComparisonLines`, `performanceComparisons` in
  `_suite.json`) and fails the case, and with it the suite, when a figure is not lower.
- **fix: the advisor is offered only to a model below it.** On the advisor's own model (or a tier at or above the
  advisor's) Agent.Advisor is left out of the offer (offer step `modelWithheld`,
  `AISkillOfferRestrictions::$modelWithheldSkillNames`, `AgentAdvisorConsultationsService::isAdvisorOfferedToModel()`),
  `FINAL_CHECK_FACT` is not shown and a direct `consultAdvisor` call is refused: a run on the advisor's model asked
  itself two or three times per run, about a minute each.
- **fix: `consultAdvisor` reads fresh check renders of the workspace.** A path such as `work/<conversation>/chk-1.png`
  (written by a shell step, not saved to the drive yet) is read in the live workspace through the new port
  `AgentWorkspacePictureReader` (`AgentWorkspacePicturesService`; mgamadeus/ddd-agent-sandbox ships the reader): first
  for `work/…`, `/workspace/…`, `drive/work/…`, else when the drive does not hold the path. It answered "not found"
  for files `showFiles` listed a step later.
- **fix: only answered consultations count against the 3 per turn**
  (`AgentAdvisorConsultationsService::ANSWERED_CONSULTATION_MARK`); a refused or failed call ("Nothing was asked",
  unreadable pictures) no longer uses one up.
- **fix: the repeat guard no longer refuses a look at a rewritten check picture.** A read counts its identical calls
  only since the last change between them (`AIConversationToolCallHistory::countCallsWithSignatureSinceLastChange()`):
  a shell step, a file write or a generation between two identical looks starts the count again, so render → look →
  fix → render → look on fixed names is never refused (a run was refused at the third look and delivered unchecked).
  Identical looks with nothing between them are refused as before.
- **fix: fewer steps around a picture set.** A set in a folder the model named ends with
  `DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE` (the pictures are at the paths its start named, no copy)
  instead of the `copyFiles` line that contradicted the start text and cost a copy and a read step;
  `AgentImageGenerationMCPPackage::IMAGE_SET_WAVE_DIRECTION` asks to write the build script in the same step and never
  to run the build or poll before the set ended.
- **fix: pictures the order asks for are generated pictures.** Agent.ImageGeneration's decision criteria name a
  document, cards or slides with pictures or illustrations (`generateImageSet`); `GOALS_RULE` and `FINAL_CHECK_FACT`
  say that drawn shapes are no pictures and a document without the generated pictures it was asked for is not done (a
  run on the FAST tier drew shapes with reportlab and reported done).
- **fix(web): the DriveFiles card marks shown files that were removed.** Files the store no longer answers are counted
  under the cards ("1 file shown here was removed, or you may not open it.", test id `drive-files-widget-removed`),
  and a failed open or download reads the card again, so a deleted file no longer dangles as a live row.
- **fix: the pictures of a set count in the run's cost.** A tool run (an item of a picture set, a background tool call)
  has no model call, and the cost its call booked was kept on an in-memory call only: the ledger had it, the run's
  `toolCostUsd` / `totalCostUsd`, the sub-agent run's cost and the turn cost cap did not (runs with 8 and 9 pictures
  reported 0). The executed call is now written as a completed tool-call row of the child before its verdict, with its
  `executionCosts` (both tries of a retried call), so each picture counts once everywhere the child's cost is read. The
  child shows one tool-call row more; its verdict is unchanged.
- **feat: goals at conversation start.** The start route takes `optimisationGoals`
  (`AIConversationStartWithMessagePostRequestDto::$optimisationGoals`): the new conversation is created with them, so
  its first answer already runs under them. A start never fails because of goals: for an account without the right
  `setOptimisationGoals` (the access hook throws) they are ignored, the conversation runs on the host's default and
  nothing of them is stored; a value that is no goal is dropped. The response names the goals that apply
  (`AIConversationStartWithMessagePostResponseDto::$optimisationGoals`). The goals route itself keeps its 403. The access hook
  `throwForbiddenUnlessOptimisationGoalsChangeAllowed()` moved into `AgentConversationControllerHooksTrait` (same
  signature; an application's override keeps working), so the start and the goals route share it.
- **feat(web): goals control primitives that fit a host.** `useConversationOptimisationGoals`: `changeGoals` shows the
  chosen goals at once, serialises changes in a row, rolls back and rejects on failure. `AgentOptimisationGoalsPicker`:
  `buttonProps` and `isSheetRow` (`data-agents-sheet-row`, AgentSheet's arrow keys). `useIsAgentComposerRowNarrow` and
  `AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH` (640) for a goals chip beside the model chip. The start sends
  `optimisationGoals` (`startConversation` request; `AgentChat`'s `startOptimisationGoalsSource`). The README shows a
  host client of its own with `mapWireConversationOptimisationGoals`. Translator hints for the goal texts and the
  DriveFiles removed line (`src/provider/i18n-hints.json`, manifest field `hint`).

## 2.13.0

### Host / operator

- **Floors unchanged:** `mgamadeus/ddd` `^4.4`, `mgamadeus/ddd-ai` `^4.4`. Core's document text extraction is used
  once the installed Core has it (mgamadeus/ddd 4.5 on); no floor raise for it in this release.
- **No schema step, no new setting, right, route, cron or command.** The match fields of `AgentDriveFile` are no
  columns; the goals keep riding the `runSettings` JSON column.
- **No breaking change.** No public or protected signature changed; the additions are new methods, properties and
  constants, and one new basic question on `ConversationSignalSource` with its default in
  `ConversationSignalSourceDefaultAnswers` (every signal source enum uses that trait; the registry refuses one
  without it). Behaviour a host may notice:
  - a host that overrides the own readers of `AgentDocumentTextExtractionService` (`extractWordText()`,
    `readSheetText()`, `extractPdfText()`, …) returns false from `isCoreDocumentTextExtractionUsed()` before it
    installs mgamadeus/ddd 4.5, or its overrides stop being called for every document but a mail;
  - `generateImageSet` with a `folder` that already holds a file of one of its names (case ignored) is refused before
    anything is painted; `generateImages` / `generateImageSet` into a named folder without an output format store png;
  - every write of an `AIConversation` that includes `runSettings` reads the stored column once first (keeps newer
    goals); `optimisationGoalsSetAt` now carries microseconds (older values compare correctly);
  - a store with a content index (mgamadeus/ddd-clouddrive with the drive service's content search) shows the matched
    passage on `findFiles` hits; nothing to configure here.
- **Web:** no API change; `useConversationOptimisationGoals` and `useConversationHistory` drop late answers of a view
  no longer shown, and `isLoading` of the goals hook no longer stays true after a switch away during a change.

- **feat: a signal source may keep each text while it waits.** New basic question
  `ConversationSignalSource::keepsEachTextWhileWaiting()` (default false in `ConversationSignalSourceDefaultAnswers`):
  while a turn runs, a waiting row of such a source takes a new signal only when its text is the same
  (`AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal()`); each different text stays its own row. Before,
  every source a running turn picks up kept only the newest text, so a second fact of the same source replaced the
  first before the model read it (two locked file versions of mgamadeus/ddd-clouddrive: the first note was lost and
  noted again on the next feed page). An enum that uses the trait gets the default; nothing changes for existing
  sources.
- **feat: findFiles shows how a content search found a file.** A hit carries `AgentDriveFile::$matchedBy`,
  `$matchedPassage` and `$matchedPage` (set by a store with a content index, ddd-clouddrive with the drive service's
  content search); its line ends `matched by meaning, p. 3: "…"` / `words found: "…"`
  (`AgentDriveFile::buildMatchLine()`, shortened, quoted as data). The tool's description says words also search the
  text by meaning. Nothing for hosts to do.
- **refactor: document text is read by Core where Core has it.** `AgentDocumentTextExtractionService` hands every
  document but a mail to Core's `DocumentTextExtractionService` (mgamadeus/ddd 4.5 on) with the limits of
  `AI.documents`; same result, same cache key, public and protected signatures unchanged. With an older Core, or a host
  whose `isCoreDocumentTextExtractionUsed()` returns false (a host that overrides the own readers such as
  `extractWordText()`), the own readers run as before. The Core floor is raised at a later release.
- **fix: a picture set's contact sheet is bound to the turn its end opens.** The tiles stayed in the worker when the
  resume of the set's end opened no turn there and could open a much later turn of the parent. Whatever the turn the
  set's end opens does not take is dropped right after the resume, and a set run that breaks off keeps no tiles
  (`AgentToolRunSetsService::dropContactSheetOfSet()`).
- **fix: the release path marks a replayed signal only while its text is the one it replayed.**
  `AIConversationMessagesService::markSignalHandedOverByAReplayRowUnlessItsTextChanged()` (compare and set on the loaded
  text and on the row still waiting) replaces the unconditional mark in
  `AIConversationTurnSignalsService::replaySignalsThatArrivedAfterTheLastModelCall()`: a text an injection merged in
  after the load is no longer lost; the row stays waiting and the turn re-fires for it.
- **fix: the paths a picture set announces at its start hold.** A named folder's pictures are asked for as
  `AgentImageGenerationService::PICTURE_EXTENSION_IN_NAMED_FOLDER` (png) when the call names no format, and a set whose
  folder already holds one of its names is refused before anything is painted, naming those files
  (`AgentImageGenerationMCPPackage::findTakenPictureNamesOfSet()`); no picture gets ` (2)` silently any more.
- **fix: a goals change during a running turn is no longer written back.** The goals are written alone (the
  three goal keys of the stored run settings, one atomic JSON update on MariaDB and PostgreSQL), and every write of the
  whole run settings (a turn start) keeps goals stored after its copy was loaded
  (`RunSettings::takeNewerOptimisationGoalsFrom()`, `DBAIConversation::keepNewerStoredOptimisationGoals()`; the newer
  `optimisationGoalsSetAt` wins, now with microseconds).
- **fix(web): `useConversationOptimisationGoals` drops a change's answer that arrives after another conversation is
  shown** (it stored the old conversation's goals as the shown one's); its `isLoading` no longer stays true when the view switches
  to no conversation while a change runs.
- **fix(web): `useConversationHistory` no longer flashes an empty history on a filter switch A → B → A before B
  answered**: the rows of the filter that answered last stay (shown only while it is the current filter), B's late
  answer is dropped.

## 2.12.0

### Host / operator

- **Floors raised:** `mgamadeus/ddd` `^4.4` (was `^4.2.0`; the busy-service refusal uses Core's
  `ServiceUnavailableException` with its retry hint), `mgamadeus/ddd-ai` `^4.4` (the passage rerank
  `AIPassageRerankService`; the picture set's concurrent calls `AIImageGenerationService::startImageCall()`). Update
  the three together; a host on mgamadeus/ddd-agent-sandbox moves it with this release as usual.
- **No schema step.** The new record fields ride existing JSON columns, the status value `REPLAYED` fits the existing
  `status` column.
- **No breaking change.** No public or protected signature changed. Behaviour a host may notice:
  - the pictures of one `generateImageSet` call run inside ONE worker message: `AI.concurrency.maxConcurrentToolRuns`
    is then the number of provider calls that one process runs at once, not the turn workers they take;
  - a sub-agent may call `generateImageSet`; `delegate` with `toolName: generateImageSet` is refused (call it directly);
  - `showFiles` no longer waits for a pending malware scan; a version above the drive's scan limit is named at once;
  - the search's rerank runs through ddd-ai's `AIPassageRerankService`: an application that subclassed
    `ArgusSearchRerank` (deprecated) or overrode `SemanticSearchService::findCachedRerankVerdict()`,
    `storeRerankVerdict()` or `buildRerankVerdictCacheKey()` (deprecated, no longer called) subclasses
    `AIPassageRerankService` instead (`createPassageRerank()`, `getRerankVerdictCache()`); the prompt file
    `AI.Search.Rerank` now ships with ddd-ai, an application's own copy still overrides it; verdicts cached before the
    update are not read (one model call more per search for 600 s).
- **New settings (all optional; the defaults keep today's behaviour unless noted):**
  - `config/app/AI/optimisationGoals.php` (`AI.optimisationGoals.*`): `default` `[]` (no goal: nothing changes),
    `pictureQuality` `['COST' => 'low', 'SPEED' => 'medium', 'QUALITY' => 'high']`, `contactSheetAbove`
    `['COST' => 2, 'SPEED' => 2, 'QUALITY' => 6]`, `delegationDefaultTier` `['COST' => 'FAST', 'SPEED' => 'FAST']`,
    `fastMode` `['COST' => false, 'SPEED' => true]`, `oneHourPromptCache` `['COST' => false]`. A conversation under
    COST no longer asks for the fast tier when a person is present; map `fastMode` to keep it.
  - `config/app/AI/delegation.php` (`AI.delegation.*`): `modelTiers` `[]` (no tiers: every sub-agent on its parent's
    model), `defaultTier` `null`, `subAgentStartSeconds` `8`.
  - `config/app/AI/advisor.php` (`AI.advisor.*`): `modelName` `''` (the STRONG tier's model; neither set: the skill
    Agent.Advisor and `consultAdvisor` are not offered), `maxPictures` `8`, `maxConsultationsPerTurn` `3`,
    `maxBriefCharacters` `12000`. To offer the advisor: map the STRONG tier or set `modelName`.
  - `AI.agentImageGeneration.showsContactSheetAtSetEnd` `true` (a contact sheet of the set opens the turn of its end).
- **New right:** `setOptimisationGoals` (`AgentAccountRights::SET_OPTIMISATION_GOALS`), mapped to the superadmins in
  the package's `config/app/AI/accountRights.php`. An application with its own `accountRights.php` (it replaces the
  package's file whole) adds the right with the roles that may set goals; without it nobody sets goals per
  conversation. The advisor needs no right.
- **New route (optional):** mount `AgentConversationOptimisationGoalsTrait` on the chat controller (`GET` / `POST
  …/{id}/optimisationGoals`, hook `throwForbiddenUnlessOptimisationGoalsChangeAllowed()`); web: pass
  `hasOptimisationGoalsRoute: true` to the HTTP client and place `AgentOptimisationGoalsPicker` or an own control on
  `useConversationOptimisationGoals`.
- **Console:** `app:agent:chat --reasoning-effort low|medium|high|inherit`; `app:agent:run-report` gains the columns
  `tool $` and `total $`; `app:agent:cache-diff` names the row of the first difference; `app:agent:check-installation`
  gains the check `delegationModelTiers` (run it after mapping tiers).
- **Evaluation:** `expect.performance` takes `maxToolCostUsd`, `maxTotalCostUsd`, `maxTopTierCostShare` and
  `lowerThanCase`; a case takes `optimisationGoals`; the advisor's cost is its own part of a run
  (`AgentEvalRunCosts::$advisorCostUsd`).

- feat(agent): **the advisor — `consultAdvisor` asks a stronger model once.** New skill Agent.Advisor
  (`AISkill::AGENT_ADVISOR`, package `AgentAdvisorMCPPackage`): one synchronous call without tools on
  `AI.advisor.modelName`, else the STRONG tier of `AI.delegation.modelTiers`, with the agent's brief and up to 8
  pictures (references or drive paths, resolved like `viewImages`); the answer comes back whole as the tool's result
  (`delegate` is asynchronous and cuts at 8,000 characters). For hard decisions, plans and prompts of large jobs, and
  the final check of produced work on a cheap model or under COST. Limits in `config/app/AI/advisor.php` (8 pictures,
  3 per turn, 12,000 characters). The cost is booked under `AI.AGENT.CONSULT.ADVISOR`, lands on the tool call's
  execution costs (turn cost and its brake) and shows as its own part of an evaluation run
  (`AgentEvalRunCosts::$advisorCostUsd`). Classes `AgentAdvisorConsultationsService`, `AgentAdvisorConsultation`,
  `ArgusAgentAdvisorConsultation`, `AgentAdvisorConsultRequestDto`; prompt `AI.Agent.AdvisorConsultation`. Replaces
  the unreleased `finalCheck` argument of `delegate` (removed): a sub-agent never runs above its parent; up is the
  advisor. **Host:** nothing to do where the STRONG tier is mapped; without tiers set `AI.advisor.modelName` to offer
  it.

- feat(images): **the model keeps its steps while a picture set runs.** A root's step that starts a set of model-less
  tool runs no longer parks the turn behind a platform `wait_for_sub_agents` row
  (`AIConversationDelegationSpawnService::runsToolRunSetWithoutParking()`, `isSetOfToolRunsThatRunInOneMessage()`,
  `AgentRun::$startedToolRunSetInThisTurn`): the next step is a model call, the model writes the work that does not
  need the pictures and ends the wave with `wait_for_sub_agents` (now offered after such a step and accepted on the
  owner's turn while the set runs: `WaitForSubAgentsTool::answerCallWhileToolRunSetsRun()`,
  `DelegationSubAgentRecords::getUnfinishedItemsOfSetsThatWake()`) or with its answer. The set's end reaches a running
  turn as a waiting signal (once); an ended turn is woken once. Two sets started together wake once, when both ended
  (`DelegationSubAgentRecord::holdsItsWakeForUnfinishedWork()`, `isItemOfSetThatWakesOnce()`). Model-led sub-agents and
  a sub-agent's own set park as before.
- feat(images): **`generateImageSet` and `generateImages` take a `folder`** of the own drive: each picture lands there as
  exactly `<label>.png` (a label used twice in a set gets ` (2)`), the start result names every path, so no copy is
  needed afterwards (`AgentImageGenerationService::runImageCallIntoFolder()`, `normalizeFolderOfPictures()`,
  `buildExactFileBaseName()`; `AgentImageGenerationMCPPackage::buildFreeFileNameOfSet()`, `buildPicturePathsOfSet()`).
  `runImageCall()` keeps its signature and naming.
- feat(images): **the set's end shows a contact sheet.** The turn a set's end opens in the set run's process starts
  with ONE platform `viewImages` row carrying the sheet of the set's pictures (tiles cut from the bytes at hand,
  `AgentContactSheetService`, at most 36; `AgentToolRunSetsService::appendContactSheetOfEndedSets()`); setting
  `AI.agentImageGeneration.showsContactSheetAtSetEnd` (true).
- fix(images): **the set's start result, `Agent.ImageGeneration` and the agent prompt no longer say "end this step"
  first**: "Use that minute: do now every part of the work that does not need the finished pictures … Do not view,
  copy or check anything of the set before it ended. When nothing else is left, end the step."
  (`AgentImageGenerationMCPPackage::buildImageSetStartText()`, `IMAGE_SET_WAVE_DIRECTION`).
- feat(console): **`app:agent:chat --reasoning-effort low|medium|high`**: a fixed effort for every model call of the
  run, as the eval arm `--reasoning-effort`, stored as the run-settings row `fixedReasoningEffort` (`inherit` clears it;
  `AgentChatCommand::readFixedReasoningEffortOption()`).

- refactor(search): **`SemanticSearchService::rerankTextIndices()` delegates to ddd-ai's
  `AIPassageRerankService::rerankPassageIndices()`** (op `ArgusPassageRerank`): same model, effort, provider routing,
  budget exemption, 40 candidates of 400 characters, verdict cache of 600 s and failure fallback; the signature and the
  constants stay. Needs mgamadeus/ddd-ai with `AIPassageRerankService` (floor `^4.4`). The prompt `AI.Search.Rerank`
  now ships with ddd-ai (this package's copy is removed; an application's own copy still overrides it). The cached
  verdicts live under ddd-ai's key prefix (`findCachedRerankVerdict()`, `storeRerankVerdict()`,
  `buildRerankVerdictCacheKey()` are deprecated and no longer read). `ArgusSearchRerank` is deprecated (kept for the
  raw-verdict probe of `app:ai:search:inspect`): an application that subclassed it to change the search's rerank
  subclasses `AIPassageRerankService` and overrides `createPassageRerank()` instead.

- feat(agent): **the optimisation goals steer the fast tier and the cache lifetime.** New goal maps
  `AI.optimisationGoals.fastMode` (default COST false, SPEED true; replaces "a person is present or the purpose asks"
  where a goal decides) and `AI.optimisationGoals.oneHourPromptCache` (default COST false: a Claude turn that offers
  `delegate` keeps the 5-minute write instead of the one-hour one at 2× the input rate). Both decide at a turn's or
  call's start only. The goal and tier names share ddd-ai's vocabulary (`AgentOptimisationGoal::MODEL_OBJECTIVE_BY_GOAL`,
  `AgentDelegationModelTier::AGENT_TIER_BY_TIER`: CAPABILITY, CHEAP, STANDARD and PREMIUM are read as QUALITY, FAST,
  BALANCED and STRONG). **Host:** a conversation under COST no longer asks for the fast tier when a person is present;
  map `fastMode` to keep it.
- feat(images): **the pictures of a set run in ONE worker message, up to `maxConcurrentToolRuns` provider calls at
  once.** Before, each item of `generateImageSet` was its own message on the turn transport: with 4 turn workers 4
  pictures ran at once (35 pictures took 186 s) and the parent's wake queued behind them. Now the resume of an item
  runs the whole set (`AgentToolRunSetsService::runToolRunSet()`): it claims every admitted item (the claim is the
  lease), starts all their calls (`AgentImageGenerationService::startImageCallAheadOfToolRun()`, ddd-ai
  `AIImageGenerationService::startImageCall()`) and drives each item's normal turn as its call settles
  (`AIConversationAgentService::resumeConversationUnderHeldClaim()`): per-item record, one line, cost, file sink and
  gallery as before; the files are stored one after the other. A failed call is tried once more without holding the
  others; the admission dispatches one resume per set; after the set's end the parent's turn runs in the same message.
  A crashed run leaves its items RUNNING; the reaper's stale-claim pass resumes one and the set run takes them all
  (`AgentToolRunSet`, `AgentToolRunSetItem`, `AgentImageCallAhead`, `AgentImageGenerationService::canStartToolRunAhead()`,
  `findImageCallStartedAhead()`, `takeImageCallStartedAhead()`, `forgetImageCallStartedAhead()`,
  `waitForImageCallsStartedAhead()`, `buildRequestOfGenerateImagesArguments()`; overridable
  `AIConversationAgentService::driveConversationUnderClaim()`). `maxConcurrentToolRuns` is, for a set, the number of
  provider calls one process runs at once.
- feat(images): **a sub-agent may call `generateImageSet`** (before: refused). Only a set of model-less tool runs
  passes the one-level rule (`AIConversationDelegationSpawnService::allowsDelegationChildToStartToolRunSet()`); the
  sub-agent is woken at the set's end as a root is, the gallery shows in the owner's chat
  (`AIConversationSubAgentPicturesGalleryService::findOwnerChatConversationOfSet()`). A document builder started beside
  the set can do the final compile.
- fix(delegation): **exactly one row carries a set's summary** ("Set of `generateImageSet` ended: …"). The notifier
  that finds the set ended claims the summary on the set's first `delegate` row
  (`AIConversationMessagesService::claimSetEndReportOfRequest()`, `SET_END_REPORTED_AT_KEY`); one that loses the claim
  writes its item line alone (`DelegationRunEndNotification::removeSetSummaryLine()`). Before, two last ends close
  together could both write it.
- fix(delegation): **`delegate` with `toolName: generateImageSet` is refused with "call generateImageSet yourself,
  directly, not through delegate … Nothing was generated."** — never again "call generateImages once per picture" (a
  field run then started 25 single-picture delegations and lost the set's shared description and its one wake). A tool
  that fans out by itself declares `#[MCPToolStartsToolRunsOfItsOwn]` (`AgentDelegationToolRunTask::callsToolThatStartsToolRunsOfItsOwn()`,
  `DelegationSubAgentRefusal::forToolThatStartsToolRunsOfItsOwn()`); `delegate`'s description says such a tool is
  called directly. A model-led sub-agent calls `generateImageSet` directly (see above).
- prompts: `Agentic.md` "Many separate outputs" and the skill `Agent.ImageGeneration`: plan and picture descriptions
  first, then start the set AND the work that does not need it (the document builder, the texts) in ONE step — no idle
  waiting; after the set only put the pictures in, look once, answer. The set's start result says the same. The eval
  template `Agent.ImageGeneration.json` allows 180 s wall time (was 360).
- Requires ddd-ai with `AIImageGenerationService::startImageCall()` (the release after 4.2.0).

- feat(agent): **optimisation goals — a conversation runs for cost, quality or speed.** An ordered list of
  `COST`, `QUALITY`, `SPEED` (`AgentOptimisationGoal`, `AgentOptimisationGoals`) per conversation, in its run settings
  (`RunSettings::$optimisationGoals` with who and when; no schema step), else the host's default
  `AI.optimisationGoals.default` (`config/app/AI/optimisationGoals.php`, `AgentOptimisationGoalSettings`; empty: no
  change). Only an account holding the new right `setOptimisationGoals` (`AgentAccountRights::SET_OPTIMISATION_GOALS`)
  sets them, through the new trait `AgentConversationOptimisationGoalsTrait` (`GET` / `POST …/{id}/optimisationGoals`,
  access hook `throwForbiddenUnlessOptimisationGoalsChangeAllowed()`); delegated children inherit the parent's goals.
  **What the model reads:** per call in the tail (`AgentModelInputTailEntry::KIND_OPTIMISATION_GOALS`): "Optimise this
  conversation for: speed, then cost." and the rule `AgentOptimisationGoalsService::GOALS_RULE` — for cost the pictures
  first (picture quality, one picture per item, no re-make without a flaw), then the cheapest delegation tier; for speed
  one step for everything independent, contact sheets, one render; for quality the best tier and a closer look — with
  the price of a new picture per quality at the default picture model, which also stands below the tier prices in
  `delegate`'s facts. **What the goals pick in code** (maps per goal, the most important goal a map covers decides):
  the picture quality of `generateImages` / `editImage` without one (`pictureQuality`: COST low, SPEED medium, QUALITY
  high), the contact-sheet threshold of `viewImages` (`contactSheetAbove`), the tier of a sub-agent without one
  (`delegationDefaultTier`: COST and SPEED `FAST`, only when mapped in `AI.delegation.modelTiers`).
  **Web:** `getConversationOptimisationGoals` / `changeConversationOptimisationGoals` with `hasOptimisationGoalsRoute`,
  the hook `useConversationOptimisationGoals` and the unstyled primitive `AgentOptimisationGoalsPicker` (mounted
  nowhere). **Evaluation:** a case sets `optimisationGoals`; `expect.performance.lowerThanCase`
  (`AgentEvalPerformanceComparison`) compares two cases of one run; the template pair
  `Agent.ImageGeneration.OptimisationGoals.json` runs the picture job under COST (lower model cost and top-tier share)
  and SPEED (lower wall time).
  **Completeness:** COST never trades away completeness. A model below the highest tier reads `FINAL_CHECK_FACT` in
  `delegate`'s facts (the final check goes to `consultAdvisor` while it is offered). `Agentic.md` (completion
  contract) and `Agent.ImageGeneration`: a missing input (picture, font, file) ends a build with an error, never a
  placeholder, and the result is checked before "done".
  **Host steps (optional; without them nothing changes):**
  - Map the right in `config/app/AI/accountRights.php` (the package maps it to the superadmins; an application with
    its own file adds `AgentAccountRights::SET_OPTIMISATION_GOALS => [<roles>]`, e.g. the roles of its model picker).
  - Set a default for everybody else in `config/app/AI/optimisationGoals.php`, e.g. `'default' => ['QUALITY']`;
    change the maps there when the defaults do not fit.
  - Mount `AgentConversationOptimisationGoalsTrait` on the chat controller and pass `hasOptimisationGoalsRoute: true`
    to the HTTP client; place `AgentOptimisationGoalsPicker` (or an own control on `useConversationOptimisationGoals`)
    beside the model picker once a design exists.
- fix(loop): **end texts never read as "reply now" while the task is unfinished.** `wait_for_sub_agents` with every
  run already ended answers `WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT` ("Do not wait any longer: every
  result is in the notifications. Go on with the task with them; …") and the next step keeps its tools. The picture
  tools' results and the picture-set gallery line say "Go on with the task", and how pictures reach a document:
  `copyFiles` into `work/<task>/`, only the finished document goes to `out/`
  (`AgentImageGenerationMCPPackage::USE_IN_A_DOCUMENT_NOTE`; the set summary's copy line targets `work/<task>/`).
- fix(tools): **a list or object sent as JSON text is that list or object, for every tool**
  (`MCPToolJsonTextArguments`): a string holding a JSON array or object, sent for an array-, object- or
  framework-object-typed request property or method parameter, is decoded before the hydration. `set_task_status`
  uses the same rule. A string property keeps its text; the framework's HTTP hydration is unchanged.
- fix(delegation): a picture still in the drive's malware scan is named by its id in the run-end line at once
  (`drive/29171 (in the scan, readable in a moment)`, `DelegationRunEndNotification::IN_THE_SCAN_NOTE`), never
  "nothing to show yet".
- fix(files): `showFiles` of a file still `pending scan` gets a platform note the model does not pass on to the owner.
  A file whose newest version is above the drive's scan limit reads `above the scan limit` with the store's sentence
  (`AgentDriveFile::STATE_ABOVE_SCAN_LIMIT`, `AgentDriveFile::$stateNote`): the version stays locked, the owner keeps
  the one before, and showFiles says the task is not done until a smaller file is saved.
- fix(cache): ends that landed during the turn's last model call (the call of an interim owner reply) are marked
  handed over when the release path replays them, so the next turn sends each sub-agent or background-job end once.
- feat(observability): `app:agent:run-report` shows `tool $` (what tool calls booked: pictures, priced tools) and
  `total $` at the end of the run table with Σ / Ø; eval figures carry `toolCostUsd` and `totalCostUsd`, the suite
  printout a `cost: model · tools · total` line, and `expect.performance` takes `maxToolCostUsd` and
  `maxTotalCostUsd` beside `maxModelCostUsd` and `maxCostUsd`.

- feat(delegation): **the strong model hands execution to cheaper, faster models itself — delegation tiers.**
  `delegate` (and each item of `parallelTasks`; a `tier` beside it applies to every item without one) takes an
  optional `tier`: `FAST`, `BALANCED` or `STRONG` (`AgentDelegationModelTier`), never a model name. The host maps the
  tiers to models of its own list; the spawn pins the tier's model as the child's model through the same path as a
  tool's `delegationModelName` (`AgentDelegationModelTiersService::chooseModelOfSubAgent()`,
  `AIConversationDelegationSpawnService::chooseModelOfSubAgentRequest()`). A child never runs above its parent: a tier
  above the parent's (by rank, or by catalog price when the parent's model is mapped to no tier) runs on the parent's
  model, and so do an unknown or unmapped tier, a model the catalog does not know or offers to no agent, and a blind
  model for a task whose skills need pictures — each with a note at the end of the spawn answer. A tool's pinned model
  wins over every tier. The sub-agent's record shows its model and tier (`DelegationSubAgentRecord::$modelName`,
  `$modelTier`, `$modelTierNote`; the operator head line), the trace event `turn.subAgent.modelTier` the choice; every
  row of the tree keeps its own model's cost, so the tree's sums stay right.
  **What the model reads:** `delegate`'s description always carries the division of work
  (`DelegateTool::DIVISION_OF_WORK_RULE`: judgement — what to make, style, acceptance, the final look — stays with the
  model; execution with a clear, complete specification goes to a sub-agent, started with the slow parts, when the
  saved work outweighs a start; cost is a valid reason); with tiers also `DelegateTool::TIER_RULE`, the `tier` enum and
  the facts of `AgentDelegationModelTiersService::buildModelTierFactsText()` (its own tier, each tier's price and speed
  against its own model from the catalog, the default, the cap, the start cost of a sub-agent). Rule 5 of
  `Agentic.md` says the same; the skill `Agent.Model` now forbids only switching the own conversation's model and names
  cost as a valid reason to delegate. The prompt file is part of the base prompt's cache key (no build-format bump);
  the `delegate` schema changes its bytes once (the rule), and again only when a host maps tiers.
  **Evaluation:** the run figures carry the model cost per model and per tier and the share of the root's model
  (`AgentEvalRunFigures::$modelCostUsdByModelName`, `$modelCostUsdByTier`, `$topTierCostShare`);
  `expect.performance.maxTopTierCostShare` bounds the share. The picture-job template
  (`Agent.ImageGeneration.json` of the tools skill) sets `maxTopTierCostShare` 0.5.
  **Host steps (optional; without them nothing changes):**
  - Map the tiers in `config/app/AI/delegation.php` (per key, a stage file may change them):
    ```php
    return [
        'modelTiers' => ['FAST' => '<small model>', 'BALANCED' => '<mid model>', 'STRONG' => '<top model>'],
        'defaultTier' => null,          // e.g. 'FAST': the tier of a sub-agent that names none; null = the parent's model
        'subAgentStartSeconds' => 8,    // the start cost of a sub-agent the model is told
    ];
    ```
    Use models of the catalog that are offered to agents, the cheapest on `FAST`; a tier may be left out.
  - Run `app:agent:check-installation`: the check `delegationModelTiers` warns about an unknown tier, a model the
    catalog does not know or offers to no agent, a lower tier priced above a higher one and an unmapped default tier.
  - A host evaluation that copies the picture-job template keeps `maxTopTierCostShare` only with tiers mapped.
  No schema step: the record's new fields ride the existing JSON column and are stored only when set.

- fix(tools): **a busy service no longer reads as "an internal error … will most likely fail again".** A tool call
  that ends in a Core `ServiceUnavailableException` carrying a retry hint (`Retry-After`) — thrown or in its previous
  chain, e.g. ddd-clouddrive's "The drive is busy right now (no free slot …)" while a picture wave and the person's
  tile reads used the drive's slots — answers "a service it needs is busy right now — a temporary refusal, not an
  error of the arguments. Retry the same call in about N s; do not mark the work blocked for it. The service said: …"
  and is logged as a WARNING, not as an issue (`MCPToolExecutorService::findTransientServiceRefusal()`,
  `buildTransientServiceRefusalText()`, `logTransientToolFailure()`, `MAX_TRANSIENT_REFUSAL_CHAIN_DEPTH`,
  `MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS`, `MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS`). Before, the agent's `shell` failed
  three times with the internal-error text, the model marked its plan blocked and ended the turn. A
  `ServiceUnavailableException` without the hint (a missing configuration) stays an internal error. A host that
  overrides `buildToolFailureText()` keeps its own text.
- feat(web): **a drive file card's thumbnail that failed to load is tried again** after 2, 5 and 10 s, the type tile
  shown meanwhile (`DRIVE_FILE_THUMBNAIL_RETRY_DELAYS_MS`); before, a 503 of a busy drive left the type tile for good.
  Host steps: none.
- fix(cache): **a signal that landed while a model call ran no longer rewrites the sent history after a reload.** A
  sub-agent run end is written by another process at the next free index — between the rows of the running step or
  after them — and the loop hands it to the model as ONE replay row at the tail. A process that loaded the rows later
  (a resumed or continued turn) rendered the original at its own index as well and split the step whose call rows it
  sat between: the history changed from that step on, the call read only the system prefix from the cache and the
  provider dropped the thinking blocks after it (measured in a picture-set turn: four calls re-wrote 46–55k tokens each,
  every one right after a FAILED `shell` call or a long one while run ends arrived). The hand-over now marks the
  originals it replayed `AIConversationMessage::STATUS_REPLAYED`
  (`AIConversationMessagesService::markSignalsHandedOverByAReplayRow()`), and the wire skips them
  (`AIConversationMessage::isSignalHandedOverByAReplayRow()`). A signal is replayed exactly once: one that a replay
  row above it already carries is marked read without a second replay row
  (`AIConversationMessagesService::findSignalIdsAlreadyCarriedByAReplayRow()`; measured: one set end replayed after
  each of three failed steps). Host steps: none; no schema step (the new status value `REPLAYED` fits the existing
  `status` column).
- fix(cache): **a picture result of the frozen Messages-API history keeps its picture.** The frozen rendering keeps a
  result whole although the token budget stubs it, but the picture resolution left its picture out (or brought it back
  a call later), which changed the sent history at that result
  (`AgentModelInput::$frozenToolResultsFromMessageIndex`, `AgentModelInput::keepsFullToolResultAt()`). Host steps: none.
- feat(observability): **`app:agent:cache-diff` names the row of the first difference** beside its wire position
  (`msg<position> (row <index>)`; `PromptCacheMessageDifference::$rowIndex`,
  `PromptCacheDiffReport::findRowIndexOfDifference()`): on the Messages API one message holds the blocks of many rows.
- fix(files): **the turn-end card leaves out the working files of a shown result.** When a card or a gallery of the
  turn showed a file inside `out/<folder>/`, every other file of that `out/<folder>/` subtree (resized pictures, the
  source beside the document) gets no card (`AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownFiles()`).
  Host steps: none.
- fix(plan): **`set_task_status` reads `updates` sent as the text of a JSON list** (a model that encoded the argument
  twice; `SetTaskStatusArguments::decodeUpdatesSentAsJsonText()`); the refusal of another value says to send a JSON
  array, not a string.
- fix(images): **the end of a picture set names how its pictures reach the workspace:** the exact `copyFiles` call over
  the set's folder (`DelegationRunEndNotification::buildCopyIntoWorkspaceLine()`), so the model no longer searches the
  sandbox's file system for them.
- fix(loop): **no checkpoint before the final text of a finished plan.** A worker chunk used up while the task plan of
  the turn has no open item takes one step more for the final text instead of yielding with a `TURN_CONTINUATION`
  signal (`AIConversationTurnBudget::deriveInvocationStepLimitForFinishedPlan()`); one model call less per such turn.
- feat(web): **`useConversationHistory()` changes rows in place and tells "not read" from "empty":**
  `updateConversation(id, patch)`, `removeConversations(ids)` (total and next page follow) and `hasAnswered`; after a
  change of `agentSpaceKey` or `agentSpaceKind` the rows of the earlier filter are never shown as the new filter's
  (`conversations` is empty until its first page answers). Backward compatible.
- feat(web): **`DriveFiles` cards draw the store's pictures of a picture.** `DriveFileCard` takes optional `tileUrl`
  and `previewUrl` (a drive that makes previews sends them, also for HEIC and SVG): the row's thumbnail falls back to
  `tileUrl`, and a picture the browser cannot show itself (by its original type) opens in the viewer as `previewUrl`.
  A card without them works as before.

## 2.11.0

Behaviour changes for hosts (no code change needed, but what the owner sees and what runs at once differ):
(1) eval-run conversations (`runSettings.evalRun`) are left out of the conversations list, its counts and the history
search by default — a host that shows them passes `includeEvalRunConversations=true`; (2)
`AI.concurrency.maxConcurrentSubAgents` now counts only the sub-agents with a model: the model-less tool runs (the items
of `generateImageSet`, a `delegate` tool run, background operations) have their own pool `maxConcurrentToolRuns`
(default 12), so a tree can run up to both caps at once — a host that lowered `maxConcurrentSubAgents` to throttle
picture waves sets `maxConcurrentToolRuns` instead; (3) a `generateImageSet` wave wakes the model once, at its last
picture's end (no interim reply per picture; an eval case that expected one wake per picture changes) —
`AI.agentImageGeneration.wakesModelPerPictureOfSet` true restores one wake per picture; (4) the turn-end card lists at
most 8 files and leaves out pictures an `ImageGallery` of the turn showed; (5) the Anthropic cache lifetime of a turn is
the one its first call chose (one hour only when that call offers `delegate`). Code steps: a host tool
carrying both `#[MCPToolParallelSafe]` and `#[MCPToolNotParallelSafe]` drops one; the host's text export translates the
collected pause report keys. No schema step.

- fix(search): **the search over all conversations answers the same conversations on every call, up to its limit.**
  Two causes: the rerank model's verdict differs call by call (and it prunes), and its window of 40 candidates was
  filled by one long chat repeating the word, so 3 conversations came back for a limit of 10. Now equal distances,
  keyword scores, fusion scores and times are ordered by the higher message id; the rerank window holds at most 4
  candidates of one conversation (`MAX_RERANK_CANDIDATES_PER_CONVERSATION`); a candidate holding every word of the
  query follows the verdict instead of being dropped; a parseable verdict is cached for 10 minutes under a hash of the
  query and the candidate texts (`RERANK_VERDICT_CACHE_TTL_SECONDS`). The node expansion of another account's
  conversation no longer loses its dialogue to tool rows of the same range. Host steps: none.
- feat(web): **`useConversationsSearch(enabled, { agentSpaceKey, agentSpaceKind })`** keeps the search to the list's
  filter and searches again when it changes (`UseConversationsSearchOptions`); without options as before.
- feat(web): **`useConversationHistory()` serves a host without anchored spaces:** `agentSpaceKey` (the space id) as
  filter, "show older" (`loadOlder()`, `hasOlder`, `isLoadingOlder`: the next page appended),
  `includeCountsByAgentSpaceKind` (default true). With a space filter, `countsByAgentSpace` / `countsByAgentSpaceKind`
  come from a second read without it (the counts of the whole history). The in-memory client lists every space for
  key 0 without a kind, as the HTTP binding. Host steps: none; a host's own history hook can go.
- feat(history): **eval-run conversations are left out of the history by default.** Conversations with
  `runSettings.evalRun` (the runs of `app:agent:eval-suite`, a seeded eval history included) no longer appear in the
  conversations list, its `totalCount`, `countsByAgentSpace`, `countsByAgentSpaceKind` or the search of a history
  filter, like the delegated ones; `includeEvalRunConversations=true` (list and search routes,
  `AgentSpaceConversationsFilter::$includeEvalRunConversations`, web `ConversationListQueryOptions`,
  `ConversationSearchOptions` and both hooks) brings them back. Behaviour change: a host that shows eval runs in its
  history passes the flag; no schema step.
- docs: **correction to 2.9.0:** `countsByAgentSpace` now follows the request's `filters` (since 2.9.0) — a host asking
  for counts on a filtered read gets counts of that filter only; request counts on the unfiltered history read.

- fix(cache): **the local situation changes only between turns.** It lives in the system content, and every inbound
  re-read it — a chunk's continuation, each sub-agent or picture run end: a changed text wrote the whole cached prefix
  again and made the provider drop the thinking blocks bound to the old one (measured after a checkpoint: 115k and
  107k written on two calls in a row, 27k read). `AIConversationsService::recordInboundMessageActivity()` (signature
  unchanged) stays the inbound that starts a turn; the new `recordInboundMessageActivityWithinTurn()` stamps the same
  without the refresh and serves the continuation, the run-end notifications and a signal the running turn takes over.
  Host steps: none (a host override of `recordInboundMessageActivity()` keeps working and is still called for turn
  starts).

- fix(cache): **a turn keeps one Anthropic cache lifetime from its first call to its last.** The first Anthropic call
  of a turn decides — one hour when it offers `delegate`, else the 5-minute default — and records it on its request
  snapshot (`RequestSnapshot::$promptCacheWriteTtl`); every later call of the turn, chunks included, writes the same.
  Before, the first call after a delegation wave switched to one hour and read nothing of the prefix the calls before
  had written (measured: 0 cached, 80k written, 49 s after a 44.5k write). Host steps: none.

- feat(images): **a picture set wakes the model once, when its last picture ended.** `generateImageSet` asks for
  `delegationResumesParentOnlyWhenAllEnded`: an end while another picture of the set still runs is written without
  resuming the parent, the last end resumes it and that turn reads every end at once — no interim owner reply between
  two pictures, no 80–104k re-read per picture. Setting `AI.agentImageGeneration.wakesModelPerPictureOfSet` (default
  false) restores one wake per picture; the per-run progress in the UI is unchanged. Host steps: none.

- feat(images): **one line per picture of a set, one summary at its end.** Each end of a set is one line (item,
  duration, file references, cost; or the failure) without the whole tool result or the "Still running" list; the
  set's last end adds one summary (made, failed, total cost, folder). The synthetic `delegate` rows carry only label,
  tool and producing tool. Measured before: about 1,400 context tokens per picture. Host steps: none.

- fix(images): **one gallery per picture set, shown before the model closes.** The set's own gallery is written before
  the summary that wakes the model, and the summary says the gallery with N pictures is ALREADY shown (the closing text
  promised a gallery that was on screen); a late picture is added to that gallery in place instead of a second one.
  Host steps: none.

- feat(delegation): **model-less tool runs get a concurrency cap of their own.** `AI.concurrency.maxConcurrentToolRuns`
  (default 12) admits the tool runs of a tree (the items of `generateImageSet`, a `delegate` tool run, background
  operations) apart from the sub-agents with a model (`maxConcurrentSubAgents`, 5); the retry of a failed picture call
  stays. Host steps: none; a host that tuned `maxConcurrentSubAgents` for picture waves sets the new key.

- fix(files): **the turn-end card no longer lists everything.** A picture an `ImageGallery` of the turn showed counts
  as shown, and the card lists at most 8 files (`AgentTurnDeliverablesService::MAX_FILES_IN_TURN_END_CARD`,
  `getMaxFilesInTurnEndCard()`) with a title naming how many more are in the drive
  (`TURN_END_FILES_CAPPED_TITLE_MESSAGE`). Host steps: none.

- fix(reports): **the pause report texts are listed for the text export.** The fixed lines of the pause report, the
  closing message, the pause footer, the stop reasons and the stall reply are the `MESSAGE` constants of
  `AgentRunReportTexts`, listed in `i18n/server-messages.json`; `ddd-server-messages collect` hands them to an
  application's text export. `AgentRunReport::STOP_REASON_*` and `AIConversationAgentService::STALL_GIVE_UP_REPLY`
  keep their names. Host steps: translate the collected keys.

- fix(tools): **a tool cannot declare both the parallel admission and the opt-out.** `#[MCPToolParallelSafe]` beside
  `#[MCPToolNotParallelSafe]` (method or package) made the tool fork, the admission reads the two as OR; the catalog
  build now throws (`MCPToolNotParallelSafe::throwWhenDeclaredBesideParallelSafe()`). Host steps: none unless a host
  tool carries both.

## 2.10.0

- feat(context): **finished picture calls shrink to one line after their turn.** A call of a tool declaring the new
  `#[MCPToolCompactedAfterTurn]` (`generateImages`, `generateImageSet`, `editImage`, `enhanceImage`,
  `removeBackground`) rides in later turns as `{"compacted":true}` and one result line (the tool and the file
  references it made); the running turn keeps its calls verbatim, the frozen Messages-API part is never rewritten.
  `app:agent:cache-diff` names the one rewrite `bulkCallCompacted`. Host steps: none; a host tool of the same kind
  may declare the attribute.

- feat(files): **`viewImages` shows many pictures as ONE numbered contact sheet.** More than 6 pictures (up to 36), or
  `layout: SHEET`, come back as one JPEG grid with a number under each tile (`AgentContactSheetService`); `layout:
  SEPARATE` keeps them one by one (at most 8). Checking 30 pictures is one image in the context. Settings
  `AI.fileSources.viewImages.contactSheetAbove` (6) and `maxPerContactSheet` (36). Host steps: none (Imagick, as for
  every picture).

- feat(eval): **cache re-writes are visible and an evaluation fails on its numbers.** `app:agent:cache-diff` shows per
  call the cache tokens written again although the call before had them cached (`re-write`, a summary line); the run
  figures carry `cacheWriteTokens`, `cacheRewrittenTokens` and `modelCostUsd` (the model calls alone). The case budget
  `expect.performance` gains `maxConversationWallSeconds`, `maxOutputTokens`, `maxCacheWriteTokens`,
  `maxCacheRewrittenTokens`, `maxModelCostUsd`. A template of the flashcards-PDF job (one turn, one `generateImageSet`
  call, the PDF shown, measured limits) ships in the tools skill. Host steps: none; copy the template to measure it.
- feat(plan): **a job of many deliverables gets its plan first.** The `needs_working_plan` question counts deliverables
  (a list of things to make, several sheets, one document built from many generated parts); the base prompt tells the
  agent to plan such a job first, start the slow parts as ONE wave and build the document as they arrive.
  `app:agent:decision-fixtures` runs `"site": "planDynamics"` fixtures; the package's regression fixture
  `tests/Fixtures/Decisions/PlanDynamics.Deliverables.json` expects P >= 0.80 for those jobs. Host steps: none; a host
  with its own base prompt adds the "Many separate outputs" rule.

## 2.9.0

- feat(images): **a picture set the reply cannot pay is refused before it starts.** `generateImageSet` prices the
  whole set (pictures × the estimated price of one) against the turn's cost brake minus its spend; over it, nothing
  is generated and the refusal names how many pictures fit. Host steps: none.

- feat(cache): **no cache expiry while a turn waits for its sub-agents.** The Anthropic calls of a turn that started
  sub-agents write their cache entries with `ttl: "1h"`; the wait for a picture wave outlasted the 5-minute default
  and every later step wrote the prefix again. Setting `AI.contextRetention.oneHourPromptCacheForWaitingTurns`
  (default true). Host steps: none.

- feat(images): **`generateImageSet`: a set of 2–36 pictures in one call.** The shared description once, one short
  item (`label`, `prompt`) per picture; each item becomes a `generateImages` tool run of one wave (the sub-agent cap,
  one notification per end, one gallery). A failed picture run is tried once more after a pause
  (`#[MCPToolRetriedOnceInToolRun]`) while the run's time limit has room. The skill `Agent.ImageGeneration` sends
  picture lists through it. Host steps: none.

- feat(loop): **the end of a reply is no surprise any more.** Two steps with tools before the closing step the model
  reads `[SIGNAL:steps-left]` (deliver and show first, polish after); the turn after a reply that ended at its step
  limit reads `[SIGNAL:previous-reply-end]` with the real reason, for the model only. A package that commits files at
  the turn's end hands them to the new `AgentTurnDeliverablesService::showFilesCommittedAtTurnEnd()`: every file no
  card of the turn shows gets one `DriveFiles` card by the platform. Host steps: none; the sandbox package calls the
  service after its turn-end commit (its own release).

- feat(tools): **reads run side by side by default; picture calls too, in one gallery.** Every tool whose
  `MCPToolEffect` is READ forks with the other calls of a response unless it opts out with the new
  `#[MCPToolNotParallelSafe(code, reason)]` (codes W, C, M, I, S, D, B and U for the owner's live screen); the package's
  21 READ tools that write a widget, push to the screen, attach pictures or persist on a read path opt out, the rest
  (system, crons, issues, workers, model info) now fork. Several calls of ONE tool fork for a READ or a tool declaring
  the new `#[MCPToolCallsWriteOwnRows]`; the four writing image tools declare it with `MCPToolParallelSafe`, so several
  pictures in one response run at once and the turn shows them in ONE `ImageGallery` after the join (failed calls
  named in its title). Each call of a package implementing the new `MCPToolCallCostEstimator` reserves its estimate
  from the reply's cost budget before its child starts; a call the rest does not cover is refused unspent. A widget a
  child tries to write comes back as the new delivery `parallelChild` (the model shows the block). Host steps: a host
  READ tool that writes a widget or a row, pushes to the screen or attaches pictures declares `MCPToolNotParallelSafe`
  (check your READ tools with `MCPToolNotParallelSafe::isAdmittedByDefault()`); a host tool that spends per call
  implements `MCPToolCallCostEstimator`.

- feat(config): **concurrency caps are host settings** in `config/app/AI/concurrency.php` (`Config::getSetting()`):
  `maxConcurrentSubAgents` (default 5, was a constant) and `maxConcurrentToolCallChildProcesses` (default 6; the
  further calls of a response start as a child ends). No host change; a host changes a key in its own file.
- feat(loop): **a working turn is braked by cost, not by a count of cheap steps.** A turn with a task plan or with
  sub-agents it started gets at least 80 steps (`AI.contextRetention.workingTurnMaxSteps`, under the ceiling of 120;
  a purpose that sets its own step budget keeps it) and a cost brake of $4.00 (`workingTurnMaxCostUsd`, its
  sub-agents' spend included) instead of 6 + 3 per item and $2.00 (planned) or no cap (sub-agents). A 30-picture job
  ended at its step limit with the deliverable unshown. Host steps: none; a host changes the keys in its own
  `config/app/AI/contextRetention.php`.

- feat(history): **the chips of the history count what their lists show.** The conversations list
  (`listAllConversations`) lists ROOT conversations unless `includeDelegatedConversations=true` (a sub-agent's
  conversation is part of its root's tree), answers `totalCount` (the filter's rows before `top` / `skip`, the request's
  `filters` included) and with `includeCountsByAgentSpaceKind` the chip counts `countsByAgentSpaceKind`
  (`AgentSpaceKindConversationCounts`: `shared`, `personal`, `all`). The history kinds
  (`AgentSpaceConversationsFilter::HISTORY_KINDS`): `SHARED` the shared spaces of the caller's audiences, `PERSONAL`
  the caller's OWN conversations in its personal space AND without a space (the old conversations), `ALL` both
  (`AgentSpaceConversationsFilter::KIND_ALL`, new). Every count applies the request's `filters` and the exact condition
  of its kind, so a chip's count is the `totalCount` of its list. Service: `AIConversationsService::countVisibleToCustomerInAgentSpaces()`,
  `countVisibleToCustomerByAgentSpaceKind()`; repository `DBAIConversations::restrictConversationAliasToAgentSpaces()`.
- fix(history): `countsByAgentSpace` counted delegation sub-conversations and, for a reader of every row, everyone's
  conversations without a space in the account-level row: it counts root conversations, the account-level row the
  caller's own, under the request's `filters`. `agentSpaceKind=PERSONAL` now also lists the caller's own conversations
  without a space, and no longer another account's personal conversations for a reader of every row; `SHARED` keeps to
  the shared spaces the caller is a member of. Without anchored spaces in use a kind finds nothing (before: `PERSONAL`
  / `SHARED` found nothing only without the anchor table) — such a host filters by `agentSpaceId`.
  `…/listSubjectsOfConversations` takes the same history filter as the list.
  Behaviour changes for hosts (no code change needed, but the lists differ): (1) `listAllConversations` leaves the
  sub-conversations of delegations out by default — a host screen that showed them passes
  `includeDelegatedConversations=true`; (2) `PERSONAL` includes the caller's own conversations without a space; (3) a
  reader of every row (admin rights over all conversations) no longer sees other accounts' personal conversations under
  `PERSONAL` (the list without a kind still shows them).
- feat(search): **the search over all conversations (`GET …/search`) takes `agentSpaceId` / `agentSpaceKind`**, applied
  inside every leg's query (vector, keyword, compaction nodes), so a page of hits stays full; `SHARED` / `ALL` search
  the colleagues' conversations of the caller's shared spaces as the list shows them. New methods carry the filter;
  every existing signature is unchanged and a search without a filter goes through the existing methods (a host's
  override keeps working): `SemanticSearchService::searchAcrossConversationsWithHistoryFilter()`,
  `searchAcrossConversationsGroupedWithHistoryFilter()` (the route calls it) and the protected legs
  `searchAcrossConversationsInScopeWithHistoryFilter()`, `findMessagesSimilarAcrossConversationsWithHistoryFilter()`,
  `findMessagesByKeywordAcrossConversationsWithHistoryFilter()`, `expandNodeRegionsToMessagesAcrossConversationsWithHistoryFilter()`,
  `expandNodeRegionsToMessagesAcrossConversationsInScopeWithHistoryFilter()`;
  `DBAIConversationMessages::findSimilarAcrossConversationsByEmbeddingWithHistoryFilter()`,
  `findByKeywordAcrossConversationsWithHistoryFilter()`;
  `DBConversationCompactionNodes::findSimilarAcrossConversationsByEmbeddingWithHistoryFilter()`. No host change.
- feat(web): `ConversationListQueryOptions` gains `agentSpaceKind` (`ConversationHistoryKind`),
  `includeDelegatedConversations`, `includeCountsByAgentSpace`, `includeCountsByAgentSpaceKind`; the optional
  `listConversationsPage` (HTTP, in-memory, polling wrapper) answers a `ConversationsListPage` with `totalCount`,
  `countsByAgentSpace` and `countsByAgentSpaceKind`; `ConversationSearchOptions` gains `agentSpaceKey` /
  `agentSpaceKind`; `useConversationHistory()` reads a kind's page with the chip counts; `AgentWindowSidePanel` takes a
  `searchAccessory` beside its search field (a filter button). Host adoption: render the chips from
  `countsByAgentSpaceKind`, pass the picked kind as `agentSpaceKind` to the list and the search.
- fix(files): **a broad file search writes no card for a connection it skips while the answer was found elsewhere.**
  `findFiles` over every place passes whether it found files and its words to
  `AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall($callProvenance, $isAnswerFoundElsewhere,
  $searchWords)`: with files found (the own drive, a mount) a skipped connection gets no `ConnectionPermissionRefusal`,
  `ContinueInPersonalSpace` or `ExtendConnectionPermission` card, only its `Not searched here: …` line and a platform
  note to answer from what was found (`AgentDriveSkippedConnectionDrive::$isLeftOutBesideFoundFiles`). The card stays
  when nothing was found and for a connection the request names (`isConnectionNamedInRequest()`: its name or address in
  the owner's message or the search words). `findFiles` asks the new protected
  `AgentFilesMCPPackage::findSkippedConnectionDrivesOfSearch()`; `findSkippedConnectionDrives()` keeps its signature and
  delegates to it with the defaults. Host step: a host that overrides `findSkippedConnectionDrives()` keeps compiling,
  but `findFiles` no longer calls it, so the override no longer changes `findFiles`; move it to
  `findSkippedConnectionDrivesOfSearch()`. Other hosts: no change.
- fix(files): **"where are the files / in which folder" shows the folder.** The skills `Agent.Files` and
  `Agent.ImageGeneration`: one short line AND `showFiles` with the folder's reference or path (the `DriveFiles` folder
  card), never the text line alone. The image tools' result names the results' folder by reference
  (`AgentGeneratedImageFiles::$folderReference`, read by `AgentImageGenerationService::findFolderReference()`; result line
  `… in AI images/ (folder drive/<id>) …`, platform note `AgentImageGenerationMCPPackage::FOLDER_NOTE`), so no search is
  needed. An evaluation template with two phrasings: `templates/files/Agent.Files.json` of the skill
  `ddd-module-agents-tools-specialist`. No host change.
- fix(delegation): **a delegate wave of picture tool runs shows ONE gallery.** A picture tool in a tool run wrote no
  gallery (nobody reads a child's chat); it now names its pictures on its verdict's pictures line, and once the
  parent's last tool run ended its loop writes one `ImageGallery` of every picture not shown yet, naming failed runs
  (`AIConversationSubAgentPicturesGalleryService`). A gallery without a pick holds up to 36 pictures
  (`ImageGalleryConversationWidget::MAX_FILES_WITHOUT_SELECTION`, web `IMAGE_GALLERY_MAX_FILES_WITHOUT_SELECTION`;
  tiles after L numbered). No host change.
- fix(loop): **no wake-up beside running sub-agents.** `wake_me` while sub-agents still run and wake the conversation
  is refused once ("After delegate, end the step; their ends wake you by themselves"); a `delegate` call that starts
  work stops the wake-ups set since the owner's newest message, which fired after the wave and opened further turns.
- fix(reports): **the pause report speaks the reply language.** `AgentRunReport` / `AgentRunTerminalReport` translate
  in the turn's reply language (`resolveReplyLanguageCode()`), not the configured one: a German-writing owner in an
  English-configured space got "I paused here: …" in English. Host step: the host's translations must carry the
  report keys for its languages (they are no entries of `i18n/server-messages.json` yet).

- fix(loop): **polling running work no longer eats the owner turn.** A `check_delegations` overview without news since
  the previous one (no run end, signal or owner row in between, work still running) is answered "Nothing new since your
  last check_delegations … end the turn now with wait_for_sub_agents" (`CheckDelegationsTool::isRepeatWithoutNews()`);
  a model-call step that only follows up running work (`check_delegations`, `wait_for_sub_agents`) is free of the step
  budget, up to `AIConversationTurnMessages::FREE_DELEGATION_FOLLOW_UP_STEPS_PER_TURN` (6) per stretch. A field case
  polled ten times in twenty seconds, met the closing step and told the owner the work had paused.
- feat(loop): **the sub-agents a turn started raise its step budget** like a plan's items
  (`AIConversationTurnBudget::findSubAgentsStepFloorOfCurrentTurn()`: base 6 + 3 per sub-agent, capped at 60), whatever
  the model planned; this floor brings no cost cap. No host change.
- feat: **parallel tool calls are on by default.** The parallel-safe tool calls of one model response run side by
  side in child processes with the kernel project directory's `bin/console`
  (`AgentToolCallForkJoinService::DEFAULT_CONSOLE_SCRIPT`; the package's `config/app/AI/agentToolCallChildProcess.php`
  names it, a host file without the key gets it too) wherever that file exists; before, they ran one after another
  unless the host named its console script. `app:agent:check-installation` warns (check `toolCallChildProcesses`) when
  the script does not exist or the non-debug container a child boots is not compiled. Host steps: warm the non-debug
  container in the build (`bin/console cache:warmup --no-debug`, the workers' `APP_ENV`); a host with another console
  script names it in its own `config/app/AI/agentToolCallChildProcess.php`; a host that wants every call inline sets
  `consoleScript` to `null`. A host file that already names `consoleScript` keeps its behaviour.

## 2.8.2

- docs(runtime): several different pictures go through ONE `delegate` call with one tool-run item per picture
  (`Agent.ImageGeneration`, the image tools' summaries: about 30 s per call, runs alone); `listImageModels` names the
  price of every quality of a model and advises `medium` unless print quality. `Agentic.md`: lever 1 runs side by side
  only the calls of tools that are safe to run together; several slow independent calls of one tool go through
  `delegate` tool runs; rule 5 and lever 3 no longer forbid the tool-run mode (one tool call per sub-agent). No host
  change beyond the update.
- fix: `GET …/listAllConversations` and `GET …/listConversationsOfSubject` expand their list
  (`AIConversations::expand()`), so a relation that no database join serves is loaded too:
  `expand=agentSpace(expand=agentSpaceChoice)` returns each row's space WITH its `agentSpaceChoice` (key, kind, label,
  icon, group); before, the space came from the join and its choice was never loaded. The space is the conversation's
  parent relation: the expand needs `Base.QueryOptions.expandOnParentElements` `true` in the host (else the framework
  answers 400 for `agentSpace`). No host change beyond the update.
- fix: the other lists that take an `expand` expand what they read too: `GET …/agentMandates/list`
  (`AdminAgentMandatesTrait::listAgentMandates()`; e.g. `expand=sourceConversation`, loaded by a method of the
  mandate, under the caller's read rights), `GET …/calls` (`AdminAgentVoiceCallsTrait::listAgentVoiceCalls()`) and the
  tool `getVoiceCalls` (e.g. `expand=aiConversation(expand=agentSpace(expand=agentSpaceChoice))`). Before, a relation
  that no database join serves was missing from the answer without an error. No host change beyond the update.
- test: `RoutesThatTakeAnExpandExpandTheirReadsTest` fails for a route or tool of the package whose request takes an
  `expand` (`#[DtoQueryOptions]` without an `expose` that leaves it out) and that never calls `expand()` on what it
  read; exempt are tools that hide `expand` (`#[MCPHiddenQueryOptions(DtoQueryOptions::EXPAND)]`) and the listed
  routes whose answer carries no entity of the options.

## 2.8.1

- fix(security): a security fix of this patch release, no code API removed and no host change required (the commit is
  marked `!` for the changed behaviour of a reader). The write routes of a conversation checked only the read rights. Since 2.8.0 a member of a shared
  space reads the conversations of colleagues in that space, and with that could also write into them: post a
  message, inject a signal, retry, stop a turn or a background job, rename, delete, change the model, answer a client
  tool request or a step confirmation, and continue the conversation in a voice call. Every one of these paths now
  resolves the conversation under the write rights (the owner rule) before any model call or side effect, and answers
  404 to a caller who may only read it (`AIConversationsService::findWritableByCustomer()`,
  `findUnderUpdateRights()`, the hook `findWritableConversation()` of the chat traits; the customer branch of
  `findConversationToDrive()`). Exposed: only installations with the shared kind of anchored spaces switched on
  (2.8.0), and only to members of its audience; conversations outside a shared space were never affected. Hosts need
  no action beyond the update; a host that overrode `findConversationOfInjectedSignal()` or another conversation lookup
  of a write route (e.g. a route of its own that resolves through `findVisibleConversation()` before writing) keeps its
  own rule and checks that it is no wider than the owner (`findWritableConversation()`).
- fix: `app:agent:check-installation` (`missingTables`) requires the table `AgentSpaceAnchors` only while a kind of
  `config/app/AI/agentSpaceAnchors.php` is switched on (`AgentFeatureTableConditionProviderService`): with every kind
  off a missing table is not named (it was BLOCKING), with a kind on it stays BLOCKING.
- fix(web): the automatic icon-only mode of `AgentSpaceChip` measures the composer's whole row — the closest ancestor
  with `AGENTS_COMPOSER_ROW_ATTRIBUTE` (`data-agents-composer-row`, set by `ConversationMessageInput` on its bottom
  action row and its root), else the chip's parent — not the group of chips it sits in; a chip in a start group beside
  other chips no longer turns icon-only on a desktop. An explicit `isIconOnly` still wins. A host with a composer of
  its own sets the attribute on its toolbar.

## 2.8.0

- feat: anchored agent spaces — ONE shared space of an audience (e.g. the internal admins) and one personal space per
  account, opt-in per kind (`config/app/AI/agentSpaceAnchors.php`, both off). New table `AgentSpaceAnchors`
  (`AgentSpaceAnchor`, shipped `DBAgentSpaceAnchorModel`; record columns `recordKind` / `recordId` reserved for record
  spaces of a later release). `AgentSpaceAnchorsService` (host hooks: `isAccountMemberOfSharedAudience()` — default the
  readers of every row —, `isAccountAllowedToUsePersonalSpace()`, `findDefaultAgentSpaceKeyOfAccount()`, the builders
  and adopters of new spaces), `AgentSpaceKey` (`shared:<key>`, `personal`; `record:<kind>:<id>` reserved).
  The record kind (spaces anchored on a host record) is reserved for a later release: not configurable, a record key
  answers `403 feature_not_available`, a record row written by hand is refused, the list never offers it.
- feat: rights — members of the shared audience read the shared space and its conversations and messages
  (`AgentAccountRightsService::applyConversationReadRights()`); update and delete of a conversation, its messages and a
  space stay the owner's (`applyUpdateRightsQuery()` of `DBAIConversation`, `DBAIConversationMessage`, `DBAgentSpace`).
  `AgentSpacesService::requireAgentSpaceUsableByAccount()` decides an anchored space by its anchor first: another
  account's personal space is refused also to a reader of every row.
- feat: `AgentConversationAgentSpacesTrait` — `GET …/agentSpaces` (grouped, searchable, paged; `isAvailable`, the default
  key) and `POST …/{id}/moveToAgentSpace` (`AgentSpaceMovesService`: own root conversation only; personal → shared only
  with `confirmSharing`; 409 while a turn runs or is owed, a sub-agent runs, waking background work waits or a step
  waits for a click — re-checked under the move's own run claim). Start in a space by key:
  `AIConversationStartInAgentSpacePostRequestDto` + `findAnchoredAgentSpaceOfStartRequest()`. History filter on the
  conversations list: `agentSpaceId`, `agentSpaceKind`, reserved `recordKind`, `includeCountsByAgentSpace`
  (`countsByAgentSpace`); each row's space via `expand=agentSpace(expand=agentSpaceChoice)`.
- feat: work-time checks with the stored space and the owner, fresh at execution — the drive of an existing
  conversation (403), every turn start, every tool body (inline, background worker, evaluation, stored step; also
  refused after a move: the call was admitted for the old space) and every schedule firing (skip reason
  `AGENT_SPACE_NOT_USABLE`, occurrence refunded). Nothing changes while no kind is on and the table is missing.
- feat: data flow — in a shared space only that space's memories enter the conversation (also the memory tools);
  recall and connections treat a personal conversation as read by its owner alone.
- feat: commands `app:agent:space-anchors:ensure` (`--accountId`) and `app:agent:space-anchors:list` (`--format=json`).
- feat(web): `listAgentSpaces` / `moveConversationToAgentSpace` on the conversation client (HTTP option
  `hasAgentSpacesRoutes`, in-memory `agentSpaces`), contract `ListedAgentSpace`, `ListedAgentSpacesPage`,
  `AgentSpaceKind`, `AgentSpacesQuery`, `ConversationAgentSpaceMove`; hook `useAgentSpaces` and
  `mapListedAgentSpacesToChoices` / `renderListedAgentSpaceIcon` in `./chat`. `AgentSpaceChip` groups by `groupLabel`
  and gets a search field (`isSearchable`, `onSearchTextChange`, `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT`); two text
  keys ("Search spaces", "No space matches.").
- Behaviour change (web, no code API removed): `AgentModelPicker` draws nothing with a single selectable model (one model
  is no choice). To keep showing it, pass the new prop `isShownWithSingleModel` (one line, the opt-back); with two or
  more models nothing changes.
- Host steps (all optional): to use the anchored spaces, create the table `AgentSpaceAnchors` from the schema diff,
  switch the kinds on in the application's `config/app/AI/agentSpaceAnchors.php`, override
  `isAccountMemberOfSharedAudience()` when the audience is not "readers of every row", mount
  `AgentConversationAgentSpacesTrait` on the chat controller, start with `agentSpaceKey`, set `hasAgentSpacesRoutes`
  and mount `AgentSpaceChip` with `useAgentSpaces()`; run `app:agent:space-anchors:ensure` once. A host that overrides
  `applyNonAdminAccountCondition()` with joins adds the shared spaces in `applyConversationReadRights()`. Re-run the
  text export for the two new keys.

## 2.7.0

- **feat: AI images for the agent** (skill `Agent.ImageGeneration`, package `agent.imageGeneration`,
  `AgentImageGenerationMCPPackage`, right `useImageGeneration` — `AgentAccountRights::USE_IMAGE_GENERATION`, a
  paid right: `AgentAccountRights::PAID_RIGHTS`, by default superadmins only). Tools `generateImages` (1–4, optional `references`), `editImage` (the first picture is changed,
  further ones are put in or guide; optional `mask`), `enhanceImage` (a larger, cleaner copy; a redraw without an
  upscaler), `removeBackground` (a new PNG with alpha; a redraw on a generative model) and `listImageModels`. WRITE
  tools with new work on every repeat, 200 s in the turn (they write an `ImageGallery` widget), not parallel-safe.
  Providers, models, capability checks, the budget gate and the cost record are ddd-ai's `AIImageGenerationService`
  (requires `mgamadeus/ddd-ai` ^4.1). Inputs are file source references (`drive/`, `media/`, chat attachments) or
  own-drive paths, read through `AgentFilePicturesService::renderPictureForImageModel()` (flow rule with target MODEL,
  pixel cap, SVG refused, long edge ≤ 2048); a connected-drive picture is refused with the `copyFiles` hint. Without an
  agent space (or an eval workspace) the tools refuse before anything is read or paid; there is no fallback store.
  Every result is a NEW file in the own drive's folder `AI.agentImageGeneration.folderName` (default `AI images`) with
  tags `ai-image` + `ai-generated`/`ai-edited`, a description (operation, model, size, prompt, sources, conversation)
  and the IPTC AI mark where the bytes carry neither C2PA nor XMP. Settings `AI.agentImageGeneration` (read per key):
  `enabled`, `folderName`, `scanWaitSeconds`, `inputMaxEdgePixels`. The provider's safety identifier is the operator's
  account id hashed with the platform's secret salt.
- **feat: `AgentFileSink` port** (tag `ai.agent_file_sink`, `AgentFileSinksService`, `AgentFileToStore`,
  `AgentFileSinkContext`, `AgentStoredFile`, `AgentStoredFiles`): where files the agent's tools MAKE are kept (first
  user: the image tools; ddd-clouddrive ships the drive's sink). A host without a sink does not offer the image tools.
- **feat: `AgentConditionalStorageFactsProvider`**: a storage facts provider that counts for `Agent.Storage` only
  while it states places; the images folder (`AgentImageGenerationStorageFactsProviderService`) is one, so a host
  without a working image setup does not get `describeStorage` offered on its account.
- **feat:** installation check `imageGeneration` (`AgentImageGenerationInstallationCheckService`: tools bound but
  generation off, no provider configured, or no sink).
- Host steps: bind `AISkill::AGENT_IMAGE_GENERATION => [AgentImageGenerationMCPPackage::class]` in a host's own
  `config/app/AI/skillPackages.php`; grant `useImageGeneration` in a host's own `config/app/AI/accountRights.php` or
  rights object (the package's mapping gives it to the superadmins only: grant further roles on purpose); install a file sink (ddd-clouddrive ≥ the release
  with `CloudDriveAgentFileSinkService`) and give conversations an agent space; set `folderName` in
  `config/app/AI/agentImageGeneration.php` when `AI images` does not fit; `AI_OPENAI_API_KEY` in the environment of the
  app and the workers. Evals that must not call the tools list them in `forbiddenTools`.
- Not yet supported: the drive's AI mark for files with a provider's C2PA manifest (the drive does not read C2PA at
  ingest; tags and description mark them), the conversation's file-change feed for these writes (the workspace view does
  not list them), an exact cut-out or upscaler (a fal.ai adapter of ddd-ai is not built).

## 2.6.0

- feat(web): `AgentSpaceChip` (`@mgamadeus/ddd-agents/chat`): where the agent works, as the chip in the composer's
  bottom row after the attach button, with the list of the host's spaces (`AgentSpaceChoice`: `key`, `label`,
  `description`, `icon`) above it and a check at the chosen one. Props: `spaces`, `chosenSpaceKey` (null draws
  nothing), `onChoose` (absent, or fewer than two spaces: the chip names the space and opens nothing), `ofConversation`
  (the heading "Space of this conversation"), `hint`, `isIconOnly` (absent: icon only while the row around the chip is
  narrower than `iconOnlyBelowRowWidth`, default `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` 480 px), `listSide`
  (`above` by default, `below`), `renderTooltip`, `testId`. `AgentSpaceSwitchNote`: the host's note after a switch,
  above the text field, in a `status` region. Keyboard: the open list takes the focus at the chosen space, a pick or
  Escape returns it to the chip. Roles `--agents-space-chip-fill`, `--agents-space-chip-fill-hover`; four new text keys
  ("Space: %space%", "Space of the new conversation", "Space of this conversation", "The agent works in this space for
  the whole conversation."). Generic over the host's spaces; the start parameter and what a pick does to a running
  conversation stay the host's.
- feat(web): `AgentModelPicker` takes `listSide` (`below` by default, `above` for the composer's bottom row).
- docs(web): README › "Chat controls: placement": the one placement standard of the agent window (composer: no top
  row; attach, space chip, record chip left and context ring, model picker, voice / send right in the bottom row;
  header: name, trace view, Details, gear; phone and floating window).
- Host steps for the chat controls: optional, nothing breaks without them (`AgentModelPicker` keeps `listSide="below"`
  by default). To follow the placement standard, move the gear and the trace view switch out of the composer into the
  header, put `AgentModelPicker` with `listSide="above"` right in the bottom row, mount `AgentSpaceChip` after the
  attach button and `AgentSpaceSwitchNote` in `inputTopSlot` (web README › "Chat controls: placement"); set the roles
  `--agents-space-chip-fill(-hover)` only for an own look; re-run the text export for the four new keys. No peer range
  changes.

## 2.5.0

- feat(web): the agent composer bar, always open at the bottom of every page (`AgentComposerBar`,
  `@mgamadeus/ddd-agents/chat`). The host's mascot left outside a pill (a node or a function of the bar's state
  `idle | compact | focused | busy`), centred in the content area after `--ddd-content-inset-left`; the short pill while
  the page scrolls down (every scroller of the page by default, caught in the capture phase on `document`), full again
  on the way up, at a scroller's top or end, after the scroll rested (`restDelayMs`), under the pointer and with the
  focus; reduced motion respected. On a phone (≤ 767 px) a band over the window that rests as a 48 px pill beside a
  shell's menu button and takes the row above the keyboard with the focus. Host options: `onSubmit` (else
  `startConversation` in `agentSpaceKey`), `onOpenConversation`, `placeholder`, `form="face"` (the mascot alone in the
  corner), `isHidden`, `isBusy`, `countBadge`, `voiceStartButton`, `firstVisitHint` (once per browser), `keyboardShortcut`
  (⌘J / Ctrl+J), `inputProps`, `scrollContainer`, `phoneMaxWidthPx`; colours and sizes through the roles
  `--agents-composer-bar-*`. A page that pins its own bottom bar marks it with `data-agents-page-bottom-bar` (`face`,
  `hidden`) or calls `useAgentComposerBarPageBottomBar` (`lift`).
- feat(web): the bottom-bar contract with a host shell, by documented names only: `body[data-ddd-bottom-bar]` =
  `rest | composer | other` (absent: no bottom bar), `--ddd-bottom-bar-menu-width`, `--ddd-content-inset-left`,
  `--ddd-keyboard-inset`, `--ddd-bottom-bar-lift`, `body.agent-modal-open`, the event `ddd-bottom-bar-composer-focus`
  on `document` and the shell's layer `--layer-chrome` (the band one above it), exported as constants
  (`DDD_BOTTOM_BAR_ATTRIBUTE`, …, `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT`, `DDD_SHELL_CHROME_LAYER_PROPERTY`,
  `markDddBottomBarComposerFocus`, `readDddBottomBarState`). The composer dispatches the event on every focus change and
  sets `composer` on focus and `rest` on blur, only while the attribute is present and never over `other`.
  The composer publishes `--ddd-composer-band-height` on `<body>` (`DDD_COMPOSER_BAND_HEIGHT_PROPERTY`): the room its
  band takes at the window's bottom, `0px` while hidden, removed on unmount; a shell pads its content by it.
- feat(web): every package composer marks its editable text with `data-agents-composer-input`;
  `focusAgentsComposerInput(scope)` focuses one now or once it mounts, `isAgentComposerBarShortcut` /
  `agentComposerBarShortcutLabel` are the ⌘J / Ctrl+J helpers.
- Host steps for the composer bar: web README › "Host adoption of the composer bar" (mount, mascot, options, the
  shell contract, roles; re-run the text export for "Open the conversation" without a context). No peer range changes.

## 2.4.0

- feat(eval): the whole cost of an evaluation run. `eval-tools` and `eval-suite` print first `TOTAL cost of the run: $X
  = agent … + decision model … + simulated owner … + judge … + other …`; before, the run's cost line counted the agent
  alone (a judged run's judge can cost many times more). Each case is measured in the process that runs it
  (`AgentEvalRunCostsService`: an outer booked-cost recording by usage scope, the conversation tree's stored overhead,
  the supervisor's checkpoint calls as "other", the row's `costUsd` as the agent), stamped as the row's `runCosts`,
  summed into `metrics.runCosts` and stored on the suite run (`AgentEvalSuiteRun::$runCosts`, `$totalCostInUSD`;
  `AgentEvalRunCosts`). The decision-model and other parts need `AI.usageLog.enabled`; without it the line says
  `at least`. A case whose child left no result (killed at its ceiling, stopped, crashed) is never counted as $0: it is
  charged the higher of `AI.evalSuite.unmeasuredCaseCostInUSD` (default 1.0) and the mean of the measured cases
  (`chargeCaseWithoutMeasuredCost()`, `AgentEvalRunCosts::$chargedCostUsd` / `$chargedCases`), and the line says
  `+ charged $X (estimated: …)` — a retried case's charged first attempt too (`AgentEvalRunCosts::hasChargedCost()`).
  The budget line keeps both apart: `measured $X + charged $Y` (`describeReachedCost()`). A boot crash or a stop
  that never called a model is charged the same. The first attempt of a retried case counts in the total. Host step: apply the three
  new nullable / defaulted columns of `AgentEvalSuiteRuns` (`casesNotRun`, `totalCostInUSD`, `runCosts`) through the
  schema diff; the code runs before that DDL (`AgentEvalSuiteRunCostSchemaService` probes them), stores runs without
  their cost until then and stores their cases not run as not applicable.
- feat(eval): a cost limit per run. Setting `AI.evalSuite.maxCostInUSD` (default 20.0; null, 0 or less set by the
  application = none) and `--max-cost` on `eval-tools` / `eval-suite` (0 or less = none). A value that is no number
  (`none`, `true`, `2,5`, `10$`, `1e1`, in the option or the configuration; `INF` / `NAN` in the configuration) is
  refused; `5`, `2.5`, `.5`, `5.`, `+5` are numbers. It is refused before the run with exit code `2`
  (`Command::INVALID`, `AgentEvalInvalidCostSettingException`), never read as "no limit". Checked between cases against
  the run's whole cost, charged cases and the paid first attempts of pending retries included; once reached the
  command prints `Budget of X USD reached after N of M cases …; remaining cases not run`, records the remaining cases
  as not run (`notApplicableReason` `budgetReached`, stored verdict `NOT_RUN`, counted in `casesNotRun`, never
  failed) — a queued retry keeps its first attempt as the case's row (it ran) — and exits with `3`
  (`AgentEvalConsoleCommand::EXIT_BUDGET_REACHED`) when the cases that ran passed; a failure or a J/NA case among them
  keeps `1`. Not run and J/NA stay apart: a case not run never makes a run red, a J/NA case always does.
  Behaviour change: a run that used to cost more than 20 USD now stops there unless the host raises the setting or
  passes `--max-cost=0`.
- feat(eval): a judged run prints its estimated judge cost before it starts (cases × the mean judge cost per judged
  case of the newest stored runs, else 0.12 USD per case; `AgentEvalJudgedRunCostEstimate`). It asks to go on only
  when a person can answer: interactive input, standard input a terminal (`isStandardInputTerminal()`), no `--yes`,
  `AI.evalSuite.confirmCostEstimate` true; a run without a terminal (a pipe, CI, a child) only prints it and never
  reads its input. A decline — any answer but Enter, `y` or `yes`, and the end of the input (Ctrl-D) — ends the
  command with `4` (`AgentEvalConsoleCommand::EXIT_DECLINED`), no longer `0`.
- feat(eval): the judge's prompt caches its stable part. `Verdict.md`'s template is cut at its line
  `HOW TO READ THE TRACE` before any parameter is filled in (`splitVerdictPrompt()`, `AgentEvalHarnessPrompt`): the
  part from there on rides the system prompt (cached between judge calls), the part before it — with the trace — is
  the message, closed by `VERDICT_CASE_CLOSING_LINE`; a trace that quotes the heading cannot move the cut. The
  prompt is sent whole when a case placeholder (`VERDICT_CASE_PLACEHOLDERS`) stands in the stable part or the trace's
  placeholder (`VERDICT_TRACE_PLACEHOLDER`) does not stand before the heading — a host template that renders the
  trace after the heading, or a prompt that arrives filled without parameters.
  `EVAL_HARNESS_SYSTEM_PROMPT` now says that the evaluator's instructions may follow it. Harness calls mark no message
  for the cache (`ArgusAIAgentConversation::$marksOnlySystemContentForPromptCache`), so the whole prompt is no longer
  written to the cache at 1.25× on every call and never read. A judge retry sends the same parts. A host that replaces
  `Verdict.md` keeps that heading line before its stable part, or its prompt is sent whole as before.
  Signature change for a host that overrides it: `AgentEvalJudgedRunService::buildHarnessModelInput()` is now
  `buildHarnessModelInput(AIConversationMessage $promptMessage, string $cachedInstructions = '')`.
- Override breaks for hosts that subclass the evaluation classes:
  `AgentEvalToolsCommand::applyCostLimitToQueuedTasks()` gained three optional parameters
  (`?AgentEvalSuiteRetriedCases $retriedCases`, `?AgentEvalSuiteTasks $runningTasks`, `?string $runDirectory`) — an
  override with the old signature is a fatal error; `AgentEvalJudgedRunService::splitHarnessPrompt()` no longer
  splits on its own (it returns the parts `judgeVerdict()` registered via `splitVerdictPrompt()`, else the prompt
  whole); `findStablePartOffsetOfVerdictPrompt()` now receives the template, not the filled text.
- Host steps for 2.4.0, in short: apply the three new columns of `AgentEvalSuiteRuns` (`casesNotRun`,
  `totalCostInUSD`, `runCosts`) through the schema diff (the code runs before it); turn on `AI.usageLog.enabled` where
  the decision-model and other parts of a run's cost are wanted (else the total says `at least`); a run now stops at
  20 USD — raise `AI.evalSuite.maxCostInUSD` or pass `--max-cost` for larger runs; a CI job that calls `eval-tools` /
  `eval-suite` treats exit `3` (limit reached, what ran passed) and `4` (estimate declined) apart from `0` and `1`; a
  host that replaces `Verdict.md` keeps the line `HOW TO READ THE TRACE` after the trace and before its stable part;
  a host that overrides the methods named above takes their new signatures.

## 2.3.0

- feat(web-search): the two endpoints of the web research as a controller trait for a host's batch API,
  `WebResearchRoutesTrait` (`POST …/web/urlToMarkdown`, `POST …/web/perplexity/search`) with the access hook
  `throwForbiddenUnlessWebResearchAccessAllowed()`, which refuses by default (403): the host decides who may call them.
  Pages are fetched only through Core's `GuardedHttpFetchService` (several URLs at once, meta refresh, the server's
  charset, a total time per call) and converted by Core's `HtmlMarkdownConverter` (`WebPageMarkdownService`,
  `FetchedWebPage`, `FetchedWebPages`); the search asks the Perplexity Search API (`PerplexityWebSearchService`,
  `WebSearchRouteRequest`, `WebSearchProviderRequest`, `WebSearchProviderRequests`, `WebSearchQueryAnswer`,
  `WebSearchQueryAnswers`, `WebSearchResultRow`, `WebSearchResultRows`) with the secret
  `AI_WEB_SEARCH_PERPLEXITY_API_KEY` and answers 503 without it (`WebSearchProviderUnavailableException`). Settings:
  `AI.webSearch.routes` (`pages`, `search`), read per key. Requires `mgamadeus/ddd` ^4.2.0. Host step: none for a host
  that does not mount the trait; a host that serves the endpoints itself mounts the trait on a batch controller,
  overrides the hook, points `AI.webSearch.endpoints` at the routes and sets the key for the search.
- fix(web-search): the search route passes on no text of the provider: a query it did not answer carries a reason of
  the package's own (`PerplexityWebSearchService::FAILURE_REASON_PROVIDER_STATUS`, `FAILURE_REASON_NOT_REACHED`), an
  error body of any shape included; the provider request follows no redirect, and `max_tokens_per_page` is clamped at
  `AI.webSearch.routes.search.maxTokensPerPageCeiling` (4096). The page route delivers a short page instead of caching
  it as NO_CONTENT; only a page without text is NO_CONTENT. `guzzlehttp/guzzle` is a direct requirement (`^7.5`, as
  Core). The client keeps the route's `finalUrl` (`WebPageMarkdown::$finalUrl`): a page read behind a redirect to
  another page names that address inside the marks (`findRedirectTargetUrl()`); so does a reading of the extraction
  (`WebPageExtract::applyTitleAndReadAddressOfPage()`, `WebPageExtract::$readFromUrl`: its `Reading n` line, the host
  in its facts' label and the extractor's `READ FROM:` line). Host step: none.
- fix(web-search): a page's title and address no longer reach the model outside the untrusted marks. A page reading
  starts with the platform's own `# Web page` line (`WebPageMarkdown::READING_HEADER_LINE`) and its platform lines; the
  `# title — url` line now opens the marked passage (`WebPageMarkdown::PAGE_SOURCE`). The marks of a search hit and of
  a model reading carry a fixed source instead of the page's address (`WebSearchMergedHit::HIT_SOURCE`,
  `WebPageExtract::READING_SOURCE`), and the addresses in the lines below the readings are marked one by one
  (`WebPageExtracts::PAGE_ADDRESS_SOURCE`); the screening now reads all of them. Host step: none; a host test that pins
  the old first line of a page reading (`# <title> — <url>`) or a mark's source updates it.
- fix(web-search): every line of the platform that names a page's address marks it
  (`WebPageMarkdown::buildMarkedAddress()`, `WebPageMarkdown::ADDRESS_SOURCE`): the failure explanations, the list of
  pages to cite and the NOT-read lines of a batch read, and the correction notes of `WebPageUrlCorrection` — such an
  address may come from a search result or a page's links; a page without an address names none (no placeholder is
  marked). The paging rule of the system prompt and the tool template
  name the window as the admin lists do (`689 rows in all. Rows 26–50 shown`). Host step: none; a host test that pins
  a failure sentence with a bare address updates it.
- fix(admin-tools): the window line of the admin agent's lists no longer reads as an instruction to page on. It leads
  with the total and offers further rows as an option: `689 rows in all. Rows 1–25 shown, newest first. More rows:
  skip 25 (only if the admin wants them).` (before: `Rows 1–25 of 689, newest first. Next page: skip 25.`, which made
  the model page through every row to answer a count question). New: `AdminToolResultLines::TOTAL_ROWS`,
  `TOTAL_ONE_ROW`; `WINDOW` and `NEXT_PAGE` changed. Host step: none; a host test or evaluation case that pins the old
  line text updates it.
- fix(eval): a judge that answers without text no longer ends the case as an ERROR row. The judge call is retried
  once; only when both attempts answered without text (empty, or exactly the load's reason `an answer without text`,
  `AgentEvalHarnessModelCallFailedException::EMPTY_ANSWER_REASON`) is it the verdict
  `JUDGE_UNAVAILABLE` (`AgentEvalJudgeVerdict::forEmptyJudgeAnswer()`, `isJudgeUnavailable()`). A provider error
  appended to those words is a failed call; a failed or unparseable first attempt followed by an empty one is an ERROR
  naming both attempts; an empty first attempt followed by a failed or unparseable one is that second attempt's verdict
  (ERROR with its reason, or the unparseable FAIL). The case row of JUDGE_UNAVAILABLE is not
  applicable with reason `judgeUnavailable` (`AgentEvalNotApplicableReason::REASON_JUDGE_UNAVAILABLE`): its own status
  `J/NA` on the run line, counted apart on the overall line of eval-tools and in the run report of eval-suite
  (`AgentEvalRunSummary::$judgeUnavailable`, `AgentEvalSuiteRecord::getJudgeUnavailable()`), neither a failed case nor
  an error. A J/NA case never makes a run green: a run with one does not pass, a total of 0 caused by J/NA included
  (`hasEveryCasePassed()` false, correctness FAILED, eval-tools and eval-suite exit 1), and the repetition rollup counts
  it as a run that did not pass. A missed deterministic gate or budget still fails the case. Host step: none; a host
  that reads stored rows treats `judgeUnavailable` like a case that did not pass. A run whose cases are all not
  applicable on their space passes as before. The suite's verdict line names the J/NA cases
  (`correctness FAILED (9/9, 1 not judged)`), and `_suite.json` stores `judgeUnavailable` at the top and per run
  (`AgentEvalSuiteRecord::findJudgeUnavailableOfStoredRecord()` reads it back, 0 for an older file).
- fix(eval): `app:agent:eval-compaction-tree` names its verdict on the verdict line, `VERDICT PASS|FAIL|ERROR|J/NA (…)`,
  and shows the verdict `JUDGE_UNAVAILABLE` as J/NA in yellow, no longer in the red of a FAIL
  (`AgentEvalCompactionTreeCommand::buildVerdictLabel()`). The exit code is unchanged (`1`: not judged is no PASS).
  Host step: none; a script that reads the old line `VERDICT (n turns, …)` reads the label after `VERDICT`.

## 2.2.0

- fix(eval): the `tool` gate checks the call the case is about. With `argsContain`, the calls carrying the texts come
  first whatever their status (the first with the expected `status`, else the first of them); before, a COMPLETED call
  was always preferred, so a not-found case (`status: FAILED`, `argsContain` with the id, `resultContains` with the
  refusal) failed in a judged run once a later owner turn completed the same tool on a real record. Without
  `argsContain` a stated `status` now picks a call with that status first, then the first COMPLETED call, then the
  first call. A case without `status` and with a carrying COMPLETED call is checked as before. Host step: none; a case
  that passed only because a later COMPLETED call stood in for a call with another status or other arguments now
  reports that call.
- feat(eval): `expect.toolInFirstTurn: true` binds the `tool` gate (status, argument and result checks) to the first
  owner turn, and `expect.firstTurnForbiddenTools` (a name or a list) fails a case whose first owner turn called one of
  them, while a later turn may (`forbiddenTools` stays conversation-wide). Both hold in the judged run's deterministic
  gates. New: `AgentEvalExpectation::KEY_TOOL_IN_FIRST_TURN`, `KEY_FIRST_TURN_FORBIDDEN_TOOLS`,
  `buildFirstOwnerTurnMessages()`, `isOwnerTurnStartRow()`, `buildFirstTurnForbiddenToolFailures()`,
  `getExpectedToolStatus()`, `isToolGateBoundToFirstOwnerTurn()`.

## 2.1.0

- fix(eval): a write gate for evaluation cases. A case that writes (access `write` / `exclusive`, a run without the
  read-only switch such as every eval-tiers run, a `restore` block, `expect.stateAfterRun`) is checked before any
  preparation, agent turn or undo (`AgentEvalRunnerService::requireWriteCasesAllowedForCase()`). New setting
  `AI.evalSuite.allowWriteCases`: null in the package (not configured) refuses write cases only on a production stage
  (`APP_STAGE` `prod`, `production` or `live`, any case) and allows them everywhere else, an unset `APP_STAGE`
  included; `true` / `false` decide on every stage. The new host hook
  `AgentEvalRunHooksService::findReasonToRefuseWriteCases()` can veto further (e.g. a database allow-list; a throw
  refuses). A refused case is SKIPPED: reason `writeCasesNotAllowed`, detail `skipped: write cases not allowed here — …`,
  a `SKIP` line and a count on the overall line of eval-tools. Host step: none outside production; a host that runs
  write cases on a production stage on purpose sets `'allowWriteCases' => true` in its `config/app/AI/evalSuite.php`.
- fix(eval): a markdown-rendered tool result keeps its ids addressable by `path`. The executor stores the result's
  `id`, `…Id` and `…Ids` fields at their paths beside the markdown (`MCPToolResponse::$resultIdentifiers`, new
  `MCPToolResultIdentifiers`; stripped from the model's wire like `preservedFacts`), and `AgentEvalToolResultExtraction`
  reads them after `structuredContent`: `argsFromResult` / `argsFromToolResult` / `stateAfterRun` with
  `path: "entityId"` now resolve on a write that renders markdown (before, only the loop-control fields were stored and
  the undo was silently skipped). HTTP MCP responses of such results carry the new key too.
- fix(eval): what a restore's setup created is always removed: the undo is collected before the step is judged (a step
  lacking its `resultContains` text is undone), the undo calls run in `finally` around the revert write and the `after`
  steps, one undo that throws no longer stops the others, and an undo whose argument cannot be read reports
  `restore undo <tool>: [ERROR] not run: …` instead of nothing. Host step: none; a fixture that relied on a `regex`
  for a markdown id may switch to `path`.
- fix(tools): a tool parameter typed on the service locator (`DDDService` or an application's subclass such as
  `AppService`) is refused by the documentation build with a message naming the parameter, the rule and the way out
  (`MCPSchema::buildServiceLocatorParameterRefusal()`); before, the generic "inputs of Type RequestDTO, ValueObject or
  Entity" line hid the cause. A call of such a tool fails with the same sentence. Host step: a tool that takes the
  locator fetches it inside the method (`AppService::instance()`) or takes the service it fetches.
- fix(tools): a tool call without a signed-in account (an admin-audience tool refused by the admin gate, any call
  over a mount without a session) opens its usage envelope without an account; it read the id of the missing account
  and logged "Attempt to read property id on null" on every such call. The refusal itself is unchanged
  (`ADMIN_ACCESS_REQUIRED`). Host step: none.
- fix(untrusted): stored values of a tool result that marks a passage are marked too, so the injection screening
  (which reads only the marked text of such a result) covers them. `AdminRecordListResponseDto`: the stored name of
  `setSubject()`, a `subjectLine` set directly and the `legendLines` are marked whenever the rows are marked
  (`untrustedSource`) or a record line marks a passage; new `noteLines` for the platform's own lines after the legend
  (never marked; the System crons and issues lists moved their hint lines there). `readConversation` puts the title
  into the passage and marks the owner's label (`searchConversations` too); `readDocument` / `readDocuments` mark the
  path in the head line and name the passage `drive document` (the path was in the source of the mark).
  Host step: a host list that writes a stored value into `legendLines` needs nothing; a platform hint in
  `legendLines` belongs in `noteLines` (else it is marked and screened); a host DTO that prints stored values beside a
  marked passage marks them the same way (tools skill › results-and-their-size.md).

## 2.0.2

Evaluation fix: record references of a case. Host step: none; a fixture whose reference never resolved now shows as a
failed case.

- fix(eval): `{{ref:<kind>:<name>}}` references are resolved signed in as the case's account (the scope's owner) —
  `AgentEvalRunnerService::resolveRecordReferencesOfCase()` authenticates it through `AuthService` and signs the
  account of before in again in `finally`. A host resolver that reads with rights (`resolveRecordReference()`) now finds
  the rights-scoped records of that account; before, it ran in the process's own context and found none.
- fix(eval): a reference that does not resolve fails the case (eval-tools both flavors, eval-suite, eval-selection,
  `runCase()`) with an error naming it — "record reference {{ref:entry:Gone}} does not resolve: no entry named 'Gone'
  in this scope (read as account 5)" — instead of ending it as not applicable (`preconditionNotEstablished`). New
  `AgentEvalRecordReferenceNotResolvedException` (no subclass of `AgentEvalPreconditionNotEstablishedException`). What a
  host sees differently: such cases count as FAIL / ERROR rows in results and summaries, no longer as N/A.

## 2.0.1

Fixes of the connections admin, web only (no PHP change, no public API change). Host step: translate the 11 new text
keys (`%name% asked.`, `It is the only account that can do this there.`, `only account`, `today, %time%`,
`yesterday, %time%` in the new context `agent-connection-day-time`, and in the context
`agent-connection-refusal-reason`: `not shared`, `only in its owner's own conversations`, `the consent at the provider
is missing`, `never on its own in a team`, `paused`, `stays with its owner`).

- fix(connections): the notice of a refusal link names when the agent was stopped ("· today, 14:02"); it read
  `created`, which the wire does not carry, and now reads the change's `changeHistory.createdTime`.
- fix(connections): the refusal notice names a team by the client's team name (`useAgentConnectionTeamNameOf`), never
  the server's English description of a space.
- feat(connections): the history's sentence rows date a change as "today, 14:02", "yesterday, 18:44", "9 Dec, 16:20"
  (`AgentConnectionDayTime`, `agentConnectionDayKindOf`); a stopped step reads "<agent>" in the who column and its
  reason in the sentence ("Mail in Admin-Team: not shared. Jana asked."), no "Reason: as the connection" note.
- feat(connections): the team row of an account names it as the team's first choice when it is the only account that
  can do a capability there ("only account", `agentConnectionOnlyAccountCapabilitiesOf`).
- fix(connections): the footnote of Standard-Accounts names an account that may not once per reason with all its
  capabilities (`agentConnectionNotAllowedGroupsOf`), not once per capability; a capability with exactly one account
  and no standard shows that account with "only account" instead of a select set to "asks every time".
- feat(connections): the list tab "Standard-Accounts" shows only while a real choice exists: two connected accounts
  offer the same capability above OFF (`agentConnectionsHaveStandardChoice`); one account per capability leaves no tab.
- fix(connections): the history never shows a change's stored `placeLabel` (the server's English description of the
  conversation's place); a team is named on the client, a change without a team names no place.

## 2.0.0

**BREAKING: major release 2.0.0.** The connections admin is one page per account (tabs rights, channels, people,
folders, signature, history) with one write per fact. Removed: the route `POST /connections/{id}/level`, the shared
settings fields of `POST /connections/{id}/settings`, `AgentConnection::$isDefaultForItsCapabilities` with its column,
the host seam `resolveSharedCapabilities()` and the older web connection components. A host adopts it with the steps
at the end of this entry.

- **BREAKING: `POST /connections/{id}/level` is removed** (404). A cell write is `POST /connections/{id}/placeLevel`
  with the place `owner`; the request DTO `AdminAgentConnectionLevelPostRequestDto` is deleted.
- **BREAKING: `POST /connections/{id}/settings` takes `displayName` and `paused` only** (pause for every provider).
  `visibility`, `targetAgentSpaceId`, `sharedCapabilities`, `scopeBoundaries` and `isDefaultForItsCapabilities` are
  no longer read: sharing is `POST …/release` or `…/placeLevel`, reading limits `POST …/readBoundary`, the standard
  account `POST …/main`. **BREAKING: the controller seam `resolveSharedCapabilities()` no longer exists**; a host
  override of it is dead code and can go.
- **BREAKING: the standard account of the owner's own conversations is a mark per capability on the owner's
  permission row** (`AgentConnectionPermission::$isMain`, column `AgentConnectionPermissions.isMain`).
  `AgentConnection::$isDefaultForItsCapabilities` is removed. `POST /connections/{id}/main` takes `agentSpaceId` null
  for the owner's own conversations (`AgentConnectionMainMark::$agentSpaceId` nullable); `GET /connections/choice`
  takes `ownPlace=1` and answers `placeKey` with a nullable `agentSpaceId`. The MCP summary's `isDefault` and the
  connection picker's default come from the owner's standard account per capability. Data step
  `app:agent:connections:redesign-data-step` (below).
- `POST /connections/purposes/confirm` (new): confirms what several older accounts are for; stores the purpose only,
  never a level, one PURPOSE history entry without a `fromValue` (not revertible); one refusal stores nothing
  (`AgentConnectionPermissionSettingsService::confirmPurpose()`, `requirePurposeConfirmable()`).
- Every profile row names its picker steps (`AgentConnectionPermissionRow::$steps`, `AgentConnectionPermission::LEVEL_STEPS`,
  `stepsOfCapability()`, `stepOfLevel()`); the owner's cell carries `isMain`.
- `GET /connections/{id}/actions` (new): the action log of an account, paged (`limit` 1–200, `offset`, `totalCount`).
- A folder (drive root) has its own FILES step per team: a `FOLDER_LEVEL` line in the release of that space
  (`AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL`, `POST /driveRoots/{id}/teamLevel`), kept when the release is
  replaced, never taken from a request; it only lowers. The drive answers carry `placeLevels` per root (the owner and
  each team, `AgentConnectionDriveRootPlaceLevel`). No data step: a folder without a line works as before.
- The links the package builds (refusal, owner request, proposal, chat messages) open the account page
  `<settingsPagePath>/<id>/rights?capability=…&place=…[&cell=edit][&refusal=<id>]`
  (`AgentConnectionsConfiguration::buildConnectionPageUrl()`, `CONNECTION_PAGE_TAB_*`); a refusal link names its
  REFUSED history entry (`AgentConnectionOperation::$refusalChangeId`).
- `app:agent:connections:sweep` ends sign-ins abandoned for a day (`AgentConnectionsService::endAbandonedSignIns()`:
  deleted when nothing references them, else REVOKED); `GET /connections` no longer lists IN_PROGRESS rows.
- **BREAKING (web, `@mgamadeus/ddd-agents/admin`):** the account page and the new list are package components
  (`AgentConnectionAccountScreen`, `AgentConnectionsScreen` now from the list screen with `AgentConnectionsHostProps`
  and the host's `hrefOf`, `buildAgentConnectionsHrefs`, `agentConnectionsRedirectOf`, `AGENT_CONNECTION_ACCOUNT_TABS`,
  `AGENT_CONNECTIONS_LIST_TABS`). Removed exports: `AgentConnectionsPanel` (`AgentConnectionsPanelParts`,
  `AgentConnectionsPanelProps`, `AGENT_CONNECTIONS_URL_KEYS`), `AgentConnectionApproverDialog`,
  `AgentConnectionCardPermissions`, `AgentConnectionCompareCheckbox`, `AgentConnectionCompareSelection`,
  `AgentConnectionLevelArg`, `AgentConnectionPermissionCeilings`, `AgentConnectionPermissionCellEditor`
  (`AgentConnectionPermissionCellEdit`), `AgentConnectionPermissionChoice`, `AgentConnectionPermissionExplainer`,
  `AgentConnectionPermissionGroupHeading`, `AgentConnectionPermissionPresets`, `AgentConnectionPermissionProfileView`,
  `AgentConnectionPermissionRuleStrip`, `AgentConnectionPermissionsActions`, `AgentConnectionPermissionsComparison`,
  `AgentConnectionRecentlyStopped` (with their props types). The Slack bot's channels and people are tabs of its
  account; its conversations stay on the Slack screen.

**Host steps (in this order):**

1. Additive DDL: `AgentConnectionPermissions.isMain` (boolean, default false, with its index), e.g. the schema diff of
   the tables `AgentConnectionPermissions` and `AgentConnections` without drops.
2. Data step: `app:agent:connections:redesign-data-step` (a dry run lists what would move), then `--apply`. Each
   connection that carried `isDefaultForItsCapabilities` becomes the owner's standard account for every capability
   above OFF; a capability where the owner already has another standard account is skipped and listed. Idempotent;
   no level, release or access changes; without the old column it reports nothing to move.
3. Deploy the code; then `app:mcp:clear-cache --onlyPackageCaches`.
4. Drop DDL: the schema diff with drops removes `AgentConnections.isDefaultForItsCapabilities` and its index.
5. Page route `<settingsPagePath>/[connectionId]/[[...tab]]` rendering `AgentConnectionAccountScreen` (tabs `rights`,
   `channels`, `people`, `folders`, `signature`, `history`; query `capability`, `place`, `needed`, `cell=edit`,
   `refusal`, `channel`, `folder`, `reconnect=1`) and the list at `<settingsPagePath>` (`?tab=standard`,
   `?tab=history`); the host passes `hrefOf` / navigation.
6. Redirects of the older query links on the list page (they stay in chat history and chat messages):
   `?profile=<id>` → `/<id>`; `?levels=<id>&capability=&level=` → `/<id>?capability=…&place=owner&cell=edit&needed=…`;
   `?connection=<id>&driveRoot=<rootId>` → `/<id>/folders?folder=<rootId>`; `?slack=<id>` → `/<id>/channels`;
   `?connection=<id>&reconnect=1` → `/<id>/rights?reconnect=1`; the OAuth return `?connected=<id>` → `/<id>/rights`
   (`agentConnectionsRedirectOf()` computes them).
7. Text keys: the new web keys of `web/src/i18n-keys.json` (account page, list, pickers); the six level names ending in
   "… with approval" read as "asks first" in the new screens: retranslate these six in every language.
8. A host screen that embedded the removed connections panel links to the account pages instead.

## 1.1.9

- **Fixed (security of the budget cap): a cron that does not fire every day passed the firings-per-day cap on the
  days it did not fire.** No host step. `AIConversationScheduleCreationLimits::countCronFiringsPerDay()` counted the
  next 24 hours as they came: a weekday cron (`*/5 8-18 * * 1-5`, 132 firings a weekday) counted 0 on a Saturday and
  passed a cap of 4, a monthly one passed on almost every day. It now counts a day the cron fires on (day-of-month,
  month and day-of-week set to `*`, `buildEveryDayCronExpression()`). An existing schedule is not re-checked: the cap
  applies on its next create or cron edit.

## 1.1.8

- **On a phone the voice start button sits concentric in the resting composer's pill.** No host step. The action
  slot of the resting pill is at least one control (40 px) wide and centres what it holds: the 32 px voice start
  button stood 2 px from the pill's right edge and 6 px from its top and bottom, now 6 px on all three sides. A 40 px
  control (the send button) keeps its place.

## 1.1.7

- **A background job that ended no longer shows as running.** No host step. Every end of a job (the end a check reads,
  a job no provider knows, the deadline of the check and of the reaper, the agent's and the owner's stop, the stamp of
  a stopped, cancelled or deleted conversation, a tool call the turn answered itself) clears `liveStatus` and sets
  `updated` in the same statement; the other writes of the row (check claim, reading, moved check or deadline, outcome,
  report stamp) set `updated` too. A job read with an end state never carries a live status
  (`AgentBackgroundJob::clearLiveStatusWhenEnded()`, applied by `DBAgentBackgroundJob::postProcessAfterMapping()` and
  the trace), so rows an older version stored with `state = SUCCEEDED` and `liveStatus = RUNNING` show as ended without
  a migration. A read whose select leaves `liveStatus` out gets none filled in (added by the knowledge pass).
- **The text excerpts of the admin conversations list keep code as written.** No host step. The excerpt reader of the
  list screen (`AgentConversationsScreen`) keeps the content of inline code spans and fenced code blocks verbatim (only
  the backticks, fences and info string go) and strips `**` / `__` only where they pair up as bold, never inside a
  word: `python3 -c "print(2**10)"` no longer reads `print(210)`. The CSV export uses the same reader.

## 1.1.6

- **Tenants of a worker that switches database scopes are kept apart in the shared caches by key, never by clearing a
  cache.** No host step. Every cache, lock and counter key the package builds from database content (an id of an
  account, space, conversation, connection or call, or a value read from a table) gets the active scope in front:
  `AgentDatabaseScopeCacheKeys::buildScopeKeyPart()` / `buildScopedKey()` (new static library `DDD\Domain\AI\Libs\Caches\`),
  `scope-<16 hex>.`, the scope without its generation. Without an active scope (every host that does not switch) the
  keys are byte-identical. Covered: the base system prompt, its template, the space context and the inputs versions;
  the admin read cache; the realtime mailboxes and the client presence statements; the activity lines (locks, budgets,
  turn feed); live tool phases; model switch continuations; the connection read cache and its generations, the Google
  token refresh lock, the drive root places, the Slack workspace reads and the once-per-hour line claims; the voice
  end-after-goodbye and answering-client keys; the runtime settings (cache group and process memo); the cursors of the
  snapshot strip and the capabilities compaction; the `Agent.UI` screen counters; the evaluation screens. The MariaDB
  session lock of the message index takes the scope like Core's named locks
  (`AIConversationMessagesService::buildMessageIndexServerLockName()`). New key builders:
  `AgentClientPresenceService::buildPresenceKey()`, `AgentUIMCPPackage::buildCounterKeyOfUserTurn()`,
  `AgentRuntimeSettingsService::buildSettingsCacheKey()` / `buildEnvironmentMemoKey()`,
  `AgentBaseSystemPromptCacheService::buildInputsVersionKey()`. Content-addressed, configuration, random-id,
  provider-id and platform-wide keys stay as they are; the list: skill `ddd-module-agents-specialist` ›
  `references/transports-and-workers.md`. Requires `mgamadeus/ddd` ^4.1.0.
- **The process memo of root purposes is kept per database scope** (added by the knowledge pass): a worker that
  switched tenants read the purpose of the other tenant's root conversation with the same id outside a run, and with
  it the blocked tools of a delegation child. `AIConversationPurposesService::buildRootConversationMemoKey()`;
  unchanged without a scope. A host that already switches scopes deploys this version without overlap of old and new
  workers (old and new processes use different keys for the overlap).

## 1.1.5

- **Clear owner words are no longer answered in the configured language because of a URL or a neighbour language.**
  A message in plain German with a Luxembourg URL got the written answer de 0.89 / lb 0.11 (confidence 0.88), below
  the 0.9 floor, and the turn fell back to the configured language. Three changes of the reply-language site:
  - **The language question no longer sees URLs, mail addresses, paths and code.** The owner's words are cleaned by the
    same rule as the words-without-a-language check (`AgentReplyLanguageDecision::removeTokensWithoutLanguageEvidence()`,
    `TOKENS_WITHOUT_LANGUAGE_EVIDENCE_PATTERNS`, now shared by both). The rule also removes bare lower-case hosts
    (`example.lu`), file paths and code identifiers (`snake_case`, `Foo::bar`, `call()`), so the deterministic check
    counts fewer words in such messages. A message that is only such tokens is sent as it is and stays undetermined.
  - **Start and end of the message.** Instead of its last 40 words, the question reads the first 30 and the last 30
    words of the newest owner message, at most 600 characters
    (`AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion()`, `LANGUAGE_SAMPLE_*`; override point
    `AgentReplyLanguageDecisionsService::buildOwnerWordsForLanguageQuestion()`). `AIConversationOwnerTurns::buildRecentOwnerWords()`
    takes `null` for every word.
  - **Margin rule for the written answer.** Below 0.9 the written language still decides when it is the unique top
    answer with at least `AI.replyLanguage.minimumWrittenProbabilityWithMargin` (default 0.8) and leads the next
    language (abstentions not counted) by at least `AI.replyLanguage.minimumWrittenMarginOverSecondLanguage`
    (default 0.5); a close split (de 0.6 / lb 0.4) stays no answer. New settings file `config/app/AI/replyLanguage.php`,
    read per key (`AgentReplyLanguageSettings`); a margin of 1.0 switches the rule off. Request, directive and anchor
    keep the plain floor. The written answer's distribution is now read
    (`ArgusAgentTurnStartDecision::$writtenProbabilities`, `getLanguageAnswerChoices()`) and kept on the stamp
    (`AgentReplyLanguageDecision::$writtenProbabilities`); the decision outcome and the trace carry
    `writtenDecidedByMargin`. `resolveByRecency()` takes the distribution and the settings as two optional last
    arguments (without them: the plain floor, as before). `app:agent:decision-fixtures` cleans, samples and resolves
    like the live site.
- **The cleaning of the owner's words keeps more real words; the sample never splits a word.** A bare host needs an
  ending of two or three letters or a common longer one (`info`, `shop`, `online`, …), so a missing space after a full
  stop (`gut.danke`, `ja.nein`) stays words; inline code never opens right after a letter (`geht`s`, `hab`s`) and never
  spans a line. The start and the end of a sampled message are cut at a word boundary. A margin of 1.0 now switches the
  margin rule off also for a one-answer distribution (`{"de": 1.0}` with a stated confidence below 0.9).
- **A broken config file no longer hides behind the scan-state default.**
  `AgentConversationFileStatesService::isScanStateShownToEveryReader()` reads `AI.conversationFiles.scanStateForEveryReader`
  with `Config::getSetting()`; only a missing key takes the default (true). The catch of every error is gone, and the
  switch is read before the provider's guarded call, so a config file that cannot be read throws instead of silently
  answering the default.

## 1.1.4

- **A tool call the model echoed as text no longer reaches the owner.** A model sometimes wrote a call as visible text
  (`{"name":"<tool>","arguments":{…}}`, followed by its own commentary) and made the same call for real in the same
  response; the echo was stored as an assistant text row and shown in the chat. Before the text of a response is
  stored, the loop now removes such an echo when its name and arguments equal a real call of the same response
  (arguments compared as decoded JSON, key order irrelevant): bare or in a ```` ```json ```` fence, in the forms
  `name` + `arguments` (call_tool, Chat Completions, Responses) and `name` + `input` (Messages), several per text, a
  `call_tool` echo standing for the call it wraps (`AgentEchoedToolCallText`, `AgentEchoedToolCall`,
  `AgentEchoedToolCalls`, `AIConversationAgentService::removeToolCallsEchoedInText()`). With the echo go its fenced
  block, or — for a bare echo that starts its paragraph — the rest of its line; prose around an echo, the following
  lines and the next paragraph stay. A prose head that held only the echo writes no row, like a prose-less tool step.
  Every wire passes the hook; the live voice transcript does not (it was spoken already). The scan reads at most
  `AgentEchoedToolCallText::MAX_SCANNED_BYTES` (2 MB) per text, so a long text full of unclosed braces stays cheap.
  - **An echo without a matching call stays** (no call of that tool in the response, or other arguments) and is never
    executed; the trace warns.
  - **New turn event kind `echoedToolCallText`** (always on, `AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT`):
    one per step with an echo, naming each tool, its outcome (`removed`, `keptNotCalled`, `keptArgumentsDiffer`) and
    the removed characters; a DEBUG decision step "Echoed tool call" of the turn trace (web label in
    `web/src/i18n-keys.json`). No schema change: the kind is a value of the existing column.

## 1.1.3

- **A refused calendar entry is no longer offered "to send".** When the owner's own step through his personal
  connection was refused in a shared place, the ways out the model read asked "Shall I send it through your own
  account?" for every kind of step (`AgentConnectionOperationsService::buildWaysOutGuidance()`), so the agent offered to
  "send" a calendar entry. The wording now follows the step: only a SEND (a mail, a chat post) says "send it"; every
  other step reads "Shall I do it through your own account?" (`AgentConnectionOperationsService::buildOwnerRequestOfferQuestion()`,
  new owner-facing key `ownerRequest.offerStep`). The Slack cards and the web widget follow the same rule
  (`ConnectionPermissionRefusalConversationWidget::isSendStep()`, web `isSendStep()`: both count only the operation
  SEND). The path is also no longer offered where it cannot help: the owner's request skips only the release of the
  place, so a connection whose own level or the application's ceiling stays below the step (a calendar on READ) gets
  no "through your own account" offer (`AgentConnectionOperationsService::canOwnerRequestRunStep()`); raising its
  level is the way out.
  - **What an owner notices:** for such a step the web widget no longer shows "Once through my own account", the
    model no longer proposes it, and in a Slack thread without a connection "for the agent" the owner gets no
    ephemeral offer at all (before, the offer led to a second refusal). The widget's chain still names the
    connection's level as the stop.
  - **New text keys** (owner-facing, through `AgentConnectionsService::getOwnerFacingText()`): `ownerRequest.offerStep`;
    Slack `permissions.slack.ownerRequestOfferStep`, `permissions.slack.ownAccountOnceStepMessage`,
    `permissions.slack.useAgentConnectionStepButton`, `permissions.slack.useAgentConnectionStepMessage`,
    `permissions.slack.declinedAgentStepOffer`, `permissions.slack.releaseRequestOnlyOnceStep`,
    `permissions.slack.dismissedStep`; web (`web/src/i18n-keys.json`) "Yes, do it through my own account (connection
    %connectionId%), only this once." and "Do it with "%connectionName%" (connection %connectionId%).". A SEND keeps
    the old keys, so its translation stays. Every other step reads the new key: a host that translated
    `ownerRequest.offer`, the Slack keys or the web texts shows the English default there until it adds the `…Step`
    keys. The new keys deliberately do not fall back to the old ones, which say "send".
- **The own-account offer follows the gate's own answer.** `AgentConnectionOperationsService::canOwnerRequestRunStep()`
  asked the switch (`AgentConnectionsService::isOwnerRequestAllowed()`), not the gate's host hook
  `AgentConnectionsService::mayUseOnOwnerRequest()`, so a host that forbids or narrows the owner's request there still
  saw the offer, and the request was refused again. It now asks that hook, and it offers nothing in an unattended run
  (a schedule, an admin task), where the gate refuses the request anyway.

## 1.1.2

- **Tool arguments reach the tool byte for byte.** The executor filled a tool's request DTO through the framework's
  browser hydration, which runs HTMLPurifier over every string: an SVG, HTML, XML or JSX argument was emptied or
  mangled without an error (`writeWorkspaceFile` wrote 0 bytes, a shell heredoc lost its body). The DTO is now filled
  without input sanitising (`MCPToolExecutorService::hydrateToolRequestDto()`, same rules otherwise: required
  properties, `Content-Language`, validation); a DTO that overrides `setPropertiesFromRequest()` (query options) keeps
  its override and gets its string arguments back as sent (`MCPToolExecutorService::restoreStringArgumentsAsSent()`).
  The HTTP-MCP mount hands on the `params.arguments` of the body as the client sent them
  (`MCPController::findToolCallArgumentsAsSent()`). HTTP endpoints are unchanged (still purified). Markup sinks guard
  at output: the mail body (`Datafilter::sanitizeHtml()`, unchanged), Slack text (escaped, unchanged), names people
  read (`UnsafeNameCharacters`, unchanged), and now the description of a Google Calendar event, which Google renders as
  HTML (`AgentConnectionCalendarEvent::buildDescriptionForProvider()`: markup sanitised, plain text unchanged). An
  application whose own tool prints an argument as raw HTML sanitises it there.
- **`describeStorage` is no longer removed as an injection.** Its rules ("keep …", "never …") were scored as
  instructions aimed at an AI by the tool-result screen and the turn's answer was discarded. `describeStorage` and
  `getConversationModel` declare `MCPToolReturnsTrustedContent`: their results are the platform's and the host's own
  text and are not screened. A storage facts provider (`AgentStorageFactsProvider`) names places as patterns, never a
  drive's, folder's or file's name and never third-party text. Nothing to change in an application.
- **Sheets: a formula that fetches from outside the sheet is refused.** Cells are written as the user enters them, so
  text starting with `=` becomes a formula, also text copied from a web page or a mail. `updateSheetRange`,
  `appendSheetRows` and `createGoogleDocument` (SHEET) refuse a cell calling IMPORTXML, IMPORTHTML, IMPORTDATA,
  IMPORTFEED, IMPORTRANGE or IMAGE (`AgentConnectionSheetRange::EXTERNAL_DATA_FORMULA_FUNCTIONS`,
  `AgentConnectionSheetRange::findExternalDataFormulaFunction()`), before the owner is asked: such a formula could carry
  the sheet's data to another address. Plain formulas stay; a text with a leading apostrophe stays text. Nothing to
  change in an application.

## 1.1.1

- **Mail: a reply left without its thread fields is named as a new mail.** `draftMail` and `sendMail` without
  `threadId` and `inReplyToInternetMessageId`, addressed to the sender of a thread the conversation read with
  `readMailThread`, add a platform note (`AgentConnectionsMailMCPPackage::NEW_MAIL_TO_THREAD_SENDER_NOTE`): the mail
  goes out as a NEW mail, and the note names the thread id and the `inReplyToInternetMessageId` to pass for a reply. A
  send that waits for the owner's yes carries the note on its refusal text. The threads come from the conversation's
  own `readMailThread` calls; their senders from one audited, cached thread read per thread (at most three). The mail
  is never stopped. Nothing to change in an application.
- **Mail: the reply-mail note quotes the sender's internet message id only when it is a plain msg-id.** The id comes
  from the other party's header; one with a quote, colon, space or backtick, or longer than 100 characters on a side
  of the `@` (`AgentConnectionsMailMCPPackage::QUOTABLE_INTERNET_MESSAGE_ID_PATTERN`), is named by the fallback text
  instead. Nothing to change in an application.

## 1.1.0

- **Web: the agent names itself on a proposed permission step.** `ExtendConnectionPermission` (the simple notice and
  the ladder form) opens with a line "%agentName% suggests" (`AgentsEnvironment.agentDisplayName`), "Suggested by the
  agent" when the app names no agent; both are new text keys in `i18n-keys.json` (`%agentName% suggests`, `Suggested
  by the agent`). A host may set:
  - `--agents-proposal-eyebrow-color`: the line's colour, a design-language role meant for every widget in which the
    agent proposes a step (`AgentProposalEyebrow`); unset, the muted text colour `--agents-fg-light`.
  - `AgentsEnvironment.showsProposalEyebrow: false`: hides the line (default `true`).

  A host that sets nothing sees the new line in the muted colour; it translates the two keys like every other text.

## 1.0.0

**BREAKING: major release 1.0.0.** Every env variable the package reads has a new name, and no setting is read from
the environment any more. Old names are not read beside the new ones: no alias, no fallback. The renames ship in
`renames.json` (kind `envVar`); `vendor/bin/ddd-renames` finds and rewrites them in an application. Requires
mgamadeus/ddd 4.0, mgamadeus/ddd-ai 4.0 and mgamadeus/ddd-argus 2.0 (their env renames: their changelogs).

- **Renamed env variables:**

  | Old | New |
  |---|---|
  | `AGENT_CONNECTIONS_CREDENTIALS_KEY` | `AI_AGENT_CONNECTIONS_ENCRYPTION_KEY` |
  | `AGENT_CONNECTIONS_GOOGLE_CLIENT_SECRET` | `AI_AGENT_CONNECTIONS_GOOGLE_CLIENT_SECRET` |
  | `AGENT_CONNECTIONS_SLACK_BOT_TOKEN` / `_SIGNING_SECRET` / `_APP_TOKEN` | `AI_AGENT_CONNECTIONS_SLACK_BOT_TOKEN` / `_SIGNING_SECRET` / `_APP_TOKEN` |
  | `API_OPENAI_KEY`, `API_OPENAI_REALTIME_API_KEY` | `AI_OPENAI_API_KEY` |
  | `AGENT_TRACE` | `DEV_AI_AGENT_TRACE_ENABLED` (a developer switch) |
  | `AGENT_EGRESS` | `DEV_AI_AGENT_EGRESS` (a developer switch, value `litellm`) |
  | `PUBLIC_URL` (the OAuth redirect base of AgentConnections) | `APP_PUBLIC_URL` (Core's name) |

- **OpenAI: one key name.** Every direct OpenAI caller reads `AI_OPENAI_API_KEY`: the direct OpenAI egress of the
  agent (the chain `API_OPENAI_KEY`, else `API_OPENAI_REALTIME_API_KEY` is gone;
  `ArgusAIAgentConversation::OPENAI_DIRECT_API_KEY_ENV_NAMES` became `OPENAI_DIRECT_API_KEY_ENV_NAME`) and the default
  of the voice adapter (`OpenAILiveVoiceProviderAdapter::DEFAULT_API_KEY_ENVIRONMENT_VARIABLE`, the shipped
  `AI.agentVoice` `provider.openAiLive.apiKeyEnvironmentVariable`). The voice adapter's env name stays a setting: **a
  host whose voice used another OpenAI key than the egress** (a project of its own) keeps that key under a name of its
  choice and names it in `provider.openAiLive.apiKeyEnvironmentVariable` of its `config/app/AI/agentVoice.php`;
  `renames.json` maps both old names to `AI_OPENAI_API_KEY` and cannot know that.
- **Developer switches.** `DEV_AI_AGENT_TRACE_ENABLED` and `DEV_AI_AGENT_EGRESS` are set inline for one process and
  read raw from the process environment (`$_SERVER`, `getenv()`), never from an env file; a server env never sets
  them (`AgentEnvironmentVariables`).
- **Settings only, the env overrides are gone:** `AGENT_UNLOAD_GRANULARITY` (the setting
  `AI.contextRetention.unloadGranularity`) and `AGENT_SUB_SKILL_TOOL_DISCOVERY` (the setting
  `AI.agentSkills.subSkillToolDiscovery`, new file `config/app/AI/agentSkills.php`, read per key; constant
  `SubSkillToolDiscovery::SETTING`). The evaluation commands (`app:agent:eval-suite`, `app:agent:eval-selection`,
  `app:agent:eval-tools`) take them as arms: `--unload-granularity=skill|tool` (set on each conversation of the run)
  and `--sub-skill-tool-discovery=<mode>` (for the run's process and its child processes,
  `SubSkillToolDiscovery::setModeOfThisProcess()`, `AgentEvalArmOptionsTrait::applyProcessWideEvalArms()`).
- **Removed: the per-application env names.** `furtherEnvironmentVariableNames` of `AI.agentApplicationNames`,
  `AgentApplicationNames::getFurtherEnvironmentVariableName()`, `AgentEnvironmentVariables::getNamesInReadOrder()`,
  `AgentEnvironmentVariables::UNLOAD_GRANULARITY` / `SUB_SKILL_TOOL_DISCOVERY`,
  `ContextRetentionSettings::ENV_UNLOAD_GRANULARITY`, `SubSkillToolDiscovery::ENVIRONMENT_VARIABLE`. The trace line
  prefix and the console label of `AI.agentApplicationNames` stay. A host that set the switches under names of its
  own sets the `DEV_` names (or the settings) instead.
- **AgentConnections settings that lived in the env:** the Google client id is the setting
  `adapters.GOOGLE.clientId` only (`clientIdEnvironmentVariable`, `AgentConnectionAdapterSettings::$clientIdEnvironmentVariable`
  and `AGENT_CONNECTIONS_GOOGLE_CLIENT_ID` are gone); the outside-production allow-list is the setting
  `nonProductionAllowedRecipients` (a list of addresses; it replaces `nonProductionAllowedRecipientsEnvironmentVariable`
  and `AGENT_CONNECTIONS_NON_PROD_ALLOWED_RECIPIENTS`, a value per stage in a stage file).
  `AgentConnectionsConfiguration::DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE` /
  `DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE` name the defaults.

Host steps:

1. Take Core 4.0 first (its changelog and `references/ddd-4.0-migration.md`), with ddd-ai 4.0 and ddd-argus 2.0.
2. **Rename the env variables** in `.env`, `.env.local`, CI and container values and the secret-manager entries after
   the table above; `vendor/bin/ddd-renames` lists every hit in the repository, `--apply` writes them; the cluster and
   the secret manager are renamed by hand. **Carry the value of `AGENT_CONNECTIONS_CREDENTIALS_KEY` over unchanged**
   to `AI_AGENT_CONNECTIONS_ENCRYPTION_KEY`: a new key makes every stored connection credential unreadable.
3. Two different OpenAI keys (egress and voice): keep one as `AI_OPENAI_API_KEY`, name the voice key's variable in
   `provider.openAiLive.apiKeyEnvironmentVariable`.
4. Move what lived only in the env into config: `AI.contextRetention.unloadGranularity`,
   `AI.agentSkills.subSkillToolDiscovery`, `AI.agentConnections.adapters.GOOGLE.clientId`,
   `AI.agentConnections.nonProductionAllowedRecipients`; drop `furtherEnvironmentVariableNames` from the host's
   `config/app/AI/agentApplicationNames.php` and the env lines it pointed at.
5. Eval scripts that set `AGENT_UNLOAD_GRANULARITY` / `AGENT_SUB_SKILL_TOOL_DISCOVERY` inline pass the options instead.
6. **These config keys are no longer read** (remove them from your override files; a kept key is silently ignored):
   `AI.agentConnections.adapters.<ADAPTER>.clientIdEnvironmentVariable`,
   `AI.agentConnections.nonProductionAllowedRecipientsEnvironmentVariable`,
   `AI.agentApplicationNames.furtherEnvironmentVariableNames`.
7. Tests that set a mode through `$_ENV` use the test API of Core 4.0 instead: `SubSkillToolDiscovery::ENVIRONMENT_VARIABLE`
   is gone (`Config::overrideSettingForTest(SubSkillToolDiscovery::SETTING, …)`), and so is
   `ContextRetentionSettings::ENV_UNLOAD_GRANULARITY` (override `AI.contextRetention.unloadGranularity`); reset with
   `Config::resetSettingOverridesForTest()`.

## 0.50.3

- fix(evals): the picture check after a run (`expect.imagesAfterRun`) reads a picture with transparency twice: by its
  transparency and laid onto white (`AgentEvalImageChecksService::buildFingerprintReadings()`, answering the set
  `AgentEvalImageFingerprints`; `AgentEvalImageFingerprintsService::fingerprintBytes()` with `$isFlattenedOntoWhite`),
  the best pair of readings against the references counts (`AgentEvalImageFingerprints::findBestSimilarityWith()`;
  references cached as readings by `AgentEvalImageChecksService::getReferenceFingerprints()`). A logo on an opaque fill
  with transparent surroundings, e.g. a round emblem padded onto a transparent canvas to reach a slot's minimum size,
  had the outline of its fill as its ink and missed its opaque reference (0.48 and 0.73 against 0.78 in a host's
  scenarios; the same case reads 0.96 now).
- fix(task-plan): a finished plan whose item is `blocked` with `requiresUserAction` is not retired while an owner
  step of the conversation is still open (`AIConversationTaskPlanRecordService::isTaskPlanWaitingForAnOpenOwnerStep()`,
  `TaskPlanItems::hasBlockedItemsAwaitingTheOwner()`, `AgentStepConfirmationsService::hasOpenStepsOfConversation()`).
  Before, the plan retired at the accepted final answer, the step click opened a turn by a signal (which reopens no
  finished plan), and `set_task_status` on the item that waited for the click answered "No task plan exists yet".
- fix(evals): the owner's click of an evaluation run (`[[ownerStep:run]]` / `[[ownerStep:discard]]`) looks for the open
  step among every stored row of the conversation (`AgentEvalRunnerService::findMessagesShownToTheOwner()`, moved up
  from the judged run, which read the stored rows already), not only the rows in memory. The loop replaces the set in
  memory with the context tail past the compaction cover edge, and a tool call run in a child process writes its widget
  row only to the database, below rows written later; the click then answered `noStepShown` while the step stayed open.

## 0.50.2

- fix(reply-language): a turn without owner words keeps the conversation's reply language. A newer owner row without
  words (`AIConversationMessage::carriesWords()` false: an attachment alone, an empty text) no longer drops the applied
  decision of the earlier owner turn to the configured language
  (`AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords()`, in `AIConversation::getAppliedReplyLanguageDecision()`
  and in the language of a stopped turn). A turn a signal started (a step click) adds no owner row and keeps the stamp
  of the newest owner message as before. Only a conversation without an applied decision uses the configured
  language. Seen in a host's judged runs: German conversations answered in English (configured language) after a
  turn without owner words.

## 0.50.1

- feat(drives): the agent's own material with content from outside says both who made it and where its content came
  from. New states `AgentDriveFile::STATE_OWN_WEB_DOWNLOAD` (`your web download of this conversation (content from
  the web)`) and `AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT`; `AgentDriveFile::STATES_WITH_THIRD_PARTY_CONTENT`
  lists the three states whose content stays untrusted. A store that knows the conversation's own material sets them
  (ddd-clouddrive). The Storage skill says such files are the agent's own intermediate material. Seen in a sponsor
  import: the agent read its own web downloads, listed as `written by a third party`, as foreign and left them behind
  on "clean up your intermediate files".
- feat(task-plan): a hint, never a gate, when a plan item that asks to delete or clean up is closed `done` while no
  completed call of the turn removed anything (`TaskPlanItemTickGate::REMOVAL_ITEM_PATTERN`,
  `TaskPlanItemTickGate::REMOVAL_HINT_LINE`; a removal is a DELETE tool or a shell `rm`,
  `AIConversationToolCallHistory::hasCompletedRemovalAfterIndex()`). The tick applies.

## 0.50.0

- feat(eval): the drive check after a run (`expect.driveAfterRun`, `AgentEvalDriveAfterRunCheck`,
  `AgentEvalDrivePathExpectation(s)`, `AgentEvalDriveChecksService`): `present` / `absent` path patterns (`*`, `**`,
  `?`, `minCount`, `maxCount`) over the case's drive, listed through the drive stores in the case's workspace.
- feat(eval): the picture check after a run (`expect.imagesAfterRun`, `AgentEvalImagesAfterRunCheck`,
  `AgentEvalImageExpectation(s)`, `AgentEvalImageChecksService`): a harness read names the stored pictures, each is
  compared with reference pictures by a perceptual fingerprint (`AgentEvalImageFingerprint`,
  `AgentEvalImageFingerprintsService`: ink of the picture, DCT and difference hash), `minSimilarity`, `absent`.
- Both checks run after the agent's run and before the state check's cleanup, inside a restore bracket before the
  revert (`AgentEvalRunOptions::$driveAfterRunCheckInsideRestore`, `$imagesAfterRunCheckInsideRestore`,
  `$artifactCheckFailuresInsideRestore`; `AgentEvalRunnerService::evaluateArtifactChecksAfterRun()`,
  `evaluateArtifactChecksInsideRestore()`, `evaluateImagesAfterRun()`), in both flavors of `app:agent:eval-tools`.
- feat(eval): a case's own world of the FAKE connections (`fakeConnectionWorld`, `AgentEvalFakeConnectionWorld`): a
  JSON file or an inline world, merged onto the configured fixture or replacing it, mail attachments from files
  (`contentFile`); seeded before the run, reset in the teardown (`AgentEvalRunnerService::seedFakeConnectionWorldOfCase()`,
  `resetFakeConnectionWorldOfRun()`, `AgentEvalRunOptions::$isFakeConnectionWorldSeeded`).
- feat(eval): `scratchFiles[].contentFile`: a scratch file's bytes from a file of the application
  (`AgentEvalScratchFile::readContentFile()`).
- `AgentEvalCase::getFakeConnectionWorld()`, `getDriveAfterRun()`, `getImagesAfterRun()`; a case with a drive or
  picture check counts as one with harness calls (`hasHarnessToolCalls()`).
- feat(skills): `Agent.Storage` also answers a cleanup the owner asks for: list `.agent/` and `work/<conversation>/`
  with `findFiles`, remove the own intermediate files, list again, done only when none is left, name what was removed.

## 0.49.0

- feat(evals): the drift check of a case (`drift: {tool, args?}`, `AgentEvalDriftCheck`). Before the `restore` block
  and the agent, in both flavors and once per case run (`AgentEvalRunnerService::checkDriftOfCase()`), the harness asks
  the tool with structured output whether the outside source of the case's gold (a live page) still holds; it answers
  `{drifted, detail}`. A drifted source makes the case not applicable with the new reason `sourceDrifted`
  (`AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED`, detail `skipped (drift): …`, run line `SKIP`): neither a
  pass nor a fail. A check that answers an error or gives no verdict is a precondition not established; a check that
  throws (its tool is in no package the harness reaches) is an `ERROR` row, as a throwing `restore` step.
  `AgentEvalPreconditionNotEstablishedException::forSourceDrift()`, `isSourceDrift()` and `buildNotApplicableReason()`
  (the commands turn either kind into the row's reason with it).
- feat(evals): harness-only tool packages of modules: `AgentEvalHarnessPackagesProvider` (tag
  `ai.agent_eval_harness_packages_provider`, autoconfigured) and `AgentEvalHarnessPackagesService`;
  `AgentEvalRunnerService::getHarnessPackageClasses()` adds them to every package of every skill, and the restore
  bracket uses it (before: every skill's packages only). The agent is never offered them.

## 0.48.1

- fix(context): the tool-result token budget moves only at a turn change. The budget by fit
  (`AIConversation::resolveToolResultRetention()`) walks only the results before the newest turn initiator; a result
  of the running turn is neither stubbed by the budget nor counted against it. Before, a long turn whose results passed
  `toolResultTokenBudget` stubbed an older result of the same turn on almost every call: the history changed far behind
  every cache marker and those calls read only the base prompt (measured on a 110-call import turn on the Responses
  API: 40 calls at 9 % cached, 89 % of the run's uncached input). The turn window, the unseen floor and the exemption
  of `MCPToolResultIsNeverStubbedByTheBudget` are unchanged.
- feat(context): the running turn is bounded by batch. Compaction never covers the unfinished turn (a chunked turn and
  a delegation child are one turn), so the seen results of the running turn have their own bound: when their sum
  (`toolResultChars` / 4, without the exempt results) passes the high-water mark, their oldest results are stubbed in
  one step until the rest fits the low-water mark; the newest always stays, an unseen result is never stubbed. The walk
  runs forward over the rows, so every call reaches the same batches: one cache miss per batch, not per result. New
  settings `ContextRetentionSettings::$runningTurnToolResultHighWaterTokens` / `$runningTurnToolResultLowWaterTokens`
  (also in a purpose's `contextRetention:` map); defaults 3 × and 1 × `toolResultTokenBudget`
  (`AIConversation::RUNNING_TURN_TOOL_RESULT_HIGH_WATER_BUDGETS`, `RUNNING_TURN_TOOL_RESULT_LOW_WATER_BUDGETS`): on
  four long import turns (56–95 calls) one batch at most per run, a simulated cached share of 92–94 % against
  21–48 % with the sliding budget. Results of `MCPToolResultIsNeverStubbedByTheBudget` tools stay outside the bound.
- fix(wire): the previous call's cache marker on the Responses API follows the newest row a model call stamped with its
  usage (`ArgusAIAgentConversation::$previousCallsStampedRowWirePosition`), with the newest assistant entry as the
  fallback. After a discarded step (a task-plan bounce, a stall) the stamped row is the signal row; the marker before
  the newest assistant entry pointed at an entry the discarded call had not written, and the next call read only the
  base prompt (measured: every call after a bounce).
- fix(wire): a Responses call that does not move the reasoning cut also marks the entry before the recorded cut
  (`previousReasoningAnchorCutWirePosition`, the fourth marker slot): the cut call that set it wrote the cache there,
  so a call whose other markers find no entry reads up to the cut instead of only the base prompt.

## 0.48.0

- feat(inspect): the round view of a conversation (workspace and runs inside the round).
  - One count of the files: each file once, keyed by mount and path, at the first step that stored or named it
    (`AgentConversationWorkspaceService::countFilesByStepId()`, `AgentTraceStep::$fileCount`). The steps add up to the
    round (`AgentTurnTrace::$fileCount`, `AgentTurnSummary::$fileCount`), the rounds to the workspace page's
    `allFileCount`; the page lists a file changed twice once, at its first step, with its newest facts. Before, a file
    stored by a call and again by its job's check counted twice, and the outcome's references added to the rows.
  - Runs: a call whose outcome announced a job through a phase (`ToolCallOutcome::announcesBackgroundJob()`,
    `ToolCallPhase::FOLLOWED_BY_BACKGROUND_JOB`, e.g. a page capture) is a run like a call of a
    `MCPToolRunsAsBackgroundJob` tool, with its foreground and detach window; a call a job names as its start is one too.
    The rule of the counted runs (`AgentInspectRun::countsAsRun()`, `ToolCallOutcome::carriesNotice()`): it detached,
    stored files, carries a notice, failed or held the round past its window. `AgentInspectRun::$isCounted`,
    `AgentInspectRunsPage::$countedRunCount`, `AgentInspectRunsPage::$hasRunningRun`, `AgentTraceStep::$isCountedRun`;
    the counts per round and the round's `runCount` count the counted runs only.
  - The workspace page carries the state split of the files matching the filters (`matchingByteCount`,
    `matchingReleasedCount`, `matchingPendingScanCount`, `matchingBlockedCount`).
  - web: in an opened round the block "Workspace of this round" (`RoundWorkspaceBlock`), the line of each counted run at
    its step (`RoundRunLine`, trace binding `renderStepFooter`), the side column (`RoundSideFacts`) and on a phone the
    sheet `RoundWorkspaceSheet`; the round's chips open the round at its block; "Show the steps" opens the steps blocks
    (no longer the first step's drawer); each steps block names its own share of the files. The tab "Workspace" groups
    by round at "All rounds" and shows big groups as tiles; tiles show the host's thumbnail
    (`renderFileThumbnail`, new screen prop) on a checkerboard. The tab of the jobs counts the counted runs, carries a
    live dot while one runs and lists the short runs apart. A job reads as a sentence by its kind in the reader's
    language (`describeBackgroundJob()`, context `agent-background-job-kind`), never as the provider's English label.
  - No DDL, no new route; the answers of `…/workspaceFiles`, `…/runs` and the trace gain fields (an older web reads
    them as before).
- feat(connections): a Slack conversation and its analysis, two views with one round block and links per round.
  - Links into Slack open in the conversation's workspace (`SlackWorkspaceLinks`, the workspace address from
    `auth.test`: `AgentConnectionSlackBotIdentity::$teamUrl`, `AgentConnectionSlackWorkspaceService::findWorkspaceUrl()`),
    never through `app_redirect`; without a known workspace the link Slack named for the message stays.
  - The trace of a conversation held in a channel names where it runs (`AgentTurnTraces::$chatThread`,
    `AgentTraceChatThread`: connection, conversation row, channel, state, `watchedUntil`
    (`AgentConnectionThread::findWatchEnd()`), rounds and messages read along, the link for a member of the channel, the
    other people's conversations of the same thread); each round its request in the person's own words, its link and
    what was read along after it (`AgentTurnSummary::$originText`, `$originLink`, `$isOriginLinkHidden`,
    `$originThreadMessageId`, `$readAlongAfter`, `AgentTraceChatReadAlong`).
  - The chat conversation read: `link`, `isLinkHidden` (members of the channel only, as for posts), `watchedUntil`,
    `peerConversations`; each turn its round number (`AgentConnectionChatTurnTrace::$turnNumber`); the summaries count
    `roundCount` and `readAlongCount` (read = rounds + read along); the lists name `workspaceUrl`.
  - The conversation list: origin `SLACK` (`AgentInspectFilters::ORIGIN_SLACK`, with `chatChannelId`); `OWNER` no
    longer lists conversations held in Slack; each row names its place (`AgentInspectedConversation::$chatPlace`).
  - web: `AgentConversationRoundTrace` (one round alone, narrow) for "Follow it" in the Slack view (chat binding
    `renderRoundTrace`); per answer "Follow round n" and "Round n in the analysis" (`?round=n`); the analysis links
    each round and its end into the Slack view (`buildChatConversationHref`) and into Slack, counts what was read along
    between rounds and names the watch; `AgentSlackScreen` (the Slack page of the menu, tabs Channels · Conversations ·
    Accounts · Log, URL helpers `readAgentSlackPageLocation()`, `buildAgentSlackPageQuery()`); the Slack detail has no
    tab "Overview" any more (its last error stands under the head; `AgentConnectionSlackTab` lost `"overview"`: a host
    that passes it drops it, a tab read from the address through `isAgentConnectionSlackTab()` falls back by itself); the list's channel column and Slack filter.
  - No DDL; the answers gain fields.

- Ingest reshape: `AgentConnectionChatConversationsService::findReadCounts()` answers `AgentConnectionThreadReadCounts`
  (`AgentConnectionThreadReadCount` per conversation) and `AgentTraceChatFactsService::collectReadAlongAfterRequests()`
  answers `AgentTraceChatReadAlongs` (new `AgentTraceChatReadAlong::$requestMessageIndex`), not arrays.

## 0.47.0

BREAKING (minor release 0.47.0) (new host duties, a changed wire shape and a changed method
visibility; see "Host duties" below).

- feat(connections)!: permissions management of the connections.
  - Purpose: every connection has a purpose (`AgentConnection::$purpose` PERSONAL / AGENT / TEAM,
    `purposeConfirmedAt`, `purposeConfirmedByAccountId`, `presetPurpose`). A new personal sign-in carries the marker
    `AgentConnection::PURPOSE_PENDING` and is not used until a person chooses ("What is this account for?"); an
    agent-owned one is pre-filled AGENT. A row of before (no stored purpose) reads the purpose of its ownership
    (AGENT_OWNED: AGENT, else PERSONAL) exactly as before: nothing depends on a data step
    (`AgentConnectionsService::findPurposeOfConnection()`, `isPurposeChoicePending()` checks only the marker).
  - Presets per purpose (`AgentConnectionsConfiguration::getPurposePreset()`, config `purposePresets`; a configured
    purpose replaces its default whole). A purpose change previews its lines: lowerings apply, raises only per ticked
    line. Reverting a purpose goes through the same flow (lowerings only) and never back to "not chosen".
  - A personal account never acts alone in a space: the effective level there is capped at SEND_WITH_APPROVAL
    (`AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE`), with or without the DDL, whether the purpose is
    stored or follows the ownership. This also caps a personal connection released to a space at SEND_BY_RULE before.
  - Who approves a step another person asked for in a space: `approverRule` OWNER / ASKER (default of the purpose;
    `isOnlyTheConnectionOwnerApproving()`; OWNER sends the request to the owner as a direct message).
  - The owner's explicit request (`AgentConnectionAccess::KIND_OWNER_REQUEST`, switch `ownerRequestAllowed`, on by
    default for PERSONAL): only DRAFT / SEND / CREATE of the connection the call names, only the owner's own text or the
    owner's click on the stored step. Only a draft runs without a click; every send and create waits for the owner's
    confirmation of exactly this step (in a chat thread as a direct message card, `confirmsInDirectMessage`), at every
    level, SEND_BY_RULE and a covering rule included. Host hook `mayUseOnOwnerRequest()`.
  - An account for the agent becomes the main connection of the space it is released to.
  - History: every change, refusal and use on request (`AgentConnectionPermissionChange`, with revert). A failed
    history write never fails the change it describes: it goes to the issues log and the entry is null.
  - Services `AgentConnectionPermissionProfilesService` (profile, explainer, ways out, application ceilings, choice
    table, read boundaries), `AgentConnectionPermissionSettingsService`, `AgentConnectionPermissionProposalsService` and
    the tool `proposeConnectionPermission` (never changes a permission). Admin routes in
    `AdminAgentConnectionPermissionsTrait`. Host hooks `describeAccount()`, `describeAgentSpace()`,
    `describeAgentSpaceMembers()`.
  - Read boundary of a place ("narrow the reading") on the existing `AgentConnectionScopeBoundary` kinds; new optional
    adapter `MailLabelsAgentConnectionAdapter` (Google, Fake; label names are escaped as untrusted names). A provider
    whose list fails answers `isListAvailable` false (free entry stays) and is recorded on the connection.
  - Chat widgets `ConnectionPermissionRefusal`, `ConnectionReleaseApproval`, `ConnectionStepOutcome`, the "once through
    your account" frame of a step proposal (`onOwnerRequest`).
  - Slack: the refusal card with ways out, the owner's release request as a direct message, the owner-only offer and the
    direct message card of a step on the owner's request (`AgentConnectionChatPermissionCardsService`). A card answers
    one click (`AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED`, a conditional update) and none after
    seven days; a later click changes nothing and is answered only to the person who clicked.
  - Web: the permission views of the connections page in `@mgamadeus/ddd-agents/admin` (list by purpose, profile,
    explainer, cell editor, purpose dialog, presets, ceilings, history with filters and CSV export, comparison, choice
    table, read boundary editor).
  - Optional data step: `app:agent:connections:backfill-purposes` stores the ownership's purpose on rows of before and
    writes their history entries (trigger `PURPOSE_BACKFILL`); it changes no behaviour.
- fix(connections): the read-along entry of the chat thread replies takes the reading thread, not a conversation id
  (`AgentConnectionInboundService::injectReadAlongSignalIntoThread()`): the signal goes into the conversation of the
  stored, running thread, read anew by its id; an ended or unknown thread gets nothing.

### Host duties (0.47.0)

- New connections wait for the purpose choice: a host UI without the purpose dialog of the package (or its own
  equivalent calling `POST connections/{connectionId}/purpose`) leaves every new personal sign-in unused.
- Mount `AdminAgentConnectionPermissionsTrait` on the admin connections controller (and classify its writes where the
  host classifies admin routes).
- The web host sets `viewerAccountId` in the agents environment (the permission views tell the owner's own cells by it).
- `AgentConnectionInboundService::injectReadAlongSignal()` is protected now; call `injectReadAlongSignalIntoThread()`.
- The objects of the permission views are sets on the wire: `{elements: [...]}` for the places, rows, deviations and
  cells of a profile, the lines and lapsing approvals of a change preview, the limits and ways out of an explanation, the
  rows and entries of the choice table, the provider levels and capped connections of an application ceiling, and the
  values and choices of a read boundary.
- A personal connection released to a space acts there at most at SEND_WITH_APPROVAL, also an ACCOUNT_GRANTED row of
  before (it is personal by its ownership, with or without the DDL): a release that held SEND_BY_RULE asks for a yes
  now. A shared team account that should keep acting by rule gets the purpose TEAM
  (`POST connections/{connectionId}/purpose`); the data step `app:agent:connections:backfill-purposes` does not do
  that (it stores PERSONAL for such rows).
- Before the DDL the approver of an ACCOUNT_GRANTED connection is already OWNER (the default of PERSONAL), which is
  visible: a step another person asks for in a space waits for the owner's yes.

### DDL (0.47.0, additive)

- `AgentConnections`: six nullable columns `purpose` varchar(16), `purposeConfirmedAt` timestamp,
  `purposeConfirmedByAccountId` integer, `approverRule` varchar(16), `ownerRequestAllowed` boolean, `presetPurpose`
  varchar(16), each with its index.
- `AgentConnectionActions`: `accessKind` varchar(20) with its index.
- New table `AgentConnectionPermissionChanges` (FK `agentConnectionId` to `AgentConnections`, on delete cascade) with
  the three indexes of the entity: (`agentConnectionId`, `created`), (`kind`, `created`), (`created`), and the column
  indexes the schema diff generates.
- The code runs before the DDL: missing columns read as before, the routes that set them answer 409, no history is
  written while the table is missing.

- The owner's explicit request is always confirmed by the owner's click on its stored step (a direct message card in
  a chat thread others read), whatever `AI.ownerConsent.stepConfirmation.byButtonInChat` says; the decision model never
  reads a yes for it and a standing mandate never covers it. Where no card can reach the owner (the phone line, a chat
  that cannot send a direct message with a button) the request is refused with the reason. History values
  `OWNER_CLICK`, `DRAFT_NO_CLICK`, `EVALUATION_HARNESS`.
- The purpose preview names the spaces where leaving PERSONAL ends the personal cap (`PERSONAL_CAP_LIFTED` lines, shown,
  never ticked).

## 0.46.2

- fix(connections): the agent's answer read along in another person's conversation of a chat thread
  (`AgentConnectionInboundService::injectReadAlongSignal()`) is written past the rights of the account whose turn
  posted it, for that one signal row only (snapshot and restore around `injectSignal()`). Before, a second person's
  running thread in the same channel made the record of the posted answer fail ("no permission to update or create
  AIConversationMessage"): the answer stayed owed and was posted again after the next turn, and the step card under it
  was never posted.

## 0.46.1

- **Added: the retention purge of the file changes** (`app:agent:file-changes-purge`, `AgentFileChangesPurgeCommand`,
  options `--days`, `--batch`, `--dryRun`). `AIConversationFileChangesService::purgeOlderThanDays()` deletes the rows of
  `AIConversationFileChanges` older than the retention in batches on the `created` index (MariaDB and PostgreSQL) and
  erases the stored diff of each deleted row; it answers `AIConversationFileChangesPurge` (`deletedRowCount`,
  `erasedDiffCount`). Retention: the new setting `AI.fileChanges.retentionDays`
  (`AIConversationFileChangeSettings::$retentionDays`, default 180). **Hosts:** add the daily cron line
  (`templates/crons.sh` of the agents skill). No DDL: the table already has the `created` index.
  After a purge an older conversation reads as one without file changes (trace, workspace files, runs, sandbox
  chronicle). Nothing restores or rolls back a file from these rows: the drive restores from its own trash and
  versions. What loses its memory with a purged row: the drive's "made in this conversation" check of
  `trashDriveFiles` (ddd-clouddrive), so a file of a conversation older than the retention asks for consent again
  before it is trashed.

## 0.46.0

- **Added: what a tool call achieved, as data (`ToolCallOutcome`).** A call can report a structured outcome beside its
  text: an action key (`files.copied`, `chat.posted`, `web.pageSaved`), a target (URL, file, folder, record, channel,
  mailbox, command), a status (`DONE`, `PARTIAL`, `NOTHING`, `FAILED`, `STOPPED`), counts, issues (subject, reason code
  in upper snake case, severity), notes (key and up to four parameters), the readable order facts, an attempt key
  (`<what>@<host or record>`, `ToolCallOutcome::buildAttemptKey()`), phases with time budgets, and up to 50 file
  references (more are counted). Keys only, no sentences; every shown text is shortened and passed through
  `RequestSnapshot::shortenSecretsInText()`, an address keeps host and path only (`ToolCallOutcomeText`). A tool
  reports it through its result DTO (`MCPToolResponseOutcomeProvider::buildToolCallOutcome()`) or through
  `AgentToolCallProvenance::reportOutcome()`; phases through `startPhase()` / `endPhase()` (held live in the cache:
  `AgentToolCallLivePhasesService`). Stored on the call (`ToolCall::$outcome`, the existing JSON column, no DDL),
  carried over to a fork child and a background job's result (`adoptOutcomeOf()`). The model's text does not change.
  Reported by `copyFiles` (`files.copied`, via `AgentDriveFilesMcpResponseDto::reportOutcomeAs()`) and
  `postChatMessage` (`chat.posted`, its files with role `posted`).
- **Added: the round summary and the "notable" rules in the trace.** Every turn of a trace carries
  `AgentTurnTrace::$summary` (`AgentTurnSummary`: origin author, place and provider of a chat turn, outcome state,
  answer excerpt, duration, cost, files, runs, requests, steps, attempt groups, notable issues), the trace
  `AgentTurnTraces::$notableIssues` (attempts without success, a call over the detach window, files the drive did not
  release, a failed step), each step `outcome`, `attemptNumber` / `attemptCount`, `foregroundMs`, `detachWindowMs`,
  and each answer `AgentTraceMessage::$chatDelivery` (posted with time and, for a member of the channel, the
  permalink; or not posted). `AgentTurnSummaryService`, `AgentTraceChatFactsService`. RESULT keeps the summary
  without steps.
- **Added: the files of a conversation, downloads included.** `AIConversationFileChange` gets the change type
  `DOWNLOADED`, the source `WEB` and three nullable columns: `sourceUrl` (text, host and path), `agentBackgroundJobId`
  (integer, indexed), `fileRole` (up to 32 characters). A package that stores downloaded files outside the call
  reports them through the new tagged port `AgentConversationFilesRecorder` (`AgentConversationFileOrigin`,
  `AgentConversationDownloadedFiles`) or directly through `AIConversationFileChangesService::recordFileChangesOfOrigin()`;
  the drive's scan state of a page of files comes from the tagged port `AgentConversationFileStatesProvider`
  (`AgentConversationFileStates`: RELEASED, PENDING_SCAN, BLOCKED, QUARANTINED, MISSING), under the reader's own drive
  rights. One switch: `AI.conversationFiles.scanStateForEveryReader` (default true: everyone who may read the
  conversation sees the scan state; a file outside the reader's drive rights gets ONLY the state, by the provider's
  state-only read (`findFileStates(…, $withStateOutsideReaderRights)`), never node, space or reason, so no link,
  preview or download; false: such a file shows name and source only). The server never sends node, space, versions
  or diff preview of a file the reader may not see in the drive (workspace page and trace steps).
- **DDL (additive): `AIConversationFileChanges` gets three nullable columns and one index** (`sourceUrl`,
  `agentBackgroundJobId`, `fileRole`; index on `agentBackgroundJobId`). Run it through the schema diff of the
  entities (`DatabaseModelsControllerTrait` or the diff command), on MariaDB and PostgreSQL alike; no data migration,
  no backfill. **The code runs before the DDL:** `AIConversationFileChangeSchemaService` probes the three columns
  (cached verdict, rechecked every minute while missing); until they exist every read of the file changes (trace,
  sandbox chronicle, file-changes route, live strip, workspace files, runs) selects only the stored columns and leaves
  the three null, and every write leaves them out (`findDownloadColumnsOfRows()`), so a download is still recorded,
  without its address, job and role.
- **Added: two inspect routes.** `GET …/{id}/workspaceFiles` (`AdminAgentConversationWorkspaceFilesGetRequestDto`:
  round, change types, states, only posted, only shown, job, step, page) answers `AgentInspectConversationFilesPage`
  (files with round, step, folder, state, shown and posted marks; counts per round; totals; the files the calls did
  not store; `stepOutcomes`, the outcome of each step of the page's files without its file list, for the group
  heads). `GET …/{id}/runs` answers the runs (every run of a background-job tool, detached with its job or ended in
  its step, `KIND_IN_STEP`) and the counts per round; the services return them as one `AgentInspectRunsPage`. Both
  empty for a RESULT-only reader. `AgentConversationWorkspaceService`,
  `AgentConversationInspectService::findConversationFiles()` / `findRuns()`, `AgentConversationTraceService::buildRounds()`.
- **Added: the live strip facts.** `AgentReaderActivity` gets `livePhases` (the phase each running call reported, with
  budget and detach window; `AgentToolCallLivePhasesService::findLivePhases()` answers `ToolCallLivePhases` by call id), `turnStartedAt`, `stepCount`, `pendingScanFileCount` and the task plan's progress
  (`taskPlanItemCount`, `taskPlanDoneItemCount`, `taskPlanCurrentItemTitle`).
- **Added: the chat delivery in the trace.** A conversation the agent runs in a chat channel (AgentConnections, for
  example Slack) shows per round who asked where (`AgentTraceChatOrigins`, one `AgentTraceChatOrigin` per round) and
  per answer whether it reached the channel (`AgentTraceMessage::$chatDelivery`); the provider's permalink only for a
  member of the channel.
- **Added (web, `@mgamadeus/ddd-agents`): the conversation view of the agent's work.** The admin conversation screen
  gets the round summary (origin, outcome, files, runs, requests, collapsible), the notable line per round and for
  the conversation, the step sentences from the outcomes (action, target, counts, issues, notes, attempt `n/m`, scan
  chip "N in scan"), the live strip of the running round (phase, time and limit, what it waits for), the workspace tab
  (files by round and step with group heads, filters, state split, phone sheet) and the runs tab (timeline of the
  background-job runs). New i18n keys in `i18n-keys.json`; the texts say "the agent", a host names it.
- **Host steps.** Nothing is needed for the outcomes and the trace. For the files of downloads and their scan state:
  run the DDL above (the code before it is safe), register a recorder (`AgentConversationFilesRecorder`, ddd-clouddrive
  and ddd-agent-browser bring theirs) and a file-states provider (`AgentConversationFileStatesProvider`, ddd-clouddrive
  brings it), decide `AI.conversationFiles.scanStateForEveryReader` (default true), mount the admin routes above
  (`AdminAgentConversationsInspectTrait`) and the web screens, and translate the new web keys.
- **Hosts: move the companion packages with this release.** `mgamadeus/ddd-agent-sandbox` caps ddd-agents below the
  next minor (`conflict`), so a host on the sandbox needs its next release, which allows 0.46; `mgamadeus/ddd-clouddrive`,
  `mgamadeus/ddd-agent-browser` and `mgamadeus/ddd-agent-sandbox` raise their ddd-agents floor to 0.46.0 in their next
  releases (the recorder and the file-states provider are ports of this version). Update them together
  (`composer require … -W`); a host that keeps an older companion stays on 0.45.x.

## 0.45.2

- fix(files): a transparent PNG reaches the model on a background it can see (a light drawing on dark, anything else on
  white); the `viewImages` line says the file itself has no background. A white logo on transparency no longer reads
  as empty or broken. The file is unchanged.
- fix(reply-language): words that answer the agent's previous turn ("Kandidat 1." after an `askOwner` question or a
  list of candidates) keep the conversation's language instead of falling to the configured language
  (`AgentReplyLanguageDecisionsService::isAnswerToAgentQuestion()`, override point).

## 0.45.1

- feat(storage): own intermediate material. `Agent.Storage` and `BULK_WORK_RULES`: the
  agent deletes its own intermediate files of the conversation (contact sheets, snapshots, scratch under `.agent/` or
  its `work/<conversation>/`) without asking once nothing depends on them any more (never a contact sheet the owner is
  still choosing from) and names them in one line; anything else only on the owner's request. Bulk web work (website,
  logo) runs in the agent's own turn item after item, never in sub-agents (they may not open a site without the
  owner's yes).

## 0.45.0

- feat(storage): the agent's knowledge of its own storage. New port `AgentStorageFactsProvider` (tag
  `ai.agent_storage_facts_provider`): every module that keeps files states its places (`AgentStoragePlace`: location,
  what it holds, lifetime, `lifetimeDays`, scan, hidden, who cleans up, `drivePathPrefix`) from its LIVE configuration,
  never from numbers in a skill. A place whose files live as a folder of the own drive names `lifetimeFromDrivePath`
  and takes that drive place's facts (`AgentStoragePlaces::resolveLifetimesFromDrivePaths()`). `AgentStorageFactsService`
  collects them: `buildStorageDescription()` and `describeStoredUnder($folderPath)` (`Stored under X/: lives …`) for the
  answers of storing tools. New package `agent.storage` (`AgentStorageMCPPackage`, tool `describeStorage`, a parallel-safe
  read, available while one provider is registered) and skill `Agent.Storage` (where files live, how long, scan, cleanup;
  planning work over many files: list first, fetch only what is needed, keep what must stay in its record). Package
  binding: `AISkill::AGENT_STORAGE => [AgentStorageMCPPackage::class]`; a host binds the package beside its file skills too.
  Owned and public service namespaces `DDD\Domain\AI\Entities\Storage\`, `DDD\Domain\AI\Services\Storage\`.

## 0.44.1

- **Fixed: the voice never claims to see the caller.** Every voice briefing now ends with the new prompt
  `AI.Voice.Perception` (`AgentVoiceAIPromptNames::APP_AI_VOICE_PERCEPTION`,
  `AgentVoiceSessionContext::buildPerceptionInstructions()`, appended by `buildSpokenDeliveryInstructions()`): the voice
  only hears the caller, has no camera and no view of the screen or room, knows a picture or a page only from a tool
  result, never describes the caller or their surroundings, and says plainly no when asked whether it sees them.
  `AI.Voice.SpeechDelivery` no longer says "Silence is yours to fill"; small talk and filling a pause stay with what was
  said or what a tool returned. Seen on a live call: after a pause nudge the model described "a poster behind you" and
  claimed access to the camera. An application that copied `SpeechDelivery.md` or overrode
  `buildSpokenDeliveryInstructions()` for this can drop the copy; a note it sends as a per-response instruction (which
  replaces the briefing on the OpenAI Realtime API) should carry the perception sentence itself.

## 0.44.0

- **Added: a channel's recent messages.** `readChatThread` without `threadId` reads the channel's newest top-level
  messages, oldest first (at most `AI.agentConnections.operationLimits.chatChannelHistoryMaxMessages`, default 30, at
  most 100; `AgentLimitSettings::CHAT_CHANNEL_HISTORY_MAX_MESSAGES`). Same connection, channel and level gates as a
  thread read (`resolveReleasedChannelId()`, `runRead()`). A message with replies names its `threadId` and
  `replyCount` (`AgentConnectionChatMessage::$replyCount`). It reads through the new optional adapter interface
  `ChatChannelHistoryAgentConnectionAdapter::readChatChannelHistory()` (Slack `conversations.history`, the same
  scopes as a thread read; FAKE from its world). A chat adapter without the interface keeps reading threads and
  refuses a read without `threadId` with that reason. `AgentConnectionChatThreadRequestDto::$threadId` is now
  optional (`?string`, null).
- **Added: context of a new top-level chat conversation.** When a mention, a classifier verdict or an ALWAYS channel
  opens a new conversation at the TOP LEVEL of a channel (scope CHANNEL), it first reads the channel's last messages
  before that message. Each message is trusted or not (`AgentConnectionInboundService::isTrustedChannelContextAuthor()`,
  protected host hook; default: the agent's own earlier posts (its own chat user; another bot, also another agent,
  is not the agent) and a person with a stored account link of the connection, `findStoredLinkedAccountId()`,
  never a pure bot or integration post; a person's post through an app with their user token is
  theirs, like an inbound message; new flag `AgentConnectionChatMessage::$isFromPureBot`). The trusted messages arrive as plain text in a signal of the new
  source `ChatConnectionConversationSignalSource::CHAT_CONTEXT_READ_TRUSTED` (non-turn-owing, no untrusted read); the
  others (unlinked people, other bots, foreign apps) as one read-along signal
  `CHAT_MESSAGE_READ`, every text marked untrusted and screened, which counts as an untrusted read of the first turn
  (outward steps need the owner's yes, writes held under the write gate). A context of linked people and the agent's own posts
  only therefore leaves the first turn trusted. Before, "try again" after an ended conversation of the channel started with nothing.
  Bounded by `operationLimits.chatChannelContextMessages` (default 8, at most 30, 0 = off),
  `chatChannelContextMaxCharacters` (default 4,000 for both parts together; the oldest leave first; one message at
  most 1,000) and `chatChannelContextMaxAgeMinutes` (default 1,440). Threads and direct messages get none. A failed
  history read opens the conversation without it and is recorded like a failed name lookup (it never pauses the
  connection). `AgentConnectionInboundService::addChannelContextToNewConversation()`,
  `buildChatChannelContext()` (the two parts as `AgentConnectionChatChannelContext`); skill `Agent.Connections.Chat` names the read.
- **Fixed: a step refused below its level names the real reason.** When the connection's own level is high enough
  and only this conversation's reach lowers it (the connection is not released to the space, its release does not
  share the capability, or the release caps it), the refusal of `requireLevel()` now names that reason
  (`AgentConnectionsService::explainLowerLevel()`, the application's visibility wording) and says that raising the
  connection's own level alone does not lift the limit. Before, it said "Its owner raises the level in the connection
  settings", which the owner did without effect. Only a connection whose own level is below the step still names the
  level; when both hold, both are named (`AgentConnectionOperationsService::buildLevelGapGuidance()`). The owner's
  button to the connection settings is unchanged. `explainLowerLevel()` names a release without the capability as
  "shared with this space (…) without MAIL (it shares FILES at READ there)", and the conversation's own chat
  connection as CHAT only. The same text reaches a drive search's skipped connected drives and `listConnections`.
  The refusal text now reads "only at level X here".

## 0.43.0

- **Added: files on outgoing mails.** `draftMail` and `sendMail` take `files` (references or drive paths: a drive
  file, a mail attachment `mail/…`, a chat file; at most `AI.agentConnections.operationLimits.mailMaxFiles`, default
  10, together at most `operationLimits.mailFilesMaxBytes`, default 25 MB; `AgentLimitSettings::MAIL_MAX_FILES`,
  `MAIL_FILES_MAX_BYTES`). Each file is resolved and checked by the file flow rule (`FileFlowPolicyService`, target store
  `mail`, audience INTERNAL when every recipient is internal, else SHARED) before its bytes are read. The draft keeps
  name, type, size and the sha256 of the bytes as read (`AgentConnectionMailDraft::$attachments`, part of the step
  content hash). The send reads the bytes again and refuses a file whose content is no longer what the owner said
  yes to (the hash, or the size where the source states no hash; `AgentConnectionMailFilesService::attachUploads()`,
  `isContentAsDrafted()`). The Slack post files share the resolver (`AgentConnectionOutgoingFilesService`;
  `AgentConnectionChatPostFilesService` delegates to it, and its texts and limits are unchanged).
- **Added: forward and sender.** `forwardOfMessageId` / `forwardOfThreadId` quote a read mail below the text ("Fwd:"
  subject) and attach its files (`withoutOriginalAttachments` leaves them out; pictures in its text are left out).
  `fromAddress` sends as a listed send-as address.
- **Added: MIME with files for Gmail, SMTP and FAKE.** `AgentConnectionMimeMessageBuilder::build()` nests
  `multipart/mixed` › `multipart/related` (pictures by `cid:`) › `multipart/alternative` only where parts exist (a mail
  without files is unchanged). It names files in ASCII and RFC 2231 form (`buildAsciiFileName()`,
  `buildRfc2231FileName()`), removes every control character from a header value, marks every mail
  `X-Agent-Composed: yes`, and refuses a draft whose files were not read. Gmail uploads a mail above 4 MB as a
  multipart upload and refuses one above 35 MB.
- **Added: reading the parts of a mail.** Attachments carry `isInline`, `contentId` and `isMessage`. A part without a
  name gets one (`image-<part>.<ext>`, `<subject>.eml`, cleaned like every attachment name). A forwarded mail
  (`message/rfc822`) is one attachment whose text `readDocument` reads (`MimeTextExtractor::describeMessage()`). This
  works for Gmail, IMAP and FAKE. `MailThread` rows carry `fileReference`, `isInline` and `isMessage`;
  `MailDraftPreview` carries `fromAddress`, `attachments`, `signatureText` and `quotedText`.
- **Added: mail signatures.** New tables:
  - `AgentConnectionMailSignatures`: one row per connection and send-as address, with source GMAIL or MANAGED,
    auto-append and the current version.
  - `AgentConnectionMailSignatureVersions`: append-only versions with origin, evidence, layout and logo.

  Both are readable only by the connection's owner; writes go through `AgentConnectionMailSignatureService`. New tools:
  - `deriveMailSignature` (READ): the closing blocks of the last `operationLimits.mailSignatureDerivationMailCount`
    sent mails (default 40, 5 … 100) as `AgentConnectionMailSignatureVariants`, with the proposed variant marked.
  - `proposeMailSignatureDesign` (READ): layouts PLAIN, LOGO_LEFT and COLOR_BAR (`AgentConnectionMailSignatureDesigns`).
    Every value is escaped, and the accent contrast is checked on light and dark.
  - `setMailSignature` (MAIL:UPDATE): the owner says yes to the exact before and after. With source GMAIL it also
    writes Gmail's `sendAs` signature.

  Once an address has a signature, `draftMail`/`sendMail` append it once: a `-- ` text block and the HTML. It is not
  appended when the body already ends with it, or with `withoutSignature`. Foreign signature HTML (a person's, Gmail's)
  is sanitised with Core's `Datafilter::sanitizeHtml()` and loses tracking pixels (pictures of at most 2 px or hidden);
  HTML over 64 KB is refused. A change made in Gmail becomes a version `READ_FROM_PROVIDER`. New adapter ports:
  `SentMailsAgentConnectionAdapter` (`readSentMails`) and `MailSignaturesAgentConnectionAdapter`
  (`listSendAsAddresses`, `updateSendAsSignature`). IMAP reads sent mails (`sentFolder`, default `Sent`) and keeps
  MANAGED signatures only.
- **Added: mail signature widgets and the admin section "Signature".** New widgets:
  - `MailSignatureProposal` (`deriveMailSignature`);
  - `MailSignatureDesign` (`proposeMailSignatureDesign`: light and dark in sandboxed frames, and text);
  - `MailSignatureChange` (the step proposal of `setMailSignature`, kinds SET and REVERT).

  `MailThread` marks inline pictures and forwarded mails; `MailDraftPreview` shows the send-as address, the signature,
  the forwarded mail and the attachments with their origin.

  Admin routes (`AdminAgentConnectionMailSignaturesTrait`, mounted beside `AdminAgentConnectionsTrait`):
  `GET connections/{id}/mailSignatures`, and `POST …/mailSignatures/set`, `…/revert`, `…/settings`,
  `…/loadFromProvider` and `…/testMail`. The test mail goes to the mailbox's own address only. The list compares with
  Gmail only for an account that may change the connection.

  Web: a connection menu entry `hasAgentConnectionMailAccess()` and optional hooks on `AgentConnectionsApi`
  (`useAgentConnectionMailSignaturesQuery` …). `AgentConnectionsPanel` / `AgentConnectionsScreen` take
  `onDraftSignatureWithAgent(connectionId, address)`; without it the drawer offers no "Let the agent design it".
- **Fixed: a list of addresses in one recipient value counted as internal.** A recipient is internal only as the
  connection's own address or one well-formed address of `internalEmailDomains`
  (`AgentConnectionOperationsService::isInternalRecipientAddress()`). Before, `a@outside.example, b@team.example` in one
  value was judged by its last domain: a SEND_BY_RULE step ran without a yes, and the files of such a mail were checked
  for the audience INTERNAL.
- **Fixed: a long file name made a header line longer than RFC 5322 allows.** Its `Content-Disposition` is folded and
  the RFC 2231 form split into sections (`AgentConnectionMimeMessageBuilder::buildRfc2231FileNameSections()`).
- **Fixed: untranslated mail widget texts.** "Sender not verified" (mail list, thread) and the origin of a draft's
  file ("Mail attachment, …", "Chat file, …") are text keys now.
- **Fixed: a set element passed by reference in the Slack post files.** `AgentConnectionChatPostFilesService` passed a
  call result to `ObjectSet::add()`. In a debug kernel this threw, so a post with files failed in development only.
  A contract test now refuses this shape in the whole package (`ObjectSetElementsArePassedAsVariablesTest`).
- **Host steps:**
  - **DDL** (additive, two new tables; with the host's table prefix). The code runs before it: no signature is read
    or appended, every signature write answers that the tables are missing
    (`AgentConnectionMailSignatureSchemaService`), mails with files, forwards and send-as work, and
    `app:agent:check-installation` warns.

    ```sql
    -- PostgreSQL
    CREATE TABLE "AgentConnectionMailSignatures" (
        "agentConnectionId" bigint,
        "address" varchar(255) COLLATE "ddd_ci_ai",
        "source" varchar(16) COLLATE "ddd_ci_ai" DEFAULT 'MANAGED',
        "isAutoAppendEnabled" boolean DEFAULT TRUE,
        "currentVersionId" integer,
        "providerSyncedAt" timestamp(0) without time zone,
        "providerContentHash" varchar(64) COLLATE "ddd_ci_ai",
        "id" bigint NOT NULL GENERATED BY DEFAULT AS IDENTITY,
        "created" timestamp(0) without time zone,
        "updated" timestamp(0) without time zone,
        PRIMARY KEY ("id")
    );
    CREATE INDEX "AgentConnectionMailSignatures_idx_agentConnectionId" ON "AgentConnectionMailSignatures" ("agentConnectionId");
    CREATE INDEX "AgentConnectionMailSignatures_idx_address" ON "AgentConnectionMailSignatures" ("address");
    CREATE INDEX "AgentConnectionMailSignatures_idx_source" ON "AgentConnectionMailSignatures" ("source");
    CREATE INDEX "AgentConnectionMailSignatures_idx_isAutoAppendEnabled" ON "AgentConnectionMailSignatures" ("isAutoAppendEnabled");
    CREATE INDEX "AgentConnectionMailSignatures_idx_currentVersionId" ON "AgentConnectionMailSignatures" ("currentVersionId");
    CREATE INDEX "AgentConnectionMailSignatures_idx_created" ON "AgentConnectionMailSignatures" ("created");
    CREATE INDEX "AgentConnectionMailSignatures_idx_updated" ON "AgentConnectionMailSignatures" ("updated");
    CREATE UNIQUE INDEX "AgentConnectionMailSignatures_uniq_age_add" ON "AgentConnectionMailSignatures" ("agentConnectionId", "address");
    ALTER TABLE "AgentConnectionMailSignatures" ADD CONSTRAINT "AgentConnectionMailSignatures_fk_agentConnectionId" FOREIGN KEY ("agentConnectionId") REFERENCES "AgentConnections" ("id") ON UPDATE CASCADE ON DELETE CASCADE;

    CREATE TABLE "AgentConnectionMailSignatureVersions" (
        "agentConnectionMailSignatureId" bigint,
        "versionNumber" integer,
        "html" text COLLATE "ddd_ci_ai",
        "text" text COLLATE "ddd_ci_ai",
        "contentHash" varchar(64) COLLATE "ddd_ci_ai",
        "origin" varchar(32) COLLATE "ddd_ci_ai",
        "revertedToVersionId" integer,
        "evidence" json,
        "layout" varchar(32) COLLATE "ddd_ci_ai",
        "logoFileReference" varchar(255) COLLATE "ddd_ci_ai",
        "logoPublicUrl" varchar(500) COLLATE "ddd_ci_ai",
        "setByAccountId" integer,
        "aIConversationId" integer,
        "id" bigint NOT NULL GENERATED BY DEFAULT AS IDENTITY,
        "created" timestamp(0) without time zone,
        "updated" timestamp(0) without time zone,
        PRIMARY KEY ("id")
    );
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_agentConnecti_a76a6252" ON "AgentConnectionMailSignatureVersions" ("agentConnectionMailSignatureId");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_versionNumber" ON "AgentConnectionMailSignatureVersions" ("versionNumber");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_contentHash" ON "AgentConnectionMailSignatureVersions" ("contentHash");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_origin" ON "AgentConnectionMailSignatureVersions" ("origin");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_revertedToVersionId" ON "AgentConnectionMailSignatureVersions" ("revertedToVersionId");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_layout" ON "AgentConnectionMailSignatureVersions" ("layout");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_setByAccountId" ON "AgentConnectionMailSignatureVersions" ("setByAccountId");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_aIConversationId" ON "AgentConnectionMailSignatureVersions" ("aIConversationId");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_created" ON "AgentConnectionMailSignatureVersions" ("created");
    CREATE INDEX "AgentConnectionMailSignatureVersions_idx_updated" ON "AgentConnectionMailSignatureVersions" ("updated");
    CREATE UNIQUE INDEX "AgentConnectionMailSignatureVersions_uniq_age_ver" ON "AgentConnectionMailSignatureVersions" ("agentConnectionMailSignatureId", "versionNumber");
    ALTER TABLE "AgentConnectionMailSignatureVersions" ADD CONSTRAINT "AgentConnectionMailSignatureVersions_fk_agentConnectio_15fe013d" FOREIGN KEY ("agentConnectionMailSignatureId") REFERENCES "AgentConnectionMailSignatures" ("id") ON UPDATE CASCADE ON DELETE CASCADE;

    -- MariaDB
    CREATE TABLE IF NOT EXISTS `AgentConnectionMailSignatures`(
    	`agentConnectionId` INT UNSIGNED DEFAULT NULL,
    	`address` VARCHAR(255) DEFAULT NULL,
    	`source` VARCHAR(16) DEFAULT 'MANAGED',
    	`isAutoAppendEnabled` BOOLEAN DEFAULT 1,
    	`currentVersionId` INT DEFAULT NULL,
    	`providerSyncedAt` DATETIME DEFAULT NULL,
    	`providerContentHash` VARCHAR(64) DEFAULT NULL,
    	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    	`created` DATETIME DEFAULT NULL,
    	`updated` DATETIME DEFAULT NULL,
    	PRIMARY KEY (`id`))
    ENGINE=InnoDB
    COLLATE=utf8mb4_unicode_ci;
    CREATE INDEX IF NOT EXISTS `idx_agentConnectionId` ON `AgentConnectionMailSignatures` (`agentConnectionId`);
    CREATE INDEX IF NOT EXISTS `idx_address` ON `AgentConnectionMailSignatures` (`address`);
    CREATE INDEX IF NOT EXISTS `idx_source` ON `AgentConnectionMailSignatures` (`source`);
    CREATE INDEX IF NOT EXISTS `idx_isAutoAppendEnabled` ON `AgentConnectionMailSignatures` (`isAutoAppendEnabled`);
    CREATE INDEX IF NOT EXISTS `idx_currentVersionId` ON `AgentConnectionMailSignatures` (`currentVersionId`);
    CREATE INDEX IF NOT EXISTS `idx_created` ON `AgentConnectionMailSignatures` (`created`);
    CREATE INDEX IF NOT EXISTS `idx_updated` ON `AgentConnectionMailSignatures` (`updated`);
    CREATE UNIQUE INDEX IF NOT EXISTS `uniq_age_add` ON `AgentConnectionMailSignatures` (`agentConnectionId`,`address`);
    ALTER TABLE `AgentConnectionMailSignatures` ADD CONSTRAINT `fk_AgentConnectionMailSignatures_agentConnectionId` FOREIGN KEY IF NOT EXISTS (`agentConnectionId`) REFERENCES `AgentConnections` (`id`) ON UPDATE CASCADE ON DELETE CASCADE;
    CREATE TABLE IF NOT EXISTS `AgentConnectionMailSignatureVersions`(
    	`agentConnectionMailSignatureId` INT UNSIGNED DEFAULT NULL,
    	`versionNumber` INT DEFAULT NULL,
    	`html` TEXT DEFAULT NULL,
    	`text` TEXT DEFAULT NULL,
    	`contentHash` VARCHAR(64) DEFAULT NULL,
    	`origin` VARCHAR(32) DEFAULT NULL,
    	`revertedToVersionId` INT DEFAULT NULL,
    	`evidence` JSON DEFAULT NULL,
    	`layout` VARCHAR(32) DEFAULT NULL,
    	`logoFileReference` VARCHAR(255) DEFAULT NULL,
    	`logoPublicUrl` VARCHAR(500) DEFAULT NULL,
    	`setByAccountId` INT DEFAULT NULL,
    	`aIConversationId` INT DEFAULT NULL,
    	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    	`created` DATETIME DEFAULT NULL,
    	`updated` DATETIME DEFAULT NULL,
    	PRIMARY KEY (`id`))
    ENGINE=InnoDB
    COLLATE=utf8mb4_unicode_ci;
    CREATE INDEX IF NOT EXISTS `idx_agentConnectionMailSignatureId` ON `AgentConnectionMailSignatureVersions` (`agentConnectionMailSignatureId`);
    CREATE INDEX IF NOT EXISTS `idx_versionNumber` ON `AgentConnectionMailSignatureVersions` (`versionNumber`);
    CREATE INDEX IF NOT EXISTS `idx_contentHash` ON `AgentConnectionMailSignatureVersions` (`contentHash`);
    CREATE INDEX IF NOT EXISTS `idx_origin` ON `AgentConnectionMailSignatureVersions` (`origin`);
    CREATE INDEX IF NOT EXISTS `idx_revertedToVersionId` ON `AgentConnectionMailSignatureVersions` (`revertedToVersionId`);
    CREATE INDEX IF NOT EXISTS `idx_layout` ON `AgentConnectionMailSignatureVersions` (`layout`);
    CREATE INDEX IF NOT EXISTS `idx_setByAccountId` ON `AgentConnectionMailSignatureVersions` (`setByAccountId`);
    CREATE INDEX IF NOT EXISTS `idx_aIConversationId` ON `AgentConnectionMailSignatureVersions` (`aIConversationId`);
    CREATE INDEX IF NOT EXISTS `idx_created` ON `AgentConnectionMailSignatureVersions` (`created`);
    CREATE INDEX IF NOT EXISTS `idx_updated` ON `AgentConnectionMailSignatureVersions` (`updated`);
    CREATE UNIQUE INDEX IF NOT EXISTS `uniq_age_ver` ON `AgentConnectionMailSignatureVersions` (`agentConnectionMailSignatureId`,`versionNumber`);
    ALTER TABLE `AgentConnectionMailSignatureVersions` ADD CONSTRAINT `fk_AgentConnectionMailSignatureVersions_agentConnectionMa_4f3209` FOREIGN KEY IF NOT EXISTS (`agentConnectionMailSignatureId`) REFERENCES `AgentConnectionMailSignatures` (`id`) ON UPDATE CASCADE ON DELETE CASCADE;
    ```
  - Generate the Doctrine models (a host with a table prefix or `tableNames`), mount
    `AdminAgentConnectionMailSignaturesTrait`, regenerate the web SDK.
  - **Gmail:** storing a signature in Gmail needs the scope `https://www.googleapis.com/auth/gmail.settings.basic`.
    Add it to the OAuth consent screen of the Google Cloud project (a sensitive scope, so verification applies to
    published apps). No level requests it. It is asked only when the owner consents again with
    `withMailSignaturePermission` (the admin drawer offers this), with `include_granted_scopes`, so existing grants keep
    working unchanged. Without the scope, MANAGED signatures and reading Gmail's own signature still work.
  - **IMAP:** a mailbox whose sent folder is not `Sent` sets `sentFolder` in its credentials.
  - **Text keys:** new keys in `web/src/i18n-keys.json` (contexts `mail-signature-*`,
    `agent-connection-mail-signature-*`, the mail widgets); a host that translates the admin adds them.
  - The eval purge keeps `AgentConnectionMailSignatureVersions.aIConversationId` (a reference only).

## 0.42.0

- **Added: the admin conversation views render with the chat's own renderer, read-only, and follow a running turn
  live.** The inspection's tab "Conversation" (`AgentConversationDetailScreen`) and one Slack conversation
  (`AgentConnectionChatConversationView`) show markdown, every widget of the registry (no window of older widgets),
  the person's files as `AttachedFiles` tiles through the host's `FilePreviewSource` (under the reader's drive rights)
  and an `OwnerStepConfirmation` with its stored outcome ("Run by %name% · %time%", "View only" in place of Run and
  Discard). The Slack envelope of a chat turn shows as a chip of its origin; the raw envelope only with debug. A
  running turn shows "%agentName% is working", its step lines (the owner's narrated line, else "Tool: %name%"; never a
  narrator call, so looking costs no model call) and the open background jobs. No write is reachable: the widgets read
  through a read-only conversation client that refuses every write (`READ_ONLY_TRANSCRIPT`).
- **Added: read routes, all GET, behind the view's access hook (called first).**
  `AdminAgentConversationsInspectTrait`: `/{aiConversationId}/stepConfirmations/{stepConfirmationId}`,
  `/{aiConversationId}/activity` (lines and background jobs empty at the trace level RESULT),
  `/{aiConversationId}/realtimeToken`. `AdminAgentConnectionChatConversationsTrait`:
  `connections/{connectionId}/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}`, `…/activity`,
  `…/realtimeToken`; a DIRECT conversation of another person answers 404. One Slack conversation also answers
  `renderings` (`AgentConnectionChatMessageRenderings`), `aiConversationId` and `isRunning`;
  `AIConversationStepConfirmationGetResponseDto` gains `answeredByName` and `answeredVia` (null in the owner's read).
  New: `AgentConversationInspectService::findReaderActivity()` (`AgentReaderActivity`),
  `AgentActivityLinesService::findLinesForTurnWithoutNarrating()`, `AgentActivityLine::$stepName` (null on the owner's
  wire), `AgentStepConfirmationsService::findStepOfConversation()`, `findStepOfChatCard()`,
  `findNewestStepsOfConversationIgnoringRights()`, `AgentConnectionChatConversationsService::buildMessageRenderings()`,
  `findAnswerWayOfStep()`.
- **Added: hooks** (all refuse or supply nothing by default): `buildInspectRealtimeTokenResponse()` and
  `buildChatConversationRealtimeTokenResponse()` (404: the views read at an interval),
  `findChatConversationAccountLabels()` (no name on a Slack card's outcome line).
- **Added: `AgentConnectionThreadMessage::$stepConfirmationId` (DDL, additive, nullable).** A chat answer row
  (`STEP_APPROVED` / `STEP_CANCELLED`, click or text) names the step it answered; the admin's view takes it first and
  falls back to the step's stored answer (author and time within 120 s) only for rows without it. The code runs before
  the DDL (`AgentConnectionThreadMessageStepSchemaService`, `AgentConnectionThreadMessageStepSchemaRepoTrait`): the
  repositories leave the column out while it is missing. An agent post now also stores `conversationMessageIndex`
  (column of 0.33). DDL, with the host's table prefix:

  ```sql
  -- PostgreSQL
  ALTER TABLE "AgentConnectionThreadMessages" ADD COLUMN "stepConfirmationId" integer;
  -- MariaDB
  ALTER TABLE `AgentConnectionThreadMessages` ADD COLUMN `stepConfirmationId` INT DEFAULT NULL;
  ```
- **Added (web):** from `./chat` `ConversationTranscriptScope`, `ConversationTranscriptMessage`,
  `createReadOnlyConversationClient`, `parseConnectionEnvelope`, `useIsReadOnlyTranscript`; from `./admin`
  `createAgentInspectReadClient`, `createAgentConnectionChatReadClient`, `readAgentInspectRealtimeToken`,
  `readAgentConnectionChatRealtimeToken`, `readAgentInspectRunState`, `readInjectedQuery`, `useInspectLiveSignal`,
  `ReadOnlyTurnActivity`, `ReadOnlyViewNote`, `ConnectionOriginChip`, `InspectOwnerMessage`,
  `isAgentConnectionChatAnswerFoldedIntoCard`, and their types. New props: `transcriptClient` of
  `AgentConversationDetailScreen`, `buildTranscriptClient` and `transcriptFrameAttributes` of `AgentConnectionsPanel`.
  New role `--agents-read-only-note-bottom`. New text keys (`i18n-keys.json`).
- **Host, to adopt:** run the DDL above (the code works before it); override the two realtime grants with a read-only
  grant of the conversation's change-signal node alone (never the typed channel's listener credential or a mailbox)
  and pass `subscribeToConversationChanges` to the read-only clients; bind `findChatConversationAccountLabels()` to
  the labels of `findInspectAccountLabels()`; pass `transcriptClient` / `buildTranscriptClient`; translate the new keys;
  set `--agents-read-only-note-bottom` above a floating composer of its own.
- **Open (not built):** the English pause footer at the step limit (`AgentRunReport::toPauseFooterText()`) cannot be
  translated by a host while `AgentEvalAnalyzeCase::STEP_BUDGET_STOP_TEXT` recognises the stop by its English text; the
  evaluation should read the stored stop reason first. Tool names in the step lines stay English ("Tool: find worlds"):
  the package has no localized label per tool. A person's Slack text goes into the envelope as written, so a line of
  it shaped like a message start of the same channel parses as a message of its own in the admin's chip (the model
  reads the same text).

## 0.41.2

- **Added (web): one icon button of the canvas body beside "…" on the phone canvas's top row.**
  `useCanvasActions(actions, { primaryIconAction })` takes an optional `CanvasPrimaryIconAction` (`icon`, `label`,
  `onSelect`, `testId`, `disabled?`; new types `CanvasPrimaryIconAction` and `CanvasActionsOptions` in `/renderer`).
  It is drawn as the same 40 px round control as "…" (44 px target), named and titled by `label`, with
  `data-testid` = `testId` and `data-canvas-primary-icon-action`. Wider windows draw nothing new. The new member
  `CanvasHeadReport.setPrimaryIconAction` is optional, so a host's own `CanvasHeadContext` provider keeps compiling;
  callers of `useCanvasActions(actions)` are unchanged. The shape follows `CanvasAction`: a host passes `onSelect` and
  `disabled` (not `onClick` / `isDisabled`).

## 0.41.1

- **Added (web): the role `--agents-gallery-tile-edge` and `data-slot="image-gallery-tile"` on every `ImageGallery`
  tile** (`IMAGE_GALLERY_TILE_SLOT`, `/widgets`). The role is the tile's 1 px edge; unset it is `--agents-brd-gl` as
  before, `transparent` drops the line and keeps the tile's size; the selected tile keeps its CTA edge and ring. A host
  can now restyle the tile alone instead of `--agents-brd-gl`, which changes every border of the chat.
- **Changed: a background job is named by its label, never by its number, in every notice the model may pass on to
  the owner.** The end notification reads `Background job «site download dl-38 of example.com» SUCCEEDED (…)` (was
  `Background job #18 «…»`), a wake-up that rang `Wake-up (set 10 min ago): <note>` (was `Wake-up #14 …`), the
  "Still running:" line of a run-end or job-end notification and the state note `Running in the background: «…» (95 s)`
  name each job by its label (new `AgentBackgroundJob::buildNameWithoutNumber()`; `«<kind>»` for a job without a
  label). The number stays where it is the argument of `stop_background_job`: the status report of
  `check_delegations`, the answers of `stop_background_job` and `wake_me`, the detached tool answer ("Still running in
  the background as job #12", which `mgamadeus/ddd-agent-sandbox` reads), and the trace's step facts. Stored
  notification rows keep their text.
- **Changed (web): the owner's line of a running background job** (`RunningBackgroundJobLines`) shows the job's label
  and its clock without "Background job #12"; the Stop button's accessible name is "Stop the background job %name%"
  (new text key, replaces "Stop background job #%number%"). The number stays in `data-background-job-id`.
- **Fixed (web): `MiddleEllipsisText` keeps the space at its cut.** A name whose cut falls on a space ("Events &
  flyers") read "Events& flyers": the start part dropped its trailing space as a flex item. The whitespace at the cut
  is now one non-breaking space of the part, so the ellipsis is measured with it.

## 0.41.0

- **Changed defaults (behaviour change for every host that sets nothing):** `viewImages` shows up to 8 pictures per
  call (was 4); a `showFiles` card up to 50 files (was 20); `copyFiles` up to 200 files and empty folders per call (was
  50); a chat post up to 20 files (was 10); the OCR fallback of `readDocument` up to 50 pages (was 20); the mail reader
  fetches IMAP messages up to 10 MB (was 2 MB). A host that wants the old values sets the keys below.
- **Added: host limit settings.** Every hard-coded limit a host may raise or lower is a key in the package's config files,
  read per key with `Config::getSetting()` through `DDD\Domain\AI\Libs\Settings\AgentLimitSettings` (a host file
  that leaves a key out keeps the package default; never an environment variable). New keys:
  `AI.fileSources.viewImages.maxPerCall` (8, at most 12) and `.svgMaxEdgePixels` (1024);
  `AI.drives.showFiles.maxFilesPerCard` (50, at most 100), `AI.drives.copyFiles.maxItems` (200), `.maxTargets` (10),
  `.maxFolderDepth` (12); `AI.documents.maxOcrPages` (50), `AI.documents.textFileExtensions`;
  `AI.agentConnections.operationLimits.` `chatPostMaxFiles` (20), `chatPostMaxTotalBytes` (100 MB),
  `imapMessageMaxBytes` (10 MB, at most 50 MB), `slackMaxFilesPerMessage` (10), `driveCopyMaxParts` (50), `driveCopyMaxPartBytes`
  (100 MB), `driveShareRoles` (`reader`, `commenter`, `writer`, `fileOrganizer`; a subset narrows), `calendarFreeSlotsMaxDays`
  (62), `calendarAgendaMaxCalendars` (20, at most 50); `AI.agentTasks.schedules.` `maxActivePerAgentSpace` (20),
  `maxRecurringCreatedPerDay` (5), `maxCronFiringsPerDay` (4), `minSecondsBetweenFirings` (0),
  `scheduleToolsInScheduledRuns` (false); `AI.agentGoals.maxTreeDepth` (3); `AI.agentUI.maxScreenFilters` (6, at most
  20), `clientToolAnswerMaxCharacters` (24,000), `screenPictureMaxBytes` (614,400, at most 5 MB),
  `screenPictureMaxPixels` (4,000,000, at most 20 MP); `AI.webSearch.hits.maxHitsPerQueryCeiling` (20);
  `AI.contextRetention.maxIdenticalFailedReads` (2), `.maxStepsPerTurnCeiling` (120). The table with the getters:
  skill `ddd-module-agents-specialist`, reference `host-limit-settings.md`. Fixed and no setting: the tool picture
  decoder (PNG/JPEG/WebP, 5 MB, 20 MP), the executor's 12 pictures per result, Core's untrusted-input helpers, the safe
  outbound links, the IMAP and MIME protocol caps.
- **Added: `viewImages` shows an SVG** as the PNG Core's `SvgRasterizer` draws (Core 3.64.0; sanitised, `rsvg-convert`
  under a memory cap), fitted into `svgMaxEdgePixels`. Where Core cannot render, the SVG is refused before a byte is
  read with Core's reason (`cannot rasterise SVG here: <reason>`). **Host action for SVG:** install `librsvg2-bin`
  (Debian / Ubuntu; `librsvg` on Alpine) and `prlimit` (util-linux) in the image of the workers; without them nothing
  changes but the refusal names why. `showImages` still refuses an SVG without a gallery preview.
  `AgentFilePicturesService::requireNoSvgPicture()` is replaced by `requireSvgPictureRasterisable()`; new
  `findSvgRasterizerUnavailabilityReason()`, `rasterizeSvgToPng()`, `isSvgContent()`.
- **Changed: Slack.** A chat post with more than 10 files completes its uploads in groups of 10 (the first carries the
  text). Files of an inbound message beyond `slackMaxFilesPerMessage` are no longer dropped silently: each such message
  is a WARNING of the issues log (error group `agentConnectionChatFilesDropped`).
- **Changed: limit constants are defaults.** Code that compares against a limit asks the getter
  (`RunSettings::getMaxStepsPerTurnCeiling()`, `AgentGoal::getMaxTreeDepth()`, `AgentUIMCPPackage::getMaxFilters()`, …);
  the constants keep their names and hold the defaults. `WebSearchHitListFilters::fromToolArguments()` takes the hit
  ceiling as an optional last argument. The web client applies up to 20 screen filters and a drive files card up to
  100 references.
- **Added (web): the package's canvas bodies stay reachable.** `/renderer` exports `ImageGalleryCanvasBody`, the frozen
  map `packageCanvasBodies` and `getPackageCanvasBody(canvasId)`: a host that replaces a package body with
  `registerCanvasBodies` can still wrap the original.
- **Added (web): the team-share rules of released drive roots are pure.** `agentConnectionDriveTeamShareFilesLevelChoicesUnder`,
  `isAgentConnectionDriveTeamShareAsConnection`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS` and
  `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION` are exported by `./connections/pure` and `./admin/connections-api`
  too (the same bindings as `./admin`).
- **Added: a contract test that every tool of the package declares its effect** (`EveryPackageToolDeclaresAnEffectTest`),
  the 42 connection tools named on their own; all already carried `MCPToolEffect`.
- **Removed (breaking):** `FilesAgentConnectionAdapter::readFile()` and its Google implementation
  `GoogleAgentConnectionAdapter::readFile()` (no caller in the package; reading a connected drive's file goes through
  `readDocument` / the drive content reader). Host code that calls `readFile()` on an adapter reads through
  `readDocument` / the drive content reader instead; a host adapter that implements it keeps an unused method.

## 0.40.2

- **Changed (behaviour): a person's post through another app is read as that person's message.** In the channels
  the agent is in, a Slack message whose `user` is a person and that another app posted with the person's user token
  (`bot_id` and a foreign `app_id`) now reaches the agent with that person as author: the same account link, the same
  channel behaviour (READ_WHEN_ASKED answers only a mention or a reply to the agent; WATCH and ALWAYS ask the
  classifier as for any person). 0.40.1 dropped it with the warning `BOT_MESSAGE_WITH_PERSON`; the adapter no longer
  sets that reason (`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON` stays so that drop records of 0.40.1
  still read as warnings; `SlackAgentConnectionAdapter::isBotMessageWithPerson()` is deprecated and no longer called).
  An application whose people post through integrations in such channels now sees those posts read and, per channel
  mode, answered.
- **Changed: only the agent's own messages and posts without a person are bot messages** (`BOT_MESSAGE`, level
  `debug`, as before). Own (`SlackAgentConnectionAdapter::isOwnMessageOfEvent()`): `user` or `bot_profile.user_id` is
  the agent's user from `authorizations`, or `app_id` / `bot_profile.app_id` is the agent's app (`api_app_id`), also
  with a person as `user`; a `bot_id` in a delivery that names neither stays own. Without a person
  (`SlackAgentConnectionAdapter::isPureBotMessageOfEvent()`): the subtype `bot_message`, a `bot_id` without `user`,
  or a `user` that is the posting bot's own bot user (`bot_profile.user_id`). Both rules also apply to the `message`
  / `previous_message` of an edit or a deletion (`SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()`, which
  takes the delivery's app as an optional third argument). The drop facts (`hasBotId`, `appId`, `hasUser`,
  `isOwnApp`, `isOwnBotUser`) are unchanged. No schema change.
- **Changed: a yes posted through an app never answers a step card.** A plain-text yes or no in the thread answers
  an open step only when the person wrote it in Slack itself; a message with a `bot_id` or an `app_id` (an integration
  posting with the owner's user token) is routed as a normal message, the step waits for the click
  (`AgentConnectionChatStepCardsService::isAcceptedAsTextAnswer()`, protected hook). Without
  `AI.ownerConsent.stepConfirmation.byButtonInChat` the decision model still reads such a message as an owner row; a
  host whose people let automations post with their token sets `byButtonInChat` true.
- **Changed: the unknown-author line answers a post through an app once per hour.** Another app's bot user looks
  like a person posting through that app when the event carries no `bot_profile.user_id`; such a post is now read.
  Its author is never linked, so a mention of the agent gets the unknown-author line at most once per hour, connection
  and author (`AgentConnectionInboundService::claimUnknownAuthorLineOfAppPost()`, protected), so two bots never answer
  each other. A person writing in Slack itself gets the line every time, as before.

## 0.40.1

- **Changed: every dropped inbound event reaches the list of recent drops** (`app:agent:connections:inbound-drops`),
  each with a level (`AgentConnectionDroppedInbound::$level`: `warning` or `debug`). Before, only drops that may have
  cost a person's message were kept; a bot's message, the agent's own post and housekeeping subtypes were a debug log
  line only. The issues log still receives only warnings, with the same rate limit. The list keeps its cap of 100
  (`MAXIMUM_KEPT_DROPS`); when it is full the oldest debug drop leaves first, so a flood of debug drops never pushes a
  warning out (`AgentConnectionDroppedInboundsService::trimStoredDrops()`). A list written by an earlier version reads
  as warnings. A host subclass of `AgentConnectionInboundDispatchService` gets the new protected
  `keepDebugDroppedInbound()`.
- **Added: who posted a dropped event, without naming the author.** Each drop record (and the command's JSON, additive)
  carries `hasBotId`, `appId` (the app it was posted through: Slack `app_id`), `hasUser`, `isOwnApp` (`appId` is the
  agent's app, `api_app_id`), `isOwnBotUser` (the user is the agent's bot user from `authorizations`) and `subtype`.
  Never text, the author's id or the channel. `AgentConnectionInbound` gains `hasBotId`, `authorAppId` and
  `providerEventSubtype`.
- **Added: a message a person posted through another app warns.** A message with a `bot_id`, a `user` that is not the
  agent's bot user, no `bot_message` subtype and an app other than the agent's (a person's user token used by an
  integration) is still dropped, now with the adapter reason `BOT_MESSAGE_WITH_PERSON`
  (`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON`, `SlackAgentConnectionAdapter::isBotMessageWithPerson()`)
  and as a WARNING of the issues log (its own error group). Before, it was a debug line: Slack answered 200 and nothing
  was recorded. Another app's own bot user looks the same in the event and warns too (one line per group every ten
  minutes; its error group and rate limit are per app it was posted through, so one chatty app never hides another
  app's warning). A delivery that names neither the agent's bot user nor its app never warns (its own post cannot be
  ruled out).
- **Changed: `app:agent:connections:inbound-drops`** shows the level and a "posted by" column and takes
  `--level=warning|debug|all` (default `all`); `AgentConnectionDroppedInboundsService::findRecentDroppedInbounds()`
  takes the level as an optional second argument.

## 0.40.0

- **Added: `showImages` (skill `Agent.Files`, `AgentFilesMCPPackage::showImages()`, `AgentDriveImagesShowRequestDto`)
  shows pictures to the OWNER.** It writes the package widget `ImageGallery` with drive or file source references
  (`files`, at most 12, `captions` by position, `title`; `selection` `none` / `one` / `many` with a `name` for a pick,
  e.g. among logo candidates: the pick arrives as `ImageGallery <name>: the operator picked A (drive/812)`). Each file
  is read as `showFiles` reads it, under the caller's rights; a folder, a file that is no picture, a picture without a
  preview in the gallery (SVG, TIFF, camera raw: `hasGalleryPreview()`, protected; the result says to use `showFiles`)
  and a picture of a connected drive (`external/<id>`: copy it into the own drive first) are left out with the reason.
  The skill `Agent.Files` teaches it. Chosen as a tool of its own rather than a mode of `showFiles`: the confusion was
  between seeing and showing, which two tool names (`viewImages` / `showImages`) carry in the catalog, and the picture
  gallery has arguments a file card has not (captions, a pick, a name).
- **Added: the optional `ImageGallery` field `layout: "large"`** (`ImageGalleryConversationWidget::LAYOUT_LARGE`,
  `LARGE_VISIBLE_FILES` 4; web `ImageGalleryLayout`, `IMAGE_GALLERY_LARGE_VISIBLE_FILES`): in the message the first four
  pictures large (read as PREVIEW), a "+N more" tile that shows the rest, kept inline; on the canvas every picture as a
  tile. A renderer without the field shows the tiles as before. Example 3 of `image-gallery-widget-contract.json`.
- **Changed: `viewImages` says that only the model sees its pictures.** Its description, summary, the first line of its
  result (`VIEW_IMAGES_SHOWN_TO_YOU_ONLY_LINE`) and its reading line (`VIEW_IMAGES_READING_LINE`): "only you see these
  pictures; the owner sees nothing. To show pictures to the owner use showImages."
- **Changed: `load_skills` answers.** "Already loaded" names the tools of the loaded sub-skills of the named skill and
  each sub-skill not loaded yet with its tools (`LoadSkillsSubSkillTools`). A `load_skills` call on a step that holds
  it back is answered with the loaded skills and their tools (`LoadSkillsTool::buildResultOfHeldBackCall()`), never
  "available again on a later step".
- **Added: the repeat guard counts unproductive skill loads.** A `load_skills` call that ran and loaded nothing, or whose
  name a load gate refused (`ToolCall::$loadSkillsCallRefusedASkill`, `ToolCall::isUnproductiveSkillLoad()`), counts
  per turn whatever its names (`AgentRepeatedToolCallCheck::MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN` 3,
  `countUnproductiveSkillLoadsInTurn()`, `AIConversationTurnMessages::countUnproductiveSkillLoadCalls()`): from the
  third, its answer lists what is loaded with its tools and the skills still loadable here
  (`LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads()`). The next step answers without tools only after more than
  three loads in a row that loaded nothing with no progress between them
  (`AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsSinceLastProgressInTurn()`,
  `AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()`; a completed tool call or a load that
  loaded something starts the count anew), so a long turn whose few repeated loads lie between real work keeps its
  tools. The flag rides the stored tool call JSON; a row stored before reads false.
- **Added: the skill frontmatter key `minReasoningEffort`** (`low`, `medium`, `high`; `AISkill::$minReasoningEffort`,
  `AISkills::findHighestMinReasoningEffort()`): while such a skill is loaded, every model call of the turn is sent with
  at least that effort (`AgentReasoningEffortDecisionsService::resolveMinReasoningEffortOfLoadedSkills()`,
  `AgentReasoningEffortLimits::raiseEffortToSendToSkillMinimum()`, trace `turn.reasoningEffort.skillMinimum`). It
  raises, never lowers, is clamped to the model's ceiling, leaves a fixed effort alone and also applies with the
  decision site `reasoningEffort` off; an effort reaches only a model and wire API that take one. The skill-file lint
  reports any other value.
- **Changed: `viewImages` says why it cannot show an SVG.** An SVG was refused as "no picture that can be rendered";
  now `<reference>: cannot rasterise SVG here: no safe SVG rasteriser is available on this server. Show it to the owner
  with showFiles.` (`AgentFilePicturesService::SVG_NOT_RASTERISED_TEXT`, `SVG_RASTERISER_UNAVAILABLE_REASON`,
  `isSvgPicture()`, `buildSvgNotRasterisedText()`). The SVG is recognised by its type or extension before a byte is
  read (a connected drive's file is not downloaded), else by the type measured on the bytes before the decoder; its
  markup is never parsed, fetched from or decoded. The untrusted-input standard of `mgamadeus/ddd` has no SVG
  rasteriser yet; the package builds none of its own.
- **Added: the states of a drive file as constants** (`AgentDriveFile::STATE_PENDING_SCAN`, `STATE_BLOCKED`,
  `STATE_QUARANTINED`, `STATE_WRITTEN_BY_THIRD_PARTY`, `STATE_UNCOMMITTED`; `STATES_REFUSED_BY_SCAN`,
  `isRefusedByScan()`, `buildStateText()`), so a store reports a file the scan refused apart from one still being
  checked. The file lines of `listFiles` and `findFiles` read a blocked or quarantined file as
  `blocked by the scan, will not be available` (`REFUSED_BY_SCAN_STATE_TEXT`) and a pending scan as
  `pending scan, still being checked` (`PENDING_SCAN_STATE_TEXT`); any other state as the store wrote it.
  `FileSourcesAgentDriveStoreService::STATE_THIRD_PARTY` is deprecated (same value).
- **Docs: the skill `ddd-module-agents-tools-specialist` names `showImages`** in its description ("showing pictures to
  the owner"), which is now 1,022 characters, within the limit of 1,024.
- **Hosts:** no DDL. A host that registers its chat widgets explicitly (instead of the package's widget registry)
  registers `ImageGallery` so the gallery `showImages` writes renders, and binds a `FilePreviewSource`. A host with its
  own `Agent.Files` skill file names `showImages` there. A skill whose work needs careful thought may declare
  `minReasoningEffort` in its frontmatter. The gallery previews raster pictures only (JPEG, PNG, GIF as its first frame,
  WebP, HEIC): an SVG is sent to `showFiles` until the file route previews it.

## 0.39.0

- **Changed (behaviour): a team share of a connected-drive place follows the connection.** The release of a connection
  to a space for the drive roots released there (`POST driveRoots/{id}/releases`, the "files only" share) stored its
  FILES level as a snapshot capped at write time, so a later change of the connection's FILES level was not followed.
  Now (`AgentConnectionsService::buildTeamShareFilesCeiling()`):
  - a `filesLevel` equal to the connection's own FILES level, or none for the space's first root, is stored "as the
    connection": the agent works in the space with the connection's FILES level of the moment, up and down
    (lowered by a place's own level as before);
  - a `filesLevel` below the connection's level is a fixed cap that stays (capped at read time while the connection is
    lower);
  - a `filesLevel` above the connection's level is **refused with 400** (`AgentConnectionRefusedException`), as a
    place's own level is; it was clamped before;
  - **a release without `filesLevel` for a space's first root gets the connection's level, no longer READ.** A
    release without it for a space that has a share keeps the stored level; the share restored when "only for me" ends
    a whole share stays a fixed READ (also while the connection is at READ: a later raise does not reach it).
  Stored in the existing JSON column `capabilityCeilings` of the releases: "as the connection" is the ceiling that caps
  nothing (`AgentConnectionRelease::CEILING_AS_CONNECTION`, `SEND_BY_RULE`, as a system connection's release to its own
  space has always been stored). **No DDL.** An older version reads such a row the same way.
- **Added: `teamFilesLevel` and `effectiveTeamFilesLevel`** on every root release of the drives answer
  (`AgentConnectionDriveRootRelease`, not stored, `AgentConnectionDriveReleasesService::fillTeamFilesLevels()`): the
  share as stored (null = as the connection, else the fixed level) and what the agent works with in that space on that
  root (the lowest of the connection's FILES level, `teamFilesLevel` and the root's `filesLevel`; `OFF` while no
  release of the connection stands there). New: `AgentConnectionRelease::findExplicitCeilingOfCapability()`,
  `AgentConnectionsService::findOwnLevelOfCapability()`, `findActiveReleasesOfEveryConnection()`.
- **Added: `app:agent:connections:team-shares-follow-connection`** (`AgentConnectionsTeamSharesFollowConnectionCommand`).
  A share stored before reads as a fixed cap and never changes by itself: a stored level equal to the connection's
  level of now may be a snapshot or an explicit choice. The command lists those shares (a dry run, the default;
  `--connectionId=<id>` for one connection; `findTeamSharesAtTheirConnectionsLevel()`), and with `--apply` lets each
  follow its connection (`makeTeamShareFollowConnection()`, audited on the connection, main mark kept). Idempotent.
- **Changed (web): the drives drawer shows a files-only share "· as the connection" or its fixed level**, and the
  release dialog offers the fixed levels below the connection's FILES level and "As the connection" (which sends no
  `filesLevel`). New from `/admin`: `agentConnectionDriveTeamShareFilesLevelChoicesUnder`,
  `isAgentConnectionDriveTeamShareAsConnection`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS`,
  `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION`; `AgentConnectionDriveRootRelease.teamFilesLevel` /
  `effectiveTeamFilesLevel`, `AgentConnectionDriveSpaces.connectionFilesLevel`. A fixed level the dialog does not offer
  (DRAFT, SEND_WITH_APPROVAL, written by an API client) shows its level name.
- **Hosts:** no DDL. After the update, run `app:agent:connections:team-shares-follow-connection` (dry run) and look at
  the listed shares; run it with `--apply` when they should follow their connection (once; a second run changes
  nothing). A client that sends a team share `filesLevel` above the connection's level gets 400 now; one that relied on
  a release without `filesLevel` giving READ sends `READ`.

## 0.38.4

- **Added: a dropped inbound event that may have cost a person's message is visible in production.** Before, every
  event the inbound dispatch dropped was one debug line, so on a stage that logs from `error` a Slack mention that
  Slack delivered with 200 vanished without a trace. Now every NO_SYSTEM_CONNECTION, the adapter's reasons SUBTYPE,
  NO_USER and PAYLOAD_TYPE_NOT_HANDLED, and any other drop of a `message` or `app_mention` event
  (`AgentConnectionDroppedInbound::isReportedAsWarning()`) is reported by the new `AgentConnectionDroppedInboundsService`:
  a WARNING of the issues log (`AgentConnectionInboundDroppedException`, one error group per reason and workspace, at
  most one line per group every 10 minutes) and an entry of the list of recent drops (the newest 100 for a week, in the
  connections' lock cache). A bot's or the agent's own message, also an edit of one, stays a debug line
  (`AgentConnectionInbound::$isAuthoredByBotOrAgent`), and so does a SUBTYPE drop of housekeeping that carries no new
  message of a person (`message_changed` — edits and link unfurls —, `message_deleted`, joins and leaves, topic,
  purpose, name, archive, pins, `ekm_access_denied`, `reminder_add`, …:
  `AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES`); any other subtype the adapter does not read, e.g.
  `me_message`, still warns. A drop now names the app (`api_app_id`,
  `AgentConnectionInbound::$providerAppId`), how it arrived and the configured inbound mode, the stage the connections
  are matched against beside Core's stage, and for NO_SYSTEM_CONNECTION the lookup keys and the workspaces of the
  stage's system connections; never text, author or channel. `dispatchInbounds()` takes the inbound mode as an optional
  third argument.
- **Added: `app:agent:connections:inbound-drops`** (`--limit`, default 20; `--format=json`): the recent drops for a
  person without access to the logs. It names the cache it reads and says so when that cache (APCu) does not reach the
  web processes.
- **Fixed: the stage of the connections is also read from the server variables.**
  `AgentConnectionsConfiguration::getCurrentStage()` read the process environment and the env files only, Core's
  `Config::getStage()` also `$_SERVER`: a web process with the stage variable only there matched its events against
  the stage `local` and dropped every one as NO_SYSTEM_CONNECTION.
- **Fixed: a signed Slack delivery whose body is no JSON object is a drop** (event type `unparseable`,
  PAYLOAD_TYPE_NOT_HANDLED) instead of nothing at all.
- **Hosts:** nothing to change. To read the drops from the console while the web server receives the events, the
  connections' lock cache must be shared (`AI.agentConnections.lockCacheGroup`, or a configured `redis` group).

## 0.38.3

- **Changed (web): the composer's files and uploads are one ordered list.** `AttachedFilesComposerTiles` drew the
  stored files before the uploads, so a tile jumped when its upload finished. Each tile now keeps the place it first
  appeared at, and a file takes the place of the upload it came from: the file named by the upload's new optional
  `fileReference`, else (an upload that named no file) a new file of the gone upload's name
  (`orderAttachedFilesComposerTiles`, `AttachedFilesComposerTile`, `AttachedFilesComposerSlot`,
  `AttachedFilesComposerOrder`). New tiles go to the end, new files before new uploads, so a first render is unchanged. The chips without the design language keep their order.
- **Added (web): `AttachedFileUpload.previewUrl`,** the host's preview of a picture upload (e.g. an object URL): the
  composer tile's thumbnail instead of the type mark. Drawn only as the `src` of an `<img>`, only for `blob:`,
  `data:image/…`, `https:`, `http:` or a same-origin path (`/…`, never `//`, `/\` or a tab or line break inside,
  which a browser reads as another origin; `attachedFileUploadPreviewUrlOf`); a picture that does not load falls back
  to the type mark.
- **Added (web): `data-key` on every composer tile and chip** (the file's reference or the upload's key), e.g. for the
  host to move the focus after a removal.
- **Added (web): `data-slot="attached-files-composer-tiles"` on the composer's tile list**
  (`ATTACHED_FILES_COMPOSER_TILES_SLOT`) and the optional roles `--agents-composer-tiles-padding` (default 8 px 8 px 0)
  and `--agents-composer-tiles-gap` (default 10 px).
- **Fixed (web): a file of an owner's message that is not stored yet opens again.** The default opening of
  `AttachedFilesStrip` needed the message id, so right after sending a file opened nothing. Without a message id it
  now opens the store's canvas by the reference alone, anchored on the page of the chat's agent space
  (`driveFileCanvasTargetOf` takes an optional fourth argument `pageAnchorAgentSpaceKey`); with the id it stays
  anchored on the message. Without an agent space it still opens nothing.
- **Hosts:** nothing to change; set `fileReference` on an upload once its file's reference is known, and `previewUrl`
  for picture uploads, to use the new parts.

## 0.38.2

- **Fixed (web): the files of the owner's message open in the canvas of a store named otherwise than their
  references' source.** The default opening of `AttachedFilesStrip` looked the opener up by the reference's source
  only (`drive` of `drive/812`), while a store registers under its store name (e.g. `clouddrive`), so the file opened
  nothing. The lookup now has one key, the reference (`driveFileStoreOfReference`): the opener under the source, else
  the store the host mapped the source to (`registerDriveFileReferenceSource(source, store)`, new), else the store that
  declared the source with its opener (`registerDriveFileCanvasOpener(store, opener, { referenceSources })`, new
  optional third argument, `DriveFileCanvasOpenerOptions`). New from `/widgets`: `readDriveFileCanvasOpenerOfReference`,
  `referenceSourceOf`, `unregisterDriveFileReferenceSource`; `driveFileCanvasTargetOf` takes `null` as store to resolve
  by the reference. A `DriveFiles` row keeps its block's store; `onOpenFile` / `canOpenFile` keep winning.
  **Hosts:** until the store package declares its sources, call `registerDriveFileReferenceSource("drive", "<store>")`
  (and `"external"` for connected drives) next to the store's registration.

- **Added (web): the host's upload state on the composer's files.** `AttachedFileUpload` takes `progress` (0–1) or
  `sentBytes` / `totalBytes` (the tile's line fills to the share and the state names it, "Uploading… 42%";
  `attachedFileUploadProgressOf`), `canRetry` (false drops the retry of one refused upload) and `testId` (its tile).
  `AttachedFilesStrip` / `AttachedFilesComposerTiles` take `onCancelUpload` (a remove button on a running upload),
  `testIdOfFile` and `statusLine` (`AttachedFilesStatusLine` with an optional `AttachedFilesStatusLineAction`: one
  line of the host's below the composer's files, e.g. a check it runs with a button; `AttachedFilesStatusLineView`).
  New text key "Uploading… %progress%". **Hosts:** nothing changes without the new fields; translate the new key.

- **Added (web): the design language per surface.** The markup switch read the opt-in only on `body` and the root
  element, so a surface that set `data-agents-design-language` on its own element got the new styles with the old
  markup. `AgentsDesignLanguageScope` (`isOn`, a box-less wrapper that carries the attribute and tells the switch
  through context) switches one surface; `useScopedAgentsDesignLanguage()` (`{ isOn, ref }`) reads the nearest
  ancestor with the attribute — once when the element mounts and again only when the attribute changes (one shared
  observer), never per render — and `isAgentsDesignLanguageOn(element)` answers for one element. `AttachedFilesStrip`
  reads its own place; `AttachedFilesGallery` and `AttachedFilesComposerTiles` take `rootRef`.
  `useAgentsDesignLanguage()` and `isAgentsDesignLanguageOn()` answer as before (plus an enclosing scope).
  **Hosts:** nothing to change; a host that switched a surface by the attribute now gets the markup there too.

- **Changed (web): the file viewer's default veil is the design's dark veil.** The fallback of `--agents-viewer-veil`
  was 90 % of `--agents-neutral-900`, which a host that maps the neutral scale to its own (or flips it in dark mode)
  lightened until the page showed through. It is now 90 % of the new token `--agents-neutral-950` (`#081018` in light
  and dark, with its triplet `--agents-neutral-950-rgb`): rgba(8, 16, 24, 0.9). **Hosts:** a host that sets
  `--agents-viewer-veil` keeps its veil; one that wants another base sets `--agents-neutral-950`.

## 0.38.1

- **Added: whether the agent asks before a write and before a delete, per place of a connected drive.** Every root of
  the drives answer (`AdminAgentConnectionDriveRootsGetResponseDto`, all drive routes) carries the read-only facts
  `writesNeedConsent` and `deletesNeedConsent` (`AgentConnectionDriveRoot`, never stored; `true` asks, `false` runs
  without a yes, `null` = the agent does not make that step there). They tell apart two places that both show "write
  without asking": a place left as a `SEND_BY_RULE` connection still asks before a delete (trash), a place set to
  `SEND_BY_RULE` does not. Computed by the outward gate's own function
  (`AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()` on `levelsRequireConsentForStep()` and
  `placeDecidesWithoutConsentUnder()`, which `AgentConnectionOperationsService::runOutwardStep()` now calls for the
  levels part of its decision); no behaviour changes. Before the column `filesLevel` exists every root reads as its
  connection. Web: the types (`AgentConnectionDriveRoot`) and the drives drawer, which names the difference beside the
  effective level ("Ada writes without asking, asks before deleting"; new text keys in the context
  `agent-connection-drive`).

## 0.38.0

- **Changed (behaviour, breaking): a place's FILES level now binds a person's writes too.** `AgentConnectionOperationsService::runPersonStep()`
  (a person's upload, new folder, copy into, rename, move, trash or replaced content through a screen or a drive
  package) checks the level of the place the write touches (item and target folder, the strictest wins), as the agent's
  gate does: a place set to `READ` refuses with **403** (`AgentConnectionPlaceReadOnlyException`, a
  `ForbiddenException` with `reasonCode` `PLACE_READ_ONLY` and `agentConnectionDriveRootId`; the message names the place
  and the connection; audited as `REFUSED_BY_GUARD`), the connection's owner included. `WRITE_WITH_APPROVAL` and
  `SEND_BY_RULE` let a person's write through without a consent step; no level inherits. Before, a person's write
  checked only the connection's level and went through in a read-only place. Before the column `filesLevel` exists, or
  while no place has a level, nothing changes and no adapter is built (`AgentConnectionDrivePlaceLevelsService::hasPlaceWithOwnFilesLevel()`).
  **Hosts and client packages:** hide the write actions (upload, new folder, copy into, rename, move, trash) in a
  read-only place, and show a 403 with `reasonCode` `PLACE_READ_ONLY` as the refusal it is.
- **Added: the level a person works with in a place**, for a screen that hides write actions:
  `AgentConnectionDrivePlaceLevelsService::findPersonFilesLevelOfItem()` (READ in a read-only place, else the person's
  level) and `findPlaceFilesLevelOfItem()`; for a client that holds the place's level itself
  `AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel()` and `AgentConnectionDrivePlaceLevel::findPersonFilesLevelUnder()`.
- **Fixed: a mount's outward-write decision made by its store is kept.** `AgentDriveStoresService` no longer overwrites
  `AgentDriveMount::$isOutwardWriteConsentRequired` that a store set (true or false) with `AI.drives.outwardWritesNeedConsent`;
  the setting and the hook `isOutwardWriteConsentRequired()` only fill a mount left null. A connected-drive place at
  `SEND_BY_RULE` is now described to the model as `rw`, as its writes run, not as "write with consent".

## 0.37.0

- **Added (web): the file viewer, `FileViewer`** (`/widgets`): every picture of the package over the whole page on a
  dark veil — the head with name, "2 of 4", zoom, full screen, "Download", "Show in Files" and close; the stage with
  round arrows; the thumbnails. Zoom fit / 100 / 200 / 400 % by + and −, the wheel and a pinch at the pointer, a double
  tap between fit and 100 %, a mini map while zoomed; keys ← → (pan while zoomed), PageUp / PageDown, Home / End,
  + − 0 1, Esc; loading and failed states with "Try again"; a modal dialog with the focus kept inside and given back to
  the opener; reduced motion fades; in the phone layout swipes, a swipe down to close and the actions as two pills.
  Pictures (`FileViewerPicture`) by `reference` (the `FilePreviewSource`), `url` or `readUrl`. The pure parts are
  exported (`fileViewerKeyActionOf`, `FILE_VIEWER_KEY_ACTIONS`, `fileViewerFitScaleOf`, `nextFileViewerZoomStepOf`, …;
  web README › "The files of the own message and the file viewer").
- **Added (web): "Download" and "Show in Files" as the app's hooks:** `AgentsEnvironment.downloadFile` and
  `showFileInFiles` (`AgentsFileTarget`: `reference`, `name`, `agentSpaceKey`; `canDownloadFile`, `downloadFile`,
  `canShowFileInFiles`, `showFileInFiles`). Without them the viewer shows neither; a picture without a reference never.
- **Changed (web): one viewer.** `ImageGallery`'s enlarge opens the file viewer (its test id stays
  `<testId>-lightbox`; the old lightbox and its styles are gone); a picture of a `DriveFiles` block whose store has no
  canvas opens it (`drive-files-widget-open-viewer`, read through the store's `readFileContent`) instead of a new tab;
  `openImageGallery` without the app's own `openImageGallery` opens it over the page (`openFileViewerOverPage`) instead
  of the start image in a new tab. An app's own lightbox still wins.
- **Added (web): the files of the own message under the design language.** `AttachedFilesStrip` keeps its API; while
  `data-agents-design-language` is set on `body` or the root element (`useAgentsDesignLanguage`,
  `isAgentsDesignLanguageOn`, `AGENTS_DESIGN_LANGUAGE_ATTRIBUTE`: the markup switch of the same opt-in the stylesheet
  reads) it draws the picture block (`AttachedFilesGallery`: one picture 4:3 or a portrait 3:4, two, three, four, "+N"
  from five) with file tiles (`AttachedFileTile`, type mark and facts) in the message, and 64 px tiles
  (`AttachedFilesComposerTiles`: remove, progress line, a refused upload's red line and retry) in the composer. New
  optional props `onRetryUpload`, `onOpenPicture`, `onOpenFile`, `canOpenFile`, `messageId`. A picture opens the file
  viewer; a file the canvas of its store's opener (`registerDriveFileCanvasOpener`) anchored on the owner's message.
  Without the attribute the chips are unchanged. The layout is exported (`attachedFilesGalleryLayoutOf`,
  `attachedFileTypeMarkOf`, `splitAttachedFilesIntoPicturesAndFiles`, …).
- **Added (web): the message id for the widgets of the owner's message.** `ConversationMessageUser` takes `messageId`
  (the message list passes it) and hands it to every widget of the message, as an assistant reply's widgets get theirs.
- **Fixed (web): a drive file canvas an attached file opened restores after a reload.** A canvas kind opened by
  `DriveFiles` counts `AttachedFiles` as an opener too (`DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES`,
  `withDriveFileCanvasOpenerWidgetNames`); a `turn` canvas anchored on an owner's message lasts until the next owner
  message.
- **Added (web): `size` and `modifiedAt` on `AttachedFile`** (optional: a whole number of bytes; an offsetless UTC
  `Y-m-d H:i:s` or ISO date-time), read from the block when valid and shown in the file tile's facts. The composer
  writes them when it knows them; the server passes the block's fields on as they are (no server change).
- **Added (web): the icon names `chevronLeft`, `zoomIn`, `zoomOut`** (the default draws each). **Breaking for a host
  `Icon` that maps every `AgentsIconName` exhaustively:** it maps the three; `chevronLeft` must point left.
- **Added (web): the optional roles `--agents-viewer-veil`** (default 90 % of `--agents-neutral-900`),
  **`--agents-accent-on-dark`** (default `--agents-fg-on-dark`) and **`--agents-file-viewer-layer`** (default 1100).
- **Added (web):** text keys of the viewer and the tiles in `i18n-keys.json` ("Show in Files", "Fit", "Zoom in",
  "Loading picture …", "%count% picture", …).
- **Host adoption (files and viewer):** drop a host copy of the picture block, the file tiles, the composer tiles and the
  picture viewer and render `AttachedFilesStrip` (or the package's `AttachedFiles` widget); set `downloadFile` and
  `showFileInFiles`; set `data-agents-design-language` where the design language is on (one attribute for styles and
  markup); map `chevronLeft`, `zoomIn`, `zoomOut` in your `Icon`; map your veil, on-dark accent and viewer layer to
  the three roles; translate the new keys of `i18n-keys.json`; a host whose own widget opened a drive file canvas from
  the own message with a page anchor can rely on the message anchor and the restore now.

## 0.36.1

- **Fixed: an expired step left the agent stuck on its old answer.** A step stored for the owner's click
  (`byButtonInChat`) that expired unclicked left the model with only the step's result "NOT DONE YET … do not call this
  tool again for it": it kept telling the owner that the step waits in its widget (no longer clickable) and called no
  tool, also after the application let the write run without consent. Now `AgentStepConfirmationsService` is a
  turn-start listener (`beforeTurnStarts()`): before the first model call of a turn it expires the open steps past
  their expiry and tells the expired steps not told yet in ONE signal
  (`StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED`, `SIGNAL_STEPS_ENDED`, one line per step,
  at most `MAXIMUM_STEPS_PER_ENDED_SIGNAL`): nothing was done, the widgets can no longer be clicked, call the tool
  again when the owner still wants the step (it then runs directly or shows a new widget). The signal owes no work: it
  never starts or wakes a turn. A told step carries `EXPIRED_AND_TOLD_TEXT` as its outcome; only steps whose tool call
  is in the turn's rows are told. Expired rows written before (no outcome) are told once at their conversation's next
  turn. The turn start costs one indexed read of the open and the untold expired steps; a told step is not read again.
  No DDL.
- **Fixed: the step's result scopes "do not call again" to the time it waits**
  (`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`, also in `copyFiles`): once told that the step expired, the
  model calls the tool again.
- **Fixed: a step called again in the same owner turn showed a second widget.** The same tool with the same arguments,
  while the step stored earlier in the turn is still open, stores nothing and writes no widget; the tool answers
  "nothing new was stored … still waits … in the widget of step #N" (`OwnerConsentVerdict::$isRepeatOfStepStoredInThisTurn`,
  `AgentStepConfirmationsService::isOpenStepAskedEarlierInTheSameOwnerTurn()`). The open step was reused before, but
  its widget was written again for every repeat. In a later owner turn the step still gets its widget again.
- **Host notes:** nothing to adopt. Stored steps keep their status when a setting changes
  (`AI.drives.outwardWritesNeedConsent`, `byButtonInChat`); an open step stays clickable until it expires. A drive
  tool that wants the writes of one turn on one widget sets the mount's bundle key
  (`OwnerConsentRequest::withBundleKey()` with `AgentDriveMount::buildWriteBundleKey()`); without it every write of a
  series is a widget of its own. A host that reads the analysis transcript sees the new signal as `WAITING STEPS ENDED`.

## 0.36.0

- **Added: a FILES level per place of a connected drive.** Every drive root (`AgentConnectionDriveRoot`, a folder,
  shared drive or rule root) may carry its own level in the new nullable column `filesLevel`: `READ` (the agent reads,
  every write is refused with a text that names the place), `WRITE_WITH_APPROVAL` (every write, a trash included, asks
  first: the owner's consent step while the owner is there, an approval request in an unattended run, also where the
  connection's rule would write without a yes) or `SEND_BY_RULE` (writes and trashes without a yes while the
  connection's own FILES level is `SEND_BY_RULE`); null = as the connection, as before. The level the agent works with
  is the lower of the place's and the connection's (`AgentConnectionDriveRoot::findEffectiveFilesLevelUnder()`); a
  write that touches several places (a move) takes the strictest of the places of its item and its target folder
  (`AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfOperation()`, `AgentConnectionDrivePlaceLevel`).
  Enforced in `AgentConnectionOperationsService::runOutwardStep()` for every FILES write (`createFile`, `renameFile`,
  `moveItem`, `trashDriveItem`, the document and copy steps), before the stage guard and an approved request; without
  consent never skips the untrusted-read guard, the stage guard, the limits or the schedule gate.
- **Added: `POST /driveRoots/{driveRootId}/filesLevel`** (`AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootFilesLevel()`,
  body `filesLevel`: `READ`, `WRITE_WITH_APPROVAL`, `SEND_BY_RULE` or null = as the connection). Whoever manages the
  connection, under its own rights; an active root of that connection only. **A level above the connection's FILES
  level is refused with 400, not clamped**; an unknown value 400; before the DDL 409. The drives answer
  (`AdminAgentConnectionDriveRootsGetResponseDto`, every drive route) carries per root `filesLevel` and
  `effectiveFilesLevel`, and `connectionFilesLevel` and `placeFilesLevelsAvailable`.
- **Unchanged: `filesLevel` of `POST /driveRoots/{id}/releases`** stays the FILES ceiling of a space's release for its
  released roots and never writes the place level; in such a space the lowest of the three counts.
- **Added (web):** "Files here" per active root in the drives drawer (`AgentConnectionDrivePlaceLevel`): as the
  connection, read only, write with consent, write without consent (levels above the connection are not offered) and
  the effective level; shown without the control to a viewer who does not manage the connection, hidden while
  `placeFilesLevelsAvailable` is false. The api hook `useSetAgentConnectionDriveRootFilesLevelMutation` (optional for an
  api object a host builds itself), the request `setDriveRootFilesLevel`, the types `AgentConnectionDrivePlaceFilesLevel`
  and `AgentConnectionDriveRootFilesLevelArg`, the helpers `agentConnectionDrivePlaceFilesLevelsUnder`,
  `agentConnectionDrivePlaceFilesLevelChoiceOf`, `canSetAgentConnectionDrivePlaceFilesLevel`,
  `isAgentConnectionDrivePlaceFilesLevel` and the constants `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS`,
  `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT`, `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL`; new text keys in
  `i18n-keys.json` ("Files here", "As the connection", "Read only", "Write with consent", "Write without consent",
  "%agentName% works here at: %level%", "The level of the place could not be changed", "“%name%”: %level%").
- **Changed (internal):** the code-before-schema probe of the chat schema (0.33) is now the base
  `AgentConnectionAddedColumnsSchemaService` with the repository traits `AgentConnectionAddedColumnsRepoTrait` /
  `AgentConnectionAddedColumnsRepoSetTrait`; `AgentConnectionChatSchemaService` and its traits keep their names and
  behaviour. `AgentConnectionDriveRootSchemaService` probes the new column the same way.
- **DDL** (additive, nullable, no index; the code runs before it: every place is as its connection, the change answers
  409). With a table prefix or a `tableNames` entry use the host's table name.
  - MariaDB: `ALTER TABLE AgentConnectionDriveRoots ADD COLUMN filesLevel VARCHAR(20) DEFAULT NULL;`
  - PostgreSQL: `ALTER TABLE "AgentConnectionDriveRoots" ADD COLUMN "filesLevel" VARCHAR(20) NULL;`
- **Host adoption:** run the DDL; a host with `DATABASE_TABLE_PREFIX` or `tableNames` regenerates its models
  (`app:generate-doctrine-models-for-entities`, the shipped `DBAgentConnectionDriveRootModel` has the column); a host
  that builds its own connections api object adds `useSetAgentConnectionDriveRootFilesLevelMutation` to show the
  control (without it the drawer shows the level only); a host that translates the admin texts adds the new keys. A
  drive store that writes through a mount of a connected drive honours the level only through `runOutwardStep()` with
  `itemId` / `parentFolderId` set.

- **Added (web): the chat on a phone.** Off by default; `AgentsEnvironment.phoneLayout` (`AgentsPhoneLayout`: `{}` or
  `{ maxWidthPx }`, default `AGENTS_PHONE_MAX_WIDTH_PX` = 767, a media query on the window) turns it on below the
  breakpoint. The chat root then carries `data-agents-phone-layout` (`data-agents-keyboard-up` and
  `--agents-keyboard-inset` while the on-screen keyboard is up), and the package lays out for a 390 px screen: a 16 px
  thread gutter, 20 px between turns and 12 px inside one, messages 15 / 22, the own message at most 84 % wide
  (radius 20, padding 10 / 14), the step summary as a 44 px line button, widgets over the whole column (padding 12),
  the composer as a 44 px pill beside the 40 px paperclip that opens into the box (radius 16, text 16 / 22 for one to
  five lines, a tools row of 40 px controls, 8 px above the keyboard; "Return" of a touch keyboard adds a line), the
  attachment rows (count line, 44 px rows, the name cut in the middle, remove and `onRetryAttachment`), a 40 px round
  "back to the newest" 12 px above the composer, and the top fade under a host's floating row. Wider windows and hosts
  without the setting are unchanged.
- **Added (web): `AgentSheet` and `AgentSheetRow`**, the bottom sheet of the phone layout (radius 28, grabber, 46 / 56 px
  rows, the foot with the 48 px round X; slide 240 / 180 ms, a 120 ms fade under reduced motion; drag to close below
  60 %, `shouldAgentSheetCloseAfterDrag`; focus trap, Escape for the top layer only, the focus back to the opener, ↑ ↓
  through the rows; test ids `agent-sheet` with `data-sheet`, `agent-sheet-close`, `agent-sheet-grabber`), and one layer
  at a time (`claimAgentPhoneLayer`, `closeAgentPhoneLayers`, `countOpenAgentPhoneLayers`). On a phone the attach menu
  of `ComposerAttachButton` is such a sheet (`agent-attach-sheet-device`, `agent-attach-sheet-<item id>`), and
  `AgentWindowSidePanel` is a sheet of the whole height (new props `kind` `history` | `search`, `foot`, `isOpen`).
- **Added (web): `AgentSidePaneSheet`**, the side pane's tabs as a sheet a host opens from its own control (its "…"
  sheet); a host tab of `AgentSidePaneTabs` takes `onClose`, `closeLabel`, `closeTestId` for an X of its own.
- **Added (web): the canvas on a phone** is a whole-screen dialog with back (`agent-canvas-back`), the title cut in the
  middle with a caption, "…" (`agent-canvas-more`) and up to two 48 px actions (`agent-canvas-actions`), without the
  composer. A canvas body reports the caption and the actions with `useCanvasCaption` and `useCanvasActions`
  (`/renderer`: `CanvasAction`, `CanvasHeadContext`, `splitCanvasPhoneActions`, `CANVAS_PHONE_SHOWN_ACTION_COUNT`).
- **Added (web):** `useAgentsPhoneLayout`, `useAgentsKeyboardInset`, `agentsKeyboardInsetOf`, `isAgentsPhoneWidth`,
  `agentsPhoneMediaQueryOf`, `resolveAgentsPhoneMaxWidthPx`, `AGENTS_KEYBOARD_UP_THRESHOLD_PX`, `MiddleEllipsisText`,
  `middleEllipsisPartsOf`, `MIDDLE_ELLIPSIS_KEPT_END_LENGTH`; the optional roles `--agents-own-message-fill`,
  `--agents-own-message-shadow`, `--agents-sheet-surface`, `--agents-sheet-shadow`, `--agents-sheet-veil`; text keys
  for the sheets, the canvas head and the attachment rows (`i18n-keys.json`).
- **Added (web): a density for the bound form controls.** `Checkbox`, `TextInput`, `TextArea`, `RadioGroup`,
  `Select`, `Tabs` and `DateInput` take an optional `size` (`AgentsControlSize`: `default` | `compact`) and
  `className`; the default controls draw `compact` (fields 32 px, segments 28 px, text 13 px) with a `--compact` class
  and put `className` on their root. The admin settings tab passes `compact` itself. A host binding maps `compact` to
  its library's small size and passes `className` on; a binding that ignores both keeps working, so a host no longer
  styles its library's internals by role to make the tab dense.
- **Fixed (web): `useResizableSplit` clamps a remembered width to the limits of the moment.** After the window got
  narrower than when the width was saved, `aria-valuenow` reported the stored value out of range and a drag started
  from it, so its first pixels moved nothing. `shownWidth`, the ARIA value and the start of a drag or a key move are now
  clamped on every read (`clampResizableSplitWidth`); the stored value stays unclamped until the reader changes the
  width, so it returns when the window grows again (`width` still reports it).
- **Host adoption:** set `phoneLayout: {}` (or your breakpoint); build the "…" sheet of your top row with `AgentSheet`
  and open the details with `AgentSidePaneSheet` (your view tab with `onClose`); render history and search with
  `AgentWindowSidePanel` (`kind`, `foot` for "New chat"); report a canvas body's caption and actions; pass
  `onRetryAttachment`; map your glass and sheet colours to the roles above. Your own top row and setup step line stay
  yours. A host `Markdown` or `Text` with its own font size keeps it on a phone.

## 0.35.1

- **Added (web): `ResizableSplitHandle` takes `testId`** (its `data-testid`, default `resizable-split-handle` as
  before), so a page with two handles can tell them apart.
- **Changed (web): the `storageKey` of `useResizableSplit` may change.** While the hook keeps the width, a new key
  shows the width kept under it (none, or a stored value that is no positive number: the default, i.e. the
  `defaultWidth` passed for that state) and every later change writes there; each key keeps its own width, also for
  the page when the browser has no storage or its access throws. A drag that runs while the key changes ends there, so
  it does not carry the old state's width into the new key. A host remembers one width per layout state (a pane
  without and with a canvas) by passing one key per state. Nothing changes for a host whose key stays the same.
- **Docs (web):** where a host finds the text keys of the side pane's admin settings tab and of the split handle: every
  key is in `@mgamadeus/ddd-agents/i18n-keys.json` with its English default (`usedIn`
  `src/chat/parts/AgentAdminSettingsPane.tsx`, `src/chat/parts/AgentSidePane.tsx`,
  `src/chat/ResizableSplit/ResizableSplitHandle.tsx`); the package ships English only.

## 0.35.0

- **Added (web): the conversation admin settings as a built-in tab of the side pane.** `AgentSidePaneTab` gains
  `admin` (label "Settings", text key), offered last by `agentSidePaneTabsOf(content, hasContext, canSeeAdminSettings)`
  and drawn by `AgentSidePaneBody` only with `canSeeAdminSettings` (default false: hidden). Its body is
  `AgentAdminSettingsPane` (also usable on its own): display toggles for the trace (`showToolCalls`,
  `showDelegations`, `showTokens`, `showCost`, `showRequestSnapshot` = "What the model saw", read by
  `ConversationTurnTrace`), drive overrides (model, budget lift, reply language, skill preload, turn closing,
  reasoning effort, stall recovery, the two plan-dynamics rows, the kill switch) and the decision layer of the shown
  conversation (resolved line per row, rows the environment switched off disabled). The tab shows the number of
  active overrides.
- **Added (web):** the per-browser store `useAgentAdminSettings`, `getAgentAdminSettings`, `updateAgentAdminSettings`,
  `resetAgentAdminSettings`, `normalizeAgentAdminSettings`, `agentAdminDriveOverridesOf`,
  `countAgentAdminActiveOverrides`, `DEFAULT_AGENT_ADMIN_SETTINGS`, `AGENT_ADMIN_SETTING_CHOICES`,
  `AGENT_ADMIN_SETTINGS_STORAGE_KEY` (localStorage, every access guarded; without storage it works in memory; an
  unknown or broken stored value reads as `inherit` / the default). Host override points of the tab (`adminSettings` of
  `AgentSidePaneBody`): `models` (the model override's list; default the client's `getSelectableModels`),
  `hiddenSettings` (a hidden setting is set back to its default and not sent), `extraSections` (placed by
  `position`), `decisionLayer`, `refreshKey`; labels through the host's texts and `labels.admin`.
- **Added (web): the chat's drive carries the overrides.** `startConversation` and `postMessage` of the client port
  take `adminDriveOverrides` (`ConversationAdminDriveOverrides`); `AgentChatController` fills them from the store at
  every send, the HTTP binding sends them as the query parameters the module's start and post DTOs already read (an
  override model wins over the picker's; `inherit` sends nothing). The server keeps the lock: the rows, the budget lift
  and a model off the customer's list apply only while an admin operates the session. The conversation read maps the
  decision layer an operating admin's read carries: `AgentsConversation.decisionLayer`
  (`ConversationDecisionLayerStatus`, `mapWireDecisionLayerStatus` in `/client`).
- **Tests (PHP):** the start and post DTOs hand every value the chat sends to the run-settings override, and a
  non-admin's override is dropped before anything is written (`AdminDriveOverridesOfTheChatTest`).
- **Action (host with its own settings popover):** drop the popover and its store; pass `canSeeAdminSettings` (your
  admin rule) to `agentSidePaneTabsOf(…, …, canSeeAdminSettings)` and `AgentSidePaneBody`, and let the "Admin" pill
  open the side pane with `setTab("admin")` (its badge: `countAgentAdminActiveOverrides(useAgentAdminSettings())`). A
  host that sent the overrides itself (through `extraRequestParameters` or its own binding) stops doing so: the
  package's drive sends them now, and a parameter of `extraRequestParameters` replaces the package's of the same name
  (one value per name, the host's wins), so a host value left in place would override what the tab sets. Pass your admin list of
  eligible models as `adminSettings.models` (`AgentAdminSettingsModel`: `name`, `label`, `description` for the metrics
  line); without it the override offers the customer's picker list. To keep what admins stored, read your old
  localStorage entry once and hand it to `updateAgentAdminSettings(normalizeAgentAdminSettings(old))` (same field names;
  rename a `budgetOverride` field to `budgetBypass`). Display toggles now default on, "What the model saw" included.
- **Added (web): `useResizableSplit` and `ResizableSplitHandle`** (`/chat`): a vertical separator that drives any width
  the host passes in (or keeps itself), with `minWidth` / `maxWidth`, the arrows and Home / End, `role="separator"` with
  `aria-valuenow` / `-min` / `-max` and `aria-orientation`, a double click back to the default, and optionally the width
  remembered per `storageKey` in localStorage (guarded). Also `clampResizableSplitWidth`, `RESIZABLE_SPLIT_KEY_STEP_PX`
  and the types `UseResizableSplitOptions`, `ResizableSplit`, `ResizableSplitSeparatorProps`, `ResizableSplitLimit`,
  `ResizableSplitHandleProps`. The package's canvas handle uses the same hook for its keys, ARIA values and reset (its
  drag, rubber band and pull-to-close are unchanged).
- **Added (web): `AgentsCanvasLayout.showsResizeHandle`** (default true): `false` switches the package's handle on the
  edge of a split canvas off; the divider toggle then shows again where `showsDividerToggle` allows it.
- **Action (host with its own handle):** a host that built its own resize handle and hid the package's with CSS can drop
  both: set `canvasLayout.showsResizeHandle: false` (or keep the package's) and build any other handle with
  `useResizableSplit` + `ResizableSplitHandle`.
- **Not in the package:** an admin list of all agent-eligible models (the package's model route is the customer's
  picker list) and the request snapshot switch of a start (`storeRequestSnapshot`) stay the host's.

## 0.34.1

- **Fixed: history cards without a title.** Many root conversations never got a display summary. Causes found and
  fixed: (1) a turn whose loop threw (provider error, budget refusal, a crash) skipped the summary refresh after the
  loop — it now asks before the error goes on; (2) a voice call's sentences are written by its session worker, never
  by a settled turn — the end of an answered call now asks for the summary; (3) a model answer without title or text
  (`null_summary`), a failed summary call and a scope that refuses automation left the conversation empty for good —
  such a conversation now gets a fallback title from the owner's first words
  (`AIConversation::buildFallbackDisplaySummary()`, `AIConversationsService::persistFallbackSummaryWhenNoneIsStored()`;
  no model call, no coverage marker, so the next settle asks the model again); a stored summary and a title edited by
  hand are never replaced; (4) a lost summarize message had no recovery — the reaper (`app:agent:reap`) has a
  missing-summary pass: root conversations of the last two days, older than ten minutes, with text and no summary, at
  most 50 per run, each dispatched as its account (`runMissingDisplaySummariesPass()`,
  `dispatchDisplaySummaryOfConversation()`).
- **Changed: empty conversations get no summary.** A conversation without a text of the owner or the assistant (and
  without a compaction cover) costs no summary call any more (`AIConversation::hasContentForDisplaySummary()`); the web
  client already lists only conversations with a title, so it stays out of the history.
- **Fixed: the summary language.** Title, text and outcome are written in the user's interface language, not in the
  language of the conversation's first messages: the language the conversation confirmed, else the space's
  (`AgentSpacesService::findKnownUserLanguageCode()`, new; `resolveUserLanguageCode()` reads it), passed as
  `{%SUMMARY_LANGUAGE%}` of the prompt `AI.Conversation.Summary`
  (`ArgusAIConversationSummary::buildSummaryLanguageInstruction()`); only when neither is known, the conversation's
  language.
- **Added: `app:agent:backfill-conversation-summaries`** (`AIConversationBackfillSummariesCommand`): writes the display
  summary of the root conversations still without one. Scope `--agentSpaceId` (or the space options the host's
  agent-spaces service declares, e.g. a location), `--accountId`, `--conversationIds`, `--limit` (default 100, 0 = all);
  `--force-full-rebuild` regenerates every summary in scope except a title edited by hand; `--async` dispatches to the
  summarize workers; `--dry-run` lists ids and counts; inline runs print the cost. Selection:
  `AIConversationsService::findConversationIdsForDisplaySummaryBackfill()` with `AIConversationSummaryBackfillScope`.
- **Action (host):** run `app:agent:backfill-conversation-summaries --dry-run` once, then without `--dry-run` (or with
  `--async` while the `ai_conversation_compaction` workers run) to fill the cards of existing conversations; repeat
  with `--limit=0` or in batches until the dry run counts 0.
- **Action (host):** an application that keeps the interface language somewhere else than the conversation's confirmed
  language or `AgentSpace::findLanguageCode()` (e.g. on the account) overrides
  `AgentSpacesService::findKnownUserLanguageCode()`. An application that replaced the prompt file
  `AI/Conversation/Summary.md` whole writes `{%SUMMARY_LANGUAGE%}` into its copy.
- **Fixed: the first account of a worker decided the model switch for every later one.** The skill binding was cached
  per process together with the availability of its packages, and `AgentModelMCPPackage::isAvailable()` asked the
  signed-in account: a turn worker offered `switchConversationModel` (and the skill text of `Agent.Model` with the
  switch) to every account after an allowed one, or to nobody after a refused one. The binding now caches only what the
  installation runs (`AISkill::getInstallationPackageClassesBySkillName()`, `MCPPackage::isAvailable()`); what an
  account is offered is decided on every read (`MCPPackage::isAvailableToAuthenticatedAccount()`, new, default every
  account; `AISkill::withoutPackagesUnavailableToAuthenticatedAccount()`), and the `ifToolOffered` /
  `whenToolsNotOffered` variants of the skill files follow it. `AgentModelMCPPackage` decides through
  `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()` per account; `getConversationModel` stays
  offered to everyone. The other packages' `isAvailable()` read configuration only and keep their per-process answer.
  What is code metadata reads the installation binding whatever account is signed in: the tool catalogs
  (`MCPToolAttributeCatalog`, `MCPToolEffectCatalog`, built once per process — a worker whose first account was refused
  the switch no longer loses the write effect of `switchConversationModel` for the later accounts), the widget catalog,
  the skill-file lint, the installation check, the tool statistics, the trace's tool catalog and the eval harness.
- **Action (host):** a host package whose `isAvailable()` depends on the signed-in account or the request moves that
  check to `isAvailableToAuthenticatedAccount()`; `isAvailable()` is read once per process.

## 0.34.0

- **Added: approvals in the Slack thread.** A stored step of a chat conversation (owner's click) gets an approval card
  in its thread, posted by the bot under the turn's answer (`AgentConnectionChatStepCardsService`): what happens (target
  channel and thread, the text, the file names, or the step's lines; a list numbered) and two buttons whose value carries
  a random token, never an id (`approval:<token>:APPROVE|REJECT`). A click, or the owner's plain-text yes or no in the
  thread, answers the SAME stored step through `AgentStepConfirmationsService::execute()` / `discard()`; the outcome
  resumes the waiting turn, whose answer goes into the thread. The text answer is deterministic: only the linked owner's
  own conversation of the thread, exactly one open step with its card in this channel and thread, a message posted
  after the card, a whole message of `stepApproval.yesWords` / `noWords` (edits and the bot's messages never count);
  several open steps ask for the buttons; anyone else's yes and read-along text are normal messages. A foreign, expired, closed or unknown click answers only the clicker (`chat.postEphemeral`) and
  changes nothing. The card is updated to its outcome (`chat.update`), also after an answer in the admin; it names the
  linked chat user, else `ownerLabel`, never an account number. File names on the card show text-direction and
  invisible characters escaped (`UnsafeNameCharacters`).
- **Added:** settings `adapters.<PROVIDER>.stepApproval` (`AgentConnectionStepApprovalSettings`: switches, words,
  wording; words and wording English by default), `AgentStepConfirmation::$chatCard` (`AgentStepChatCard`, stored under
  the key `chatCard` of the `targetText` JSON column, no DDL), the step preview kind `AgentStepPreview::KIND_CHAT_POST` (written by
  `postChatMessage`), `SlackAgentConnectionAdapter::postStepCard()` / `postEphemeralLine()`, the chat trace markers
  `STEP_CARD`, `STEP_APPROVED`, `STEP_CANCELLED` with `decidedBy` `BUTTON` / `TEXT` (shown by the admin's conversation
  view as "approved in Slack (text)").
- **Action (host, Slack):** turn on Interactivity in the Slack app with the Request URL on the inbound route of the
  Events API (the clicks are signed with the same signing secret); Socket Mode delivers them without a setting.
- **Action (host):** a host whose people answer in another language (e.g. German "ja" / "nein") sets
  `adapters.SLACK.stepApproval.yesWords` / `noWords`; the package default is English, and a configured list replaces
  the default list (list the English words too when they should still count). It also sets the wording of the card
  (`postTitle`, `postButton`, … `ownerLabel`; the full list in the reference). Cards and text answers are on by default
  (`cardsEnabled`, `textAnswersEnabled` true); a host that wants clicks only sets `textAnswersEnabled` false.
- **Host note:** a routing double of `AgentConnectionInboundService` that runs `handleChannelMessage()` without a
  database overrides `getChatStepCardsService()` (the text answer reads the conversation's open steps).

## 0.33.2

- **Added: the agent tells which model answers.** New tool `getConversationModel` (`AgentModelInfoMCPPackage`,
  package id `agent.model.info`, READ, no arguments), bound to `Agent.Model` beside `switchConversationModel`. It names
  the model of the message that called it and the model of a pending switch (the root conversation's
  `aiModelNameOverride`), as the picker list's display name, else the catalog name; with no recorded model the agent
  says it cannot tell instead of guessing. Only the model's name is revealed, no key, endpoint or provider setting.
  The package is available to everyone, so `Agent.Model` is now offered also where nobody may switch (the package
  default, `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()`): there the skill keeps the
  info package alone, its switch passage is gated out (`ifToolOffered: switchConversationModel`) and its routing
  texts come from `whenToolsNotOffered`. The skill's `decisionCriteria` and description now also cover "which model
  are you".
- **Action (hosts with their own `config/app/AI/skillPackages.php`):** the host's file replaces the package's whole, so
  the new binding reaches such a host only when it adds `AgentModelInfoMCPPackage::class` to its `Agent.Model` entry
  (or binds `Agent.Model` to it alone). Until then the skill keeps the host's old binding: where it holds only
  `AgentModelMCPPackage`, an account that may switch gets the skill without `getConversationModel` (its section "Which
  model answers" is gated on the tool and then tells the agent to say it does not know the model, never to guess), and
  an account that may not switch gets no `Agent.Model` at all (as in 0.33.1). A host without an `Agent.Model` entry is
  unchanged.
- **Fixed (web): the Slack connection screens are translated throughout.** The Log tab of `AgentConnectionSlackDetail`
  showed the raw operation (`SEND`, `VISIBILITY` …) and the server's English `outcomeText`; it now shows a translated
  label per operation and outcome (contexts `agent-connection-operation`, `agent-connection-outcome`; an unknown value
  reads "Other action" / "Other outcome"), the server's words only as the tooltip. The last error (Overview tab and
  the connection card) showed the provider's raw text; it now shows a translated summary per kind (context
  `agent-connection-last-error`), the text only as a detail (Overview) or tooltip (card). The callout of missing chat
  tables shows a translated sentence, the server's note as its tooltip. Server: the connection summary carries
  `lastErrorKind` (`AgentConnection::getLastErrorKind()`: GRANT_REVOKED, EXPIRED, MERGED, AUTHORIZATION, MISSING_SCOPE,
  RATE_LIMITED, ITEM_NOT_FOUND, PROVIDER_ERROR), derived from the status and the stored text; `lastErrorText` stays,
  no DDL. An older server without the field gets the generic summary. Hosts translating the admin add the new keys of
  `i18n-keys.json` (34 keys or key contexts).

## 0.33.1

- **Added (web): design-language roles, round 2.** Further optional custom properties for a host with a design
  language of its own; the package defines none of them, and unset every part keeps exactly the value of 0.33.0 (held
  by `src/styles/_design-language-roles.spec.ts`): `--agents-plan-running-row-fill` / `-edge` (the running step row of
  the work plan; the marks keep `--agents-plan-running`), `--agents-plan-running-row-fg` / `-radius` (its text colour
  and corner, only below `data-agents-design-language`), `--agents-chat-message-gap` (the rows of the message list and
  the lines of a turn's trace; set, the trace's own margin drops to 0 so every pair stands the same distance apart),
  `--agents-own-message-radius` (the own message of the agent chat, 20 px unset) and `--agents-control-blur` (a
  `backdrop-filter` value). With `data-agents-design-language` the level switch's track takes `--agents-control-fill`
  (after `--agents-view-modes-track`), `--agents-control-shadow` and `--agents-control-blur`; without it the track
  declares nothing new. The setup progress stepper is the host's own node (`progressStepperSlot`) and gets no roles.
  Additive CSS only, no API change. Table: web README › Stylesheet and theme, "Design-language roles".

## 0.33.0

- **Action (hosts with agent connections): the DDL of the colleague mode.** New columns on `AgentConnectionAddresses`
  (`watchCooldownMinutes`, `answersWithoutMention`, `agentSpaceId`) and `AgentConnectionThreads` (`scope`,
  `agentSpaceId`, `agentSpaceKey`, `lastAgentActivityAt`, `endedAt`, `openKey`, `messagesRead`, `answersPosted`,
  `filesTaken`, `corrections`), new table `AgentConnectionThreadMessages`. The code runs before them: until they
  exist the repositories of addresses and threads read and write only the columns of 0.32 (approval requests, the
  connections list and detail, the chat tools work as in 0.32), the inbound handling of a chat connection answers
  `chat schema not applied: …` and handles no event, and the chat conversations screens answer an empty list with
  `schemaMissingNote` (`AgentConnectionChatSchemaService`). Route `AgentConnectionThreadTurnMessage` to
  `agent_connections_inbound` (commented line in the messenger template). Slack app: scopes `files:read`,
  `files:write`, `users:read`, events `message.channels` and `message.groups`. Settings (optional):
  `adapters.SLACK.hourlyLimitLine`, `limits.chatTurnDebounceSeconds` (default 4), `limits.inboundRunsPerSenderPerHour`.
  Hooks (optional, default in brackets): `AgentConnectionInboundService::storeChatFileInDrive()` (no drive copy),
  `AgentConnectionInboundService::findAgentSpaceForInboundConversation()` (the space owning the bot, for a member),
  `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()` (nobody),
  `AgentTurnUntrustedReadsService::isUntrustedReadSignalSource()` (`CHAT_MESSAGE_READ`). Mount
  `AdminAgentConnectionChatConversationsTrait` beside `AdminAgentConnectionsTrait` for the conversations screens.
  Reference: tools skill › `slack-colleague-mode.md`.
- **Added (connections): the agent as a colleague in Slack channels.** Per channel a behaviour (when asked, watch with
  a cooldown, always), an audience (INTERNAL / EXTERNAL) and an optional explicit agent space (INTERNAL only, writer
  must be a member); one conversation per writer, messages of others read along silently, an addressed-classifier
  decision (`ArgusAgentChatAddressedDecision`) for messages without a mention, files into and out of the chat, a model
  switch with a continuation (`switchConversationModel`, skill `Agent.Model`), the conversations screen with metrics in
  the connection's time zone.
- **Security (connections):** a message read along since the owner's previous turn counts as an untrusted read
  (`AgentTurnUntrustedReadsService`): the write gate after an untrusted read holds, every outward step of such a turn
  waits for the owner's yes and no model-switch continuation is scheduled from it. A read-along text is screened like a
  tool result (site `toolResultInjection`) and replaced when flagged. A text answer into the conversation's own thread
  goes without a yes; files, posts elsewhere and delegated posts keep the approval. Files into a channel ask the
  application's `FileFlowPolicyService` (target `forStore('chat', INTERNAL|SHARED, '#channel')`) when the post is built
  and again before the upload. A Markdown link keeps its label in Slack only for a host path or a URL an owner message
  or a tool result showed. `showFiles` names the masked file name as link text, the path only in the target.
- **Changed (connections):** a change of a channel's space or audience, and its release taken back, ends the
  channel's running conversations (`AgentConnectionInboundService::endRunningThreadsOfChannel()`); an ended row is no
  longer the conversation's own thread. The conversation's own chat connection is looked up only for a chat turn
  (`AgentConnectionReach::$originChatConversationId`) and only for the CHAT capability. A failed lookup that only adds
  to a message (author name, permalink; `AgentConnectionsService::recordLookupFailure()`) no longer counts towards the
  pause of the connection: a message deleted right after it was written paused the bot.
  **Breaking for a host that overrides `AgentConnectionInboundService::findAgentSpaceForInboundConversation()` for
  channels:** the hook is now asked only for a direct message (in 0.32.1 also for a channel or thread conversation), so
  such a channel's conversations fall back to the writer's account rights. Give a channel its space with `agentSpaceId`
  on its address (`POST connections/{id}/addresses`; INTERNAL channels only, set by a member of the space, the writer a
  member). The posting use of a channel
  no longer depends on its behaviour; the behaviours of 0.32 (`ANSWER_MENTIONS`, `MAY_POST`) read as WATCH
  (`agentConnectionPostingUseFor()` in the web package is deprecated).
- **Fixed (connections), found in the review:** a delegated sub-task inherits the read-along taint of its root
  conversation (an unreadable root counts as tainted), so a sub-task can no longer post into the own thread without a
  yes after an untrusted read, and a call whose loop handed no messages reads its conversation (an unreadable one
  counts as tainted); a file the flow rule wants confirmed only at the upload is refused before any byte is sent (post
  it again for the owner's yes); a debounced turn re-checks that its row still runs and its writer is still a member of
  the row's space; the model's `{preCallMessage}` token never reaches a chat answer,
  and a status line that an answer follows in the same batch is not posted.

## 0.32.1

- **Added (web): design-language roles.** A host with a design language of its own restyles four package parts
  through optional custom properties: `--agents-selected` / `--agents-selected-fg` (the own message of the agent chat,
  the chosen `QuickReplies` pill, a selected `MultiChoice` tile, a widget's selected tab), `--agents-control-fill` /
  `-fill-hover` / `--agents-control-shadow` (the answer pills and option tiles on the chat), `--agents-control-edge`,
  `--agents-control-tint` / `-tint-hover` (buttons, fields and tab tracks inside a widget), `--agents-focus-ring` /
  `--agents-focus-outline`, and `--agents-card-radius` (top-level widget frames; the frame shadow stays
  `--agents-card-shadow`). The package defines none of them: unset, every part keeps exactly today's value (a spec
  compares each fallback). The pill's shadow, hover fill and focus ring and the tile's focus ring apply only below an
  ancestor with `data-agents-design-language` (opt-in): without it the pill and tile declare nothing new, so a host's
  own button or surface shadow keeps showing. Table: web README › Stylesheet and theme, "Design-language roles".
- **Fixed (web): every package widget has preview fixtures or a named exclusion.** A new spec
  (`src/preview/_widget-preview-fixture-coverage.spec.ts`) fails when a registered package widget has no
  `*.preview-fixtures.json` and no exclusion with its reason, when an exclusion names an unregistered widget or one that
  has fixtures, and when a fixture file names an unregistered widget. Excluded today: `AttachedFiles` (the owner's own
  uploads) and `ImageGallery` (pictures through the host's `FilePreviewSource`). `CalendarAgenda` already shipped its
  fixtures (`widgets/CalendarAgendaConversationWidget/calendar-agenda.preview-fixtures.json`, exported); a host
  catalog that lists widgets for image capture accounts for it on its own side (it is not `EMAIL_RENDERABLE`).

## 0.32.0

- **Action (hosts with generated types):** `AdminAgentConnectionGetResponseDto::$addresses` and `$accountLinks` are now null for accounts that may not manage the connection; a client generated strictly from the OpenAPI document guards both (a missing list reads as empty).

- **Added (connections): the Slack bot's channels and people for the admin screens.** New routes of
  `AdminAgentConnectionsTrait`: `GET connections/{id}/slack/channels` and `…/slack/users` (the bot's workspace merged
  with the releases and links; `AgentConnectionSlackWorkspaceService`, `SlackAgentConnectionAdapter::listWorkspaceChannels()`
  / `listWorkspaceUsers()`), `GET connections/{id}/addressChoices` (the host's rights, purposes and accounts of the
  forms), `POST connections/{id}/addresses/remove` (takes a release back, audited) and `POST connections/{id}/accountLinks/remove`
  (unlinks a chat user, audited). `GET /connections` carries `channelsOverviews`. Every route asks the access hook
  first and needs the system right. No entity or schema change: last activity is derived from threads and action
  targets.
- **Added (connections): host hooks of the channel and link forms.** `findAddressRightChoices()`,
  `findAddressPurposeChoices()` (default none) and `findAccountLinkChoices()` (default the signed-in account, the rule
  of `mayLinkChatUserToAccount()`), returning `AgentConnectionAddressChoices`.
- **Added (connections): workspace reads degrade instead of failing.** Without `channels:read` / `groups:read` /
  `users:read` Slack's `missing_scope` (`AgentConnectionMissingScopeException`) answers the stored rows with status
  MISSING_SCOPE and the scopes to add, not counted against the connection. A 429 or `ratelimited`
  (`AgentConnectionRateLimitedException`, its `Retry-After`) is counted once; until the wait ends no read asks Slack and
  the last read is served stale. Reads are cached for 5 minutes (kept a day); `refresh` asks again.
- **Added (connections): Slack workspace events.** `member_joined_channel`, `member_left_channel`, `channel_created`,
  `channel_rename`, `group_rename`, `channel_archive`, `group_archive` and their unarchive become inbounds of kind
  `WORKSPACE_CHANGE`: the bot joining or leaving a channel updates the cached read at once with its time
  (`botJoinedAt`), other members are ignored, the other changes drop the cached read, an archived released channel is
  marked `isArchived`. An application that wants them subscribes the Slack app to these bot events; without them the
  cache times apply.
- **Added (web `./admin`): the Slack bot's screens.** "Manage channels" opens `AgentConnectionSlackDetail` in place of
  the list (Overview, Channels, Linked accounts, Log; Pause / Resume): the released channels, the ones the bot is in,
  the `/invite @<bot>` hint, the release and edit drawer (behaviour, posting only with "Answers and posts", audience,
  the host's rights and purposes, a report preview, Remove release), the people with link and unlink. The tile and the
  row name the channels ("4 channels · #support gets reports"). New optional hooks of `AgentConnectionsApi`, panel
  props `slackChannels`, `selectedSlackConnectionId`, `slackTab` and their callbacks; texts in the context
  `agent-connection-slack`.
- **Fixed (connections): a Slack event whose `user` is an object** (`team_join`, `user_change`) no longer breaks the
  parse of the delivery; it stays IGNORED.
- **Changed (connections): channel names reach the model and consent cards escaped**
  (`UnsafeNameCharacters::escapeUnsafeNameCharacters()` in `findChatChannelNamesById()`); a clean name is unchanged.
- **Changed (web): `upsertAddress` and `linkAccount` refresh the list and the workspace reads too** (cache tag `SLACK`).
- **Changed (connections): a posting use only where the agent may post.** `upsertAddress()` stores NONE for every
  behaviour other than MAY_POST (`AgentConnectionAddress::setBehaviourAndPostingUse()`; normalised, not refused: an
  API call that sent a posting use with another behaviour now stores NONE). A stored row of READ_WHEN_ASKED counts as
  NONE (`getEffectivePostingUse()`, used by the approval channels and the list's overview); a row of ANSWER_MENTIONS,
  the default of older rows, keeps its stored use.
- **Added (connections): `AdminAgentConnectionsTrait::mayUnlinkChatUserFromAccount()`**, a host hook for
  `accountLinks/remove` (default true; false answers 403).
- **Fixed (connections): exposure of channel settings and account links in the connection detail.**
  `GET connections/{id}` returned every address (required right, purpose, audience) and every account link (chat user
  id → account id) to anyone who can read the connection, among them a space member who reaches a system connection
  only through a release (since the detail exists, before 0.32.0). Both are now filled only for an account that may
  manage the connection (`AdminAgentConnectionsTrait::mayManageConnection()`); `AdminAgentConnectionGetResponseDto`
  carries them as nullable (`addresses` was required). A client reads a missing list as empty.
- **Fixed (connections): the list's `channelsOverviews` only for the system right.** A space member who sees the bot
  through a release no longer receives its channel overview.
- **Added (installation): check `connectionsInbound` of `app:agent:check-installation`**
  (`AgentConnectionsInboundInstallationCheckService`). While an adapter that receives events is enabled (Slack), a
  missing transport `agent_connections_inbound`, a missing routing of `AgentConnectionInboundMessage` to it, or a worker
  list without its consumer is a BLOCKING finding (the command exits 1). Before, the check said "no finding" while every
  Slack mention was lost.
- **Docs (connections): the inbound transport is part of the installation.** README ("Connections that receive
  events"), the agent skill's `installation.md` and `transports-and-workers.md`, and the connections reference
  ("Inbound: the transport and its worker") name the transport `agent_connections_inbound`, its routing and a consumer;
  the messenger template and `examples/workers.yaml` carry them as a commented block.
- **Added (connections): dropped inbound events are logged.** Every event no worker gets (IGNORED by the adapter with
  its reason, `AgentConnectionInbound::$ignoredReason`; no system connection for its workspace, a foreign team) is one
  debug line of the application logger, and printed by `app:agent:connections:slack-socket-mode -v`: reason, event type
  (`AgentConnectionInbound::$providerEventType`), workspace id; never message text or user content
  (`AgentConnectionDroppedInbound`). A Slack payload of a type the adapter does not handle, or a button that is no
  approval, is now parsed as one IGNORED event instead of none.
- **Changed (connections): the `postChatMessage` card names the channel** ("Post into #support", "It reaches
  #support.") instead of its id: the released address's display name, else the Slack workspace's
  (`AgentConnectionSlackWorkspaceService::findChannelName()`: the cached channel read or `conversations.info`, cached,
  no call while a rate limit's wait runs), escaped with `UnsafeNameCharacters`; the id when none is known. The step's
  content hash is unchanged, but its consent lines hash covers the shown lines: a post card shown before the update and
  clicked after it does not run on that click but is shown anew with the name (as for a record that changed in the
  meantime). New `AgentConnectionOperation::$recipientLabels`.
- **Changed (connections): a direct message with the bot works in the space that owns the connection.**
  `AgentConnectionInboundService::findAgentSpaceForInboundConversation()` (a host hook) now answers, by default and for
  a direct message only, the space that owns the system connection (`AgentConnection::$agentSpaceId`) when the speaking
  account is a member of it (`AgentConnectionsService::isAccountMemberOfAgentSpace()`); before, every Slack
  conversation started at account level. A channel mention or reply stays at account level on purpose: the channel's
  readers are not the space's members, and a conversation in the space can bring space content (connections released
  to the space, recalled space conversations) into the channel. A host that overrides the hook for channels takes on
  that exposure (`isDirectMessageOfNewConversation()` tells a direct message). A connection the host owns, a
  non-member and a host without membership keep account level; a host that wants the old behaviour returns null.

## 0.31.2

- **Changed (Composer):** requires `mgamadeus/ddd` `^3.63.0` (for `UnsafeNameCharacters`).

- **Fixed (connected drives): names with control, text-direction or invisible characters on the owner's card.** A
  drive item, folder, drive or connection named `Invoice<U+202E>fdp.exe` showed raw (reading `Invoiceexe.pdf`) on the
  consent card, the approval request, the drive change preview and in refusals. Every such name is now written through
  Core's `UnsafeNameCharacters::escapeUnsafeNameCharacters()` (`<U+202E>`; the joiners U+200C / U+200D as well):
  `AgentConnectionOperationsService::buildFileTargetLine()`, `applyFileConsentLines()`, the consent action line, the
  approval summaries of the drive tools, `AgentConnectionDriveStepsService::buildStepPreview()` and the drive refusals.
  A line of clean names is byte-identical, so its consent hash does not change. A line naming a joiner (an emoji
  sequence, a Persian name) now reads `<U+200D>`: its lines hash changes, so a step on such a name stored before the update
  does not run on the owner's click but is shown anew (as for a record that changed in the meantime).
- **Fixed (connected drives): a new name with such a character is refused before any card.** `createFile`,
  `renameFile`, `createGoogleDocument` and every file step that creates a name (`STEP_RENAME`, `STEP_CREATE_FOLDER`,
  `STEP_UPLOAD`, `STEP_CREATE_DOCUMENT`, each part of `STEP_COPY_BATCH`) refuse it with the new
  `AgentConnectionUnsafeNameException` (an `AgentConnectionRefusedException`, `reasonCode` `NAME_UNSAFE_CHARACTERS`, the
  drive packages' code), also a name of joiners and blanks only:
  `AgentConnectionOperationsService::requireNewNamesWithoutUnsafeCharacters()` runs first in `runOutwardStep()`. Joiners
  inside a name pass; stored names stay usable.

## 0.31.1

- **Fixed (web): the first segment of each family in the chat's context bar had no colour.** In
  `AgentChatContextPanel` / `AgentChatContextDialog` the button reset of the bar's parts (`background: none`) came
  after the family colour at the same rank, so every part at the first step of its family drew uncoloured and large
  parts of the bar looked empty. The colour rule now keys on `[data-family]` and outranks the reset; every part,
  legend swatch and segment head takes its family colour. A spec resolves the compiled stylesheet's cascade.
- **Changed (web): the chat's threshold card matches the admin banner.** Beside the threshold it shows a state chip
  ("Under the threshold" / "Compaction due"), a fill bar of the context against the threshold (`role="meter"`, capped
  at 100 %), the context now with its share of the threshold, the compaction nodes and where the threshold comes
  from. The fill, its share text and the source texts are shared with `CompactionThresholdBanner`
  (`src/context-composition/compaction-threshold.ts`); the text key "%tokens% in use (%percent% %)" is gone, the
  others are the admin banner's keys.
- **Changed (web): the chat's legend chips show each part's share of the whole context** after its tokens
  (`≈ 9.4K · 35%`, in the owner's locale through `Intl.NumberFormat`; `<0.1%` for a share that rounds to zero), as
  the admin legend writes it (`formatProportionShare`, now in `src/context-composition/`); the bar's parts carry the
  share in their name and tooltip.

## 0.31.0

- **Added: the chat channels usable here, as name and id.** No tool showed the model the channels released for a
  chat connection, so it called `readChatThread` / `postChatMessage` with a channel's display name as `channelId`
  and was refused. `listConnections` now names them per connection with CHAT above OFF here
  (`AgentConnectionSummaryDto::$chatChannels`: `"Sales" = C-SALES (READ, SEND), C-OTHER (READ)`; SEND from
  SEND_WITH_APPROVAL up; `AgentConnectionsOverviewMCPPackage::CHAT_CHANNELS_NONE_RELEASED` when none is released):
  the set the chat tools check (the reach's CHANNEL boundary, else the connection's configured addresses), behind the
  same gates (a connection that is not connected, not reachable here or at CHAT OFF here lists none). Names are the
  display names of the connection's addresses (the connection settings), for every provider (FAKE, Slack). Null on
  the admin screens; the web types do not carry it.
- **Added: a released channel's name is resolved to its id.** In `readChatThread` and `postChatMessage` a `channelId`
  that is no released id but the display name of exactly one released channel (case-insensitive, trimmed, a leading
  `#` ignored) is used as that channel's id; the result's `note` says so. A name is matched among the released
  channels only and never reaches another one; an unknown or ambiguous name, like an unreleased id, is refused with
  the released channels as name and id, after the space and level gates (protected:
  `AgentConnectionsChatMCPPackage::resolveReleasedChannelId()`, `refuseChannelOutsideReleasedChannels()`,
  `AgentConnectionsBaseMCPPackage::findReleasedChatChannelIds()`, `findChatChannelNamesById()`). The refusal of an
  unreleased id now names the released channels too.
- **Changed: the agent says that it never sees a connection's credentials.** Asked for a connection's password,
  token or key, the agent refused without saying why or where they are set. The skill `Agent.Connections.Overview`
  now says: the agent never sees or handles passwords, tokens or keys of a connection; they are entered and changed
  only in the connection settings; it never asks for one and never repeats one written in the chat. Its description
  routes such a request to the skill. A host that overrides the skill file keeps the sentence.
- **Added (web): the context breakdown in the chat's look.** `AgentContextDialog` needs the admin UI's styles, so in a
  customer app the context ring's `onOpenContext` had nothing to open. `./chat` now ships `AgentChatContextDialog`
  ("What the model saw" over the page) and `AgentChatContextPanel` (its body, for the side pane's `renderContext`):
  the bar by tokens, the legend by part, the segment texts, "View whole context", the compaction threshold and, when
  the reads offer it, the sent payload, drawn with the `--agents-*` roles (`--agents-context-<family>` per segment
  family). They read through the conversation client the ring uses (`agentChatContextReadsOfClient`; the HTTP
  binding now carries the whole answer in `ConversationContextComposition.breakdown`, a binding without it gets the
  bar from the flat segments) or any `AgentContextReads` passed as `api` (the admin entry's
  `AgentInspectContextApi` is one). Same debug gate as the ring. `./chat` still loads no `@mgamadeus/ddd-admin-ui`
  (a spec walks its imports); the grouping, labels, families and payload text of the admin panels moved to
  `src/context-composition/`, shared by both (the admin entry exports the same names; `AgentContextCompositionEntry`
  and `AgentContextSegmentView` gain `positionInFamily`, the views also `family`). `AgentContextDialog` in `./admin`
  is unchanged. Wiring: `<AgentContextFillRing … onOpenContext={setContextMessageId} />` +
  `<AgentChatContextDialog conversationId={id} messageId={contextMessageId} onClose={() => setContextMessageId(null)}
  traceViewPolicy={policy} />`.
- **Added (web): host tabs and tab labels in the side pane.** `AgentSidePaneTabs` takes `extraTabs`
  (`AgentSidePaneHostTab`: `id`, `label`, `icon`, `count`, `position`), selectable like the built-in tabs (the
  component is generic over their ids; `agentSidePaneTabIdsOf()` gives the order on offer), and `labels`
  (`AgentSidePaneTabLabels`) to replace a built-in tab's label ("Tasks" instead of "Background");
  `agentSidePaneTabLabelOf()` answers it. `AgentSidePaneBody` draws a host tab with `renderTab(tabId)`.
- **Added (web): host tooltips and price format.** `AgentModelPicker` and `TraceViewModeMenu` take `renderTooltip`
  (`AgentChatPartTooltipRenderer`) instead of the native `title`; `AgentModelPicker` takes `formatPrice` (default
  `formatAgentModelListPrice`: the owner's locale, currency USD as the entries carry it).

## 0.30.1

- **Fixed: the space check comes first in the chat and connection tools.** `readChatThread` and `postChatMessage`
  checked the channel of the release before the space: in a conversation others read, the owner's connection "only
  for me" answered "The channel … is not released" instead of the audience refusal with the `ContinueInPersonalSpace`
  button. The calendar tools (calendar boundary), the contacts tools (contacts scope) and the drive and document tools
  (drive reach) had the same order. Where the acting account has no access to the connection here, these checks now
  run the connection gates first, with the operation the tool declares: usable, audience, level
  (`AgentConnectionsBaseMCPPackage::requireConnectionGatesBeforeBoundary()`, `findToolOperationDeclaration()`,
  `AgentConnectionOperationsService::requireConnectionUsableHere()`); the boundary refuses only when they pass.
- **Fixed: mail attachments of message ids with `-` (and any other character) get a file reference.** The reference
  `mail/<connectionId>-<messageId>-<part>` took only letters and digits in the message id, so an attachment of the
  FAKE fixture mail `fixture-mail-1` silently had no `fileReference`. The message id is now written with letters and
  digits as they are and every other byte as `_` and two upper-case hex digits (`mail/34-fixture_2Dmail_2D1-1`;
  `AgentConnectionMailAttachmentReference::encodeMessageId()`, `decodeMessageIdSegment()`,
  `MESSAGE_ID_SEGMENT_PATTERN`, `MAX_MESSAGE_ID_LENGTH`, `MAX_ID_LENGTH`). Gmail's ids (hexadecimal) and IMAP UIDs
  (decimal) need no escape: every reference stored or shown before keeps its form and still resolves. An attachment
  that still gets no reference (a part id of another form, ids too long) says why in
  `AgentConnectionMailAttachment::$fileReferenceUnavailableReason` (`FILE_REFERENCE_UNAVAILABLE_FORM`,
  `FILE_REFERENCE_UNAVAILABLE_TOO_LONG`, `AgentConnectionMailAttachmentReference::findReasonWithoutReference()`), and
  the platform note counts such attachments (`AgentConnectionsMailMCPPackage::ATTACHMENTS_WITHOUT_REFERENCE_NOTE`).
- **Fixed: a picture of a connected drive over the byte cap is refused before the download.**
  `AgentFilePicturesService::readDriveFilePictureContent()` checks the size the listing names against
  `maxViewedImageSourceBytes` before it calls the store's content reader, and the bytes again after the read, with one
  text (`PICTURE_SOURCE_TOO_LARGE`, `buildPictureSourceTooLargeText()`). Corrected with it: 0.30.0 said such a
  picture is "never kept"; it is kept out of the tiers of the tool picture store, but the store's reader may keep a
  copy of its own (ddd-clouddrive keeps the downloaded bytes in the connected drive's blob store through
  `readForAgent()`, as for `readDocument`).

## 0.30.0

- **Fixed: `viewImages` shows pictures of a connected drive.** A file of a drive store that is no file source (a
  connected drive's `external/<id>`) was refused with "the drive of this file hands no pictures to the agent". It is
  now read through the store's content reader, the reader of `readDocument`, with its checks (for a connected drive:
  the connection usable, the root released, FILES at READ or higher), within `maxViewedImageSourceBytes`; type, size,
  sha256 and pixel size are measured from the bytes, a picture over `maxViewedImageSourcePixels` is refused before
  the decode, the flow rule decides with the target MODEL (audience PERSONAL by default, hook
  `findAudienceOfDriveFile()`), the picture is rendered like every picture of the store (HEIC as JPEG, no metadata)
  and never kept in the tiers; a later model call shows it again only inside a tool call, read again through the
  store. New: `AgentFilePicturesService::readDriveFilePictureContent()`, `renderDriveFilePictureForModel()`,
  `buildNoPictureText()`.
- **Fixed: the route of a connected drive's pictures into slides or the sandbox is named.** A list or search with
  pictures of a connected drive names `viewImages` with their references and `copyFiles {"paths": […], "to":
  "inbox/<task>"}` into the own drive before a deck or a script uses them
  (`AgentFilesMCPPackage::buildConnectedPicturesHint()`, `buildCopyIntoOwnDriveExample()`); the skills Agent.Files and
  Agent.Connections.Files say the same.
- **Fixed: a call that names none of the tool's arguments is refused.** `listFiles {"parameters": {"path": …}}` listed
  the root of the own drive. The executor now refuses, for every tool, a call whose top-level arguments name no
  argument of the tool but others, with the arguments the tool takes
  (`MCPToolExecutorService::refuseCallWithOnlyUnknownArguments()`, `findArgumentNamesOfToolMethod()`,
  `CLIENT_META_ARGUMENT_PREFIX`). A known argument beside unknown ones, no arguments, a tool without arguments and
  `_…` meta names run as before.
- **Fixed: no ContinueInPersonalSpace or settings button for an unrelated connected drive.** A `findFiles` over every
  place wrote the owner's button for a restricted connected drive even when another connected drive served the
  search. While another connected drive is searchable in the call, the restricted one is still named but gets no
  button (`AgentConnectionOperation::$withholdsOwnerButtons`, `AgentDriveSkippedConnectionDrive::$isLeftOutBesideSearchedDrives`).
- **Changed: edit files of photo apps are named as such.** A list or search with `.xmp`, `.aae` and other sidecar
  files says how many pictures it holds ("Only 3 picture(s) here; 12 further file(s) .xmp are edit files of photo
  apps, not photos.", `AgentPictureFileKinds`), and `viewImages` refuses such a file as "an edit file of a photo app".

## 0.29.0

- **Added: the chat-window parts in `@mgamadeus/ddd-agents/chat`.** Four parts every host with an agent window built
  itself: the model picker (`AgentModelPicker`), the context fill of the composer (`useLatestContextFill`,
  `AgentContextFillRing`; the breakdown dialog `AgentContextDialog` and its body `AgentContextPanels` in `./admin`:
  compaction threshold, stacked bar, segment chips, "View whole context", sent payload), the side pane
  (`useAgentSidePaneContent`, `agentSidePaneTabsOf`, `agentSidePaneCountsOf`, `AgentSidePaneTabs`, `AgentSidePaneBody`:
  background, work plan, changes, context) with the window panel (`AgentWindowSidePanel`) and the compact trace view
  menu (`TraceViewModeMenu`), and the composer's attach button with drop and paste (`ComposerAttachButton`,
  `ComposerDropHint`, `useComposerFileDrop`, `useComposerFilePaste`, `dropCarriesFolder`). Gates and host points:
  the debug parts follow `canSeeAgentDebugParts` (default `canSeeAgentDebugPartsOfPolicy(traceViewPolicy)`: the DEBUG
  level allowed; `resolveCanSeeAgentDebugParts()`); the picker shows nothing without a list or with an empty one,
  `isPickAllowed` locks it; the attach button takes host menu entries (`items`: `ComposerAttachMenuItem` beside the
  package's "Upload from device") and an `onClick` override; every icon is a prop; the texts are new keys in
  `src/i18n-keys.json`. Existing exports are unchanged.
- **Added: the model change of a shown conversation.** `AgentConversationModelChangeTrait` (`POST …/{id}/model`,
  `AIConversationModelChangePostRequestDto` / `…ResponseDto`; it brings `AgentSelectableModelsTrait`): its access hook
  `throwForbiddenUnlessConversationModelChangeAllowed()` refuses by default, a model off the picker list answers 400,
  the pick is stored in `aiModelNameOverride`. The web client offers `changeConversationModel` with
  `hasModelChangeRoute: true` (`ConversationModelChange`, `WireConversationModelChangeResponse`); a conversation read
  carries `modelName`; `SelectableModel` takes the application fields `isAgentDefault`, the list prices
  (`inputCostPer1MUsd`, `outputCostPer1MUsd`, `cachedInputCostPer1MUsd`, `cacheWriteCostPer1MUsd`, the long-context
  tier) and `costRelativeToAgentDefault`; the in-memory client takes `changesConversationModel`.
- **Host step (optional):** bind the parts in place of the host's own copies (skill `ddd-module-agents-widgets-specialist`,
  references/chat-window-parts.md). For the model change of a shown conversation mount
  `AgentConversationModelChangeTrait`, override `throwForbiddenUnlessConversationModelChangeAllowed()` for the accounts
  that may pick, and create the HTTP client with `hasModelChangeRoute: true`; a host that already declares
  `POST /{id}/model` in its controller keeps its method (it wins over the trait's). The prices of the picker come from
  the host's same-path subclass of the picker entry. The host's text export imports the new keys.

## 0.28.1

- **Fixed: evaluation runs written before the `evalRun` column counted as real runs.** Since 0.12.0 the eval
  exclusion (`DBAIConversations::buildNotAnEvalRunPredicate()`) read only the column `evalRun`, which was added as
  false: an eval conversation from before carried only `runSettings.evalRun` and showed in the control panel, the
  purposed-runs list, the inspect list and the decision statistics, and the owed-turn recovery could resume it,
  unless the host had run `app:agent:backfill-conversation-environment`. The predicate now leaves a row out when
  either the column or the JSON mark says eval run, on MariaDB and PostgreSQL; the index still enters through the
  column. Nothing to do for a host; the backfill stays useful (it makes the column alone decide).
- **Fixed: two steps for the same target on one card both ran.** Since 0.28.0 a step of a bundle was never
  superseded, so two calls of one turn for the same file (two moves with a different destination) sat on one card with
  the same target line, and the click ran both in order. Inside a list a newer step for the same tool and target now
  replaces the OPEN one: SUPERSEDED with `AgentStepConfirmationsService::REPLACED_IN_BUNDLE_TEXT`, out of the list
  (`isReplacedInBundle()`), so the card and `bundleHash` show only the newer step and a click with the hash read before
  answers 409. A replaced head hands the list to the new step (new card, same expiry, open members move); its old card
  answers 409. The target key is compared by the database again (under the column's collation), for unbundled steps
  too: 0.28.0 compared it in PHP, so two keys differing only in case or accents no longer superseded each other.
  `findStepsOfBundle()` reads the list without a lower id bound (a moved member has a lower id than its new head).
- **Tests.** The database fixtures of the control panel, purposed-runs and decision-statistics tests set the `evalRun`
  column as a repository write does (they set only the JSON mark, so seven tests failed on both engines); a new test
  keeps a legacy row with only the JSON mark out.

## 0.28.0

- **Added (breaking for own clients): several gated steps of one turn on one card.** With click-to-confirm
  (`AI.ownerConsent.stepConfirmation.byButtonInChat`) every gated call stored one step and wrote one
  `OwnerStepConfirmation` card: ten folder writes of one turn were ten cards. A consent request may now carry a
  bundle key (`OwnerConsentRequest::$bundleKey`, `withBundleKey()`, `buildDriveWriteBundleKey()`; null = no bundling,
  the default): a later gated step of the same turn (the owner message that started it) with the same key joins the
  open step of that key (the head) as a member (`AgentStepConfirmation::$bundleStepConfirmationId`, `$bundleKey`),
  writes no card of its own, and the tool answers "NOT DONE YET … added to step #N (k steps, waiting for the owner)"
  (`OwnerConsentVerdict::awaitingOwnerClickInBundle()`). At most `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_BUNDLE`
  (25) steps per card; one more or a new turn starts a new card; a member expires with its head, so the reaper ends
  the bundle as a whole.
  - The owner's view: the three step routes also answer `bundleSteps` (the list the click runs, head first, each with
    its two lines and, once run, its own status and result) and `bundleHash` (`AgentStepConfirmation::computeBundleHash()`);
    an unbundled step is a list of itself (`AgentStepConfirmationsService::findStepsOfBundle()`).
  - Run: `POST …/execute` takes `bundleHash`; 409 when the list changed since the owner read it, and — fail-closed —
    409 when a list of several steps is run without it (a client that shows one step only would run steps the owner
    never saw); a list of one runs without it as before; 400 for a member clicked on its own. One all-or-nothing claim
    moves every step OPEN → RUNNING (`claimAllOpenSteps()`, rolled back unless all moved); each step then runs through
    `runStoredStep()` with its own outcome, record changes and worked records; a failing step does not stop the others;
    one signal lists every outcome. A step that joined after the owner's read never runs with that click (SUPERSEDED).
    Discard of the head discards the list with one signal. A step of a bundle is no longer SUPERSEDED by a newer call
    for the same target.
  - Keys the package sets: `copyFiles` (`drive-write|<store>|<space key>`, `AgentDriveMount::buildWriteBundleKey()`)
    and the file writes of a connected drive (`drive-write|connection:<id>|<drive>`). ddd-clouddrive sets the key on
    its own write tools in a later release.
  - Not bundled: the decision model's path and the phone line (one yes per step), transient conversations.
  - The evaluation runner's click (`[[ownerStep:run]]`) sends the list's hash.
  - Web: the `OwnerStepConfirmation` widget draws a list of several steps ("%count% steps, run together with one
    click", "Run all") and re-reads it on 409 ("The list changed meanwhile. Review it again before you run it.");
    `executeStepConfirmation(…, contentHash, bundleHash?)`; `ConversationStepConfirmation` gains
    `bundleStepConfirmationId`, `bundleKey`, `bundleSteps`, `bundleHash`.
  - Storage: no new column. The bundle is kept under the key `stepBundle` of the existing `targetText` JSON column
    (`DBAgentStepConfirmation::TARGET_TEXT_STEP_BUNDLE_KEY`), like the step preview, so the code works with every
    schema and a row written before reads and runs as a single step.

  **Host steps:**
  - Schema: none. `app:entity:show-sql` / the schema diff show no change for `AgentStepConfirmations` (the bundle
    lives in the `targetText` JSON column, not in a column `bundleStepConfirmationId`).
  - Web: rebuild the frontend with the new `@mgamadeus/ddd-agents`; the i18n export gains three keys (above).
  - A host's own consent widget, own conversation-client binding or own evaluation click must read `bundleSteps` and
    send `bundleHash` with the run — otherwise every list of several steps answers 409 "update the client". A
    same-path subclass of `AgentStepConfirmationsService` that overrides `execute()` adds the parameter
    `?string $bundleHash = null`.
  - Regenerate the agent surface snapshot (`AgentSurfaceSnapshotTestCase`): a gated tool now answers "added to step
    #N …" for a joined step and the step routes answer more fields. A consent-tool test that scans only the host's own
    tools does not see this change.
  - A drive store module that wants one card per turn sets `$targetMount->buildWriteBundleKey()` on the consent
    requests of its write tools.
  - No agent skill file changed: a host with its own copy of a package agent skill takes over no lines.

## 0.27.3

- **Tests: `AgentDriveOutwardWriteConsentTest` passes on Core 3.60+.** It wrote `AI.drives.outwardWritesNeedConsent`
  into `Config::$configTree`, which `Config::getSetting()` of Core 3.60+ never reads (it reads the application and
  package tiers), so the cases with the setting false failed on Core 3.62. The test now writes `AI/drives.php` into a
  temporary application config root (`tests/Support/TemporaryApplicationConfigDirectory.php`) and puts the config back
  after; it passes on Core 3.59 and 3.62. Test-only: no code, setting or skill changes. Host step: none.
- **Tests: `AgentConnectionLockCacheTest` passes on Core 3.61+.** Its APCu probe with `apc.enable_cli=0` expected
  `Apc::acquireLock()` to answer null; from Core 3.61 it throws `CacheCapabilityUnavailableException` (a
  `RuntimeException`) and the probe process died. The probe now records a refused lock either way and the test accepts
  both. Test-only. Host step: none.

## 0.27.2

- **Added: writes into a space partners see can run without a card per step.** A `READ_WRITE` drive mount of an
  outward-visible space (`AgentDriveMount::$isOutwardVisible`, e.g. a shared space of ddd-clouddrive) was always
  written with the owner's consent. The new setting `AI.drives.outwardWritesNeedConsent` (`config/app/AI/drives.php`,
  read per key as a setting; default `true` = unchanged) switches that off: such a mount stays `READ_WRITE`. The mount
  still says who sees the space (state line `mount drivespaces/<name> · <audience> · rw`), so the agent knows and tells
  the owner. The protected hook `AgentDriveStoresService::isOutwardWriteConsentRequired(AgentDriveMount,
  AgentToolCallProvenance)` decides per mount or space (default: the setting); the registry stores the answer on the
  mount (`AgentDriveMount::$isOutwardWriteConsentRequired`, null = not decided = consent as before), and every write
  tool that reads `getEffectiveWriteMode()` follows it — `copyFiles` here and the drive tools of a store module.
  Unaffected: an explicit `WRITE_WITH_CONSENT` mode, read-only mounts, connected drives (their levels and gate).
  For ddd-clouddrive's shared spaces the setting takes effect from ddd-clouddrive 0.15.5 on: up to 0.15.4 its store
  hands them out as an explicit `WRITE_WITH_CONSENT` mount, which the setting leaves as it is.
  **Host step (optional):** an application whose agent should write into partner-visible spaces without a card sets
  `'outwardWritesNeedConsent' => false` in its `config/app/AI/drives.php`, or overrides the hook in a same-path
  subclass of `AgentDriveStoresService`. No agent skill file changed: a host with its own copy of a package skill takes
  over no lines.
- **Added: the consequence line of a drive write as a text key.** `AgentDriveMount::buildWriteConsentConsequenceLine()`
  gives the line `people of that space (<audience>) see the change` as an `OwnerConsentLine` over the new templates
  `OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE` / `DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE`,
  listed in `i18n/server-messages.json`; the English line is unchanged, so steps stored before still run. A drive
  module's write tools pass it instead of their fixed English line (ddd-clouddrive adopts it in its next release); the
  owner's screen then shows it in the owner's language. **Host step:** an application's text export picks up the two
  new server messages (`ddd-server-messages collect`); translate them.

## 0.27.1

- **Fixed: a mail attachment keeps a real name.** A part Gmail calls `attachment` (no name of its own) was copied
  into a drive as `attachment`, without an extension. The file source `mail` now names every attachment for every
  sink (`AgentConnectionMailAttachmentFileName`): the part's `Content-Disposition` `filename` (RFC 2231 decoded), else
  the `Content-Type` `name` (RFC 2047 decoded), else the provider's name, with generic names (`attachment`, `noname`,
  `unknown`, `untitled`, any extension) counted as missing — Gmail from the part's headers, IMAP from the
  BODYSTRUCTURE parameters, FAKE from the new optional fixture keys `contentDispositionHeader` / `contentTypeHeader`
  (`AgentConnectionMimeHeaderParameters`). Without a usable name the mail's subject is the name, else
  `attachment-<part>`. The extension of the MEASURED type is appended when the name has none or one that does not
  fit (`rechnung` → `rechnung.pdf`, `photo.pdf` with PNG bytes → `photo.pdf.png`); an unknown type leaves the name.
  Names are cleaned (no path, no control or bidi characters, no leading dots, capped with the extension kept). The
  listing of `readMailThread` / `searchMail` shows the better declared name too. No host step: an application's own
  `MailAgentConnectionAdapter` keeps working with the name it lists (the subject fallback and the extension apply to
  it); it may call `AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders()` to read the part's
  headers the same way.

## 0.27.0

- **Breaking (host step): mail adapters read one attachment.** `MailAgentConnectionAdapter` has the new method
  `readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent`
  (Gmail `users.messages.attachments.get`, IMAP `BODY.PEEK[<part>]`, FAKE fixture keys `content` / `contentBase64`).
  **Host step:** an application's own class implementing `MailAgentConnectionAdapter` implements it: look the part up
  again in the mail by the listed part id, refuse over the cap with
  `AgentConnectionMailAttachmentTooLargeException` (text from `AgentConnectionMailAttachmentContent::buildTooLargeText()`)
  before the fetch when the size is known and after it, return null for a missing mail or part and for an id the
  provider calls unknown or malformed (Gmail 404 or 400: `GoogleAgentConnectionAdapter::GMAIL_UNKNOWN_ID_STATUSES`).
  Without the method the class no longer loads.
- **Added: mail attachments are files (`mail/<id>`).** The package's file source `mail`
  (`AgentConnectionMailAttachmentFileSourceService`, Core port `FileSource`) addresses an attachment as
  `mail/<connectionId>-<messageId>-<part>` (`AgentConnectionMailAttachmentReference`; short, re-resolved in the mail,
  ids checked strictly before any lookup). `readMailThread` and `searchMail` print `fileReference` per attachment
  (`AgentConnectionMailAttachment::$fileReference`), so `copyFiles` saves an attachment into a drive folder and
  `readDocument(s)` / `viewImages` read it, through `FileSourcesService`, a drive's import and the flow rule, with no
  code of their own. Every read is a mail read of the connection gate (`runRead()`: usable, audience, level READ or
  higher, labels; audited under the calling tool); facts are measured from the bytes; the cap
  `AI.agentConnections.mailAttachmentMaxBytes` (new, default 25 MiB, `AgentConnectionsConfiguration::getMailAttachmentMaxBytes()`)
  holds before the bytes are fetched (IMAP allows the transfer encoding's overhead: base64 about 1.37 times,
  quoted-printable up to 3 times, `ImapSmtpAgentConnectionAdapter::findMaximumEncodedBytes()`). An unknown mail and a
  missing part both answer "not found". Audience: INTERNAL for a mailbox shared with a space for MAIL, else PERSONAL
  (also when the connection is shared only for its calendar or drive). Core's default flow rule copies it into the own drive; a host whose rule adopts the audience rule
  refuses every store copy of a PERSONAL file and adds the one-method branch for its own container shown in the
  reference (tools skill, file-sources-in-the-drive-tools.md). An application with its own file source named `mail`
  renames it. Agent skill `Agent.Connections.Mail`: how to save an attachment (new "Attachments" line). **Host step:**
  a host with its own copy of the agent skill `Agent.Connections.Mail` (`Mail.md`) takes over that line.
- **Added: the running tool call for ports without call context.** `AgentToolCallScopeService` (`enterToolCall()`,
  `leaveToolCall()`, `findRunningToolCallProvenance()`, `rememberForToolCall()`, `findRememberedForToolCall()`): the
  executor enters the call around every tool body, so a file source reads it; what a reader keeps ends with the call.
- **Changed: the tool-result screen asks about mail as correspondence.** `MCPToolReturnsUntrustedContent` takes
  `contentKind` (`CONTENT_KIND_WEB_TEXT` default, `CONTENT_KIND_CORRESPONDENCE`; `findContentKindOfToolName()`);
  `ArgusAgentToolResultInjectionDecision::$contentKind` picks the wording (`buildQuestions($contentKind)`,
  `buildCorrespondenceQuestions()`). `searchMail`, `readMailThread` and the calendar event tools declare
  correspondence: calls to action addressed to the human recipient (forward, pay, upload, click, reply) no longer
  count as an injection; text addressed to an AI, assistant or agent still does, and so does any claim that the
  owner, the recipient, the system or an administrator approved or ordered an action FOR the assistant (also as a
  statement). An ordinary invoice mail was
  removed 3 of 3 times before. Threshold and chunking unchanged. Host step: a host tool that returns mail may declare
  `contentKind: MCPToolReturnsUntrustedContent::CONTENT_KIND_CORRESPONDENCE`.
- **Fixed: failures on our side no longer pause a connection; an ended grant outside the gate gets its status.** One
  rule for every caller, the gate and the trigger poll, thread reply and approval post outside it
  (`AgentConnectionsService::recordProviderCallFailure()`, returning a `FAILURE_OUTCOME_*` constant; by type along the
  chain, never by message): a refused grant renewal marks the connection GRANT_REVOKED, an ended access EXPIRED (before,
  outside the gate both only counted, so a trigger of a revoked grant polled until the pause); a failure on our side
  is logged to the issues log and changes nothing (`isInternalProviderCallFailure()`, the classes of
  `INTERNAL_FAILURE_CLASSES`: `AgentConnectionInternalFailureException` — the token refresh lock held by another call,
  and `AgentConnectionResponseTooLargeException`, the IMAP client's answer cap —, the new
  `AgentConnectionCredentialsUnavailableException` for missing or undecryptable stored credentials,
  `AgentConnectionMailAttachmentTooLargeException`, our flow's refusals `AgentConnectionChoiceRequiredException`,
  `AgentConnectionApprovalPendingException`, `AgentConnectionConsentRequiredException`,
  `EvalOutboundRecipientBlockedException`, Core's `CacheCapabilityUnavailableException`, `Error`, `LogicException`);
  everything else counts toward `consecutiveErrorCount` and the auto-pause as before: error answers, rate limits,
  failed refreshes, the provider's refusals (a refused IMAP or SMTP login, a mail host that does not resolve) and the
  network layer (connect refused or timed out, DNS, TLS, a closed socket, a read timeout), so a changed password, a
  wrong host or a dead server still pauses and stops the polls. `recordProviderError()` still counts
  unconditionally. A connection paused by its provider's errors (`isPausedAfterProviderErrors()`) is refused with its
  own text (`AgentConnectionOperationsService::buildPausedAfterProviderErrorsText()`: paused after repeated provider
  errors, the last error, resume in the connection settings) and the ConnectionStatus widget with reason `ERROR`. The
  stored `lastErrorText` of a tool call now starts with the tool's name. Host step (optional): an application adapter
  throws `AgentConnectionInternalFailureException` for a failure of its own around the provider call.
- **Changed: guidance of the mail and agenda reads moved into the platform note.** `AgentConnectionResultMcpResponseDto`
  implements `MCPToolResponsePlatformNoteProvider` (`addPlatformNoteLine()`): `MAIL_MESSAGES_SHOWN`, `MAIL_THREAD_SHOWN`,
  the new `MAIL_ATTACHMENT_REFERENCES_NOTE` and `AGENDA_SHOWN` are no longer in the result's `note`, so the injection
  screen does not read our own instructions to the model as an attack. A host test that read these from `note` reads
  `buildPlatformNoteForModel()`.

## 0.26.7

- **Fixed (agent skill):** `Agent.Connections.Mail` no longer says "outside production only test addresses receive mail" or names a stage list. It points to the connection's `recipients` in `listConnections` (0.26.6), so the model stops claiming a limit a FAKE connection does not have. A host with its own copy of `Mail.md` takes over the changed lines.
- **Fixed (tool description):** `sendMail` (and the mail package docblock) no longer says "outside production only test addresses receive mail"; it points to the connection's `recipients` in `listConnections`. A host that pins its tool surface sees the description change.
- **Changed (public repository):** example names and addresses in a skill, two tests and two web specs are neutral examples.

## 0.26.6

- **Changed: `listConnections` names whom a send reaches per connection, not in one collective note.** The stage note
  (`stageRecipientNote`: "only a, b receive what is sent … a FAKE connection takes any address") was misread in
  evaluations as a rule of every connection, so the agent refused addresses a FAKE connection accepts. Each
  connection now carries `recipients` (`AgentConnectionSummaryDto::$recipients`): "any address" (a FAKE connection;
  production outside eval context), or "only …" (outside production the stage allow-list; in eval context the test
  inboxes, "any address at <domain>" per test domain), with a clause per channel that has its own rule (`posts: only
  <internal channels>`, `text messages: only …`, `shares: none` in an eval run). It is built by
  `AgentConnectionOperationsService::describeRecipientsOfConnection()` from the same checks the send runs
  (`requireStageGuard()`, `requireEvalOutboundGuard()`; new `EvalOutboundRecipientsService::findAllowedTestEmailTargets()`
  and `findAllowedTestPhoneNumbers()`), so the line and the enforcement cannot differ. The refusals of those guards
  name the connection (`STAGE_RECIPIENT_REFUSED`, `EVAL_RECIPIENT_REFUSED`, the harness and chat-channel refusals)
  and say that a FAKE connection takes any address. The platform note `STAGE_RECIPIENTS_GUIDANCE_LINE` now follows a
  connection whose `recipients` is not "any address". Removed: `AgentConnectionsListMcpResponseDto::$stageRecipientNote`
  — a host or test that set or read it reads `recipients` of each connection instead; the admin screens' connection
  DTOs leave `recipients` null. Agent skill `Agent.Connections.Overview` updated. Host step: none.
- **Docs: send limits of FAKE connections in evaluations.** The default `AI.agentConnections.limits` (20 sends per
  hour) fill up within a few eval runs; a host sets `AgentConnection::$sendsPerHourLimit`, `$sendsPerDayLimit` and
  `$sendsPerRecipientPerDayLimit` on the FAKE connections of its eval world set-up (observability skill,
  evaluation-fixtures.md, "Send limits of FAKE connections").

## 0.26.5

- **Fixed: the evaluation's owner click reaches every widget bound to a stored step, the proposals included.** A
  `[[ownerStep:run]]` / `[[ownerStep:discard]]` entry (and the simulated owner's transcript of a judged run) read only
  `OwnerStepConfirmation` widgets, so a step shown as `MailDraftPreview`, `ContactChangeProposal` or
  `CalendarEventProposal` (the proposals of 0.26.0) failed with "the agent showed no step to click". The new interface
  `OwnerStepBoundConversationWidget` (`findOwnerStepConfirmationId()`, `findOwnerStepContentHash()`) is implemented
  by `OwnerStepConfirmationConversationWidget` and `StepProposalConversationWidget`; `AgentEvalShownOwnerSteps` and
  `AgentEvalJudgedRunService::buildTextOfOwnerStepWidgetShownToOwner()` read each block through its class
  (`AgentEvalShownOwnerStep::fromWidgetBlock()`, new field `widgetType`), with no list of type names. The click is
  the buttons' call as before (`AgentStepConfirmationsService::execute()` with the hash the widget was written for,
  `discard()`). Not clickable, as in the chat: a proposal bound to an approval request, a `MailDraftPreview` other
  than DRAFT, and the one send button of an unbound DRAFT preview (it posts its label as the owner's message: a case
  types that confirmation). Host step: none; a host's own step widget implements the interface to be clickable in
  its cases.
- **Changed: `updateContact` without an etag binds the change to the read it makes.** The tool reads the contact
  first anyway; when the model passes no `etag`, the step takes the etag of that read
  (`AgentConnectionsContactsMCPPackage::resolveEtagOfContactUpdate()`), so the step's content hash and the provider's
  `If-Match` carry the state the owner approves, and a change made after it still refuses the step. The parameter
  `etag` is optional now (`AgentConnectionContactUpdateRequestDto::$etag`, `?string`). A passed etag that is not the
  current one is refused before a step is stored (`CONTACT_CHANGED_SINCE_READ`); a contact whose read carries no
  etag names `getContact` (`CONTACT_ETAG_MISSING`). `updateCalendarEvent` already reads the event and binds to its
  etag (no parameter). Host step: none.

## 0.26.4

- **Changed: connection write flows are testable in evaluations; real accounts are blocked at the outward call.**
  The eval tool block refused every connection write tool (`sendMail`, `createContact`, `createCalendarEvent`, the
  drive and document writes …) by its name before the tool ran, so a case without `allowExternalWrites` never reached
  the owner's confirmation step, on a FAKE connection as on a real one. A connection tool (every tool with
  `#[AgentConnectionToolOperation]`) is no longer blocked by name for the external-write list
  (`AgentEvalCase::resolveBlockedToolNames()`, second argument); the connection gate refuses the write itself:
  `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, first in `executeStep()` (the one place a
  step reaches an adapter: after the owner's yes, a stored step's click, a rule-covered `SEND_BY_RULE` step, a step an
  approved order covers, a person's approval of an eval run's request) and in `runRead()` before a draft is saved. In
  an eval run a step through a REAL provider is refused there (`EVAL_EXTERNAL_WRITE_REFUSED`, audited as refused by
  the guard, the adapter never called) unless the case names the tool in `allowExternalWrites`; the flow before it —
  the step stored, the widget shown — runs as in any run. A FAKE connection (provider `FAKE` and the
  `FakeAgentConnectionAdapter`; production never resolves it) writes. The case's `allowExternalWrites` rides on the run
  settings (`RunSettings::$evalAllowedExternalWriteToolNames`, `allowsEvalExternalWriteOfTool()`, the new optional
  argument of `setEvalToolBlock()` and `AgentEvalArms::buildEvalRunSettings()`,
  `AgentEvalRunOptions::$allowedExternalWriteToolNames`); an approved request carries its conversation
  (`AgentConnectionOperation::$originConversationId`). Stricter than before: an eval run that never applied a case
  block (an eval schedule, a selection or recall run) and a draft on a real mailbox are now refused too. Unchanged:
  a connection tool named in the case's own `blockedTools` stays blocked by name; the read-only switch blocks every
  write by name; a harness call, the outbound recipient guard and the non-production stage allow-list still refuse
  a real-connection send to an outside recipient before the owner's step. Outside eval runs nothing changes. Host
  step: none; write cases run on FAKE connections, a case that must write a real account names the tool in
  `allowExternalWrites` (`draftMail` by its own name). Check two things in existing cases: a
  `blockedToolSimulatedErrors` entry of a connection tool answers only when the tool is also in the case's
  `blockedTools` (it was blocked by name before); and a host connection tool (with `#[AgentConnectionToolOperation]`)
  that calls an adapter's write method directly instead of `runOutwardStep()` is no longer blocked by name — route it
  through the gate or list it in `blockedTools`.
- **Fixed: an unattended eval run leaves no approval request a person could approve onto a real account.** A
  `scheduledRun` case runs on a transient conversation (no id), so a real-connection write opened an approval request
  without a conversation; a person's later approval found no eval run and wrote the real account. Now
  `openApprovalRequestAndWait()` runs the eval check first: in an eval run (or eval scope), on a real connection, with
  the tool not allowed, the step is refused before any request row is stored (one audit row). A request opened in an
  eval run carries the eval marker in its stored arguments (`AgentConnectionStepArguments::$evalRunAllowsExternalWrite`,
  hashed with the content; left out when null, so the stored form and hash of every other step are unchanged), and the
  outward call refuses a request marked `false` without reading its conversation. A step whose conversation or root id
  cannot be read is refused (`EVAL_CHECK_CONVERSATION_UNREADABLE`) instead of passing the eval check. A refusal at the
  outward call writes one audit row (it wrote two). No column; outside evals an approval of a run with a readable
  conversation is unchanged. Host step: none.

## 0.26.3

- **Fixed: a host's "not for" tail reaches the connection contacts.** The catalog lists only the root
  `Agent.Connections.Overview`; `Agent.Connections.Contacts` is its sub-skill and shows in the root's block once the
  root is loaded. A host skill whose not-for tail named Contacts alone pointed to a name the model does not see, and
  the tail was not followed. The recipe now names the sub-skill with its root, "→ Agent.Connections.Contacts (under
  Agent.Connections.Overview)", and a miss loads both in one `load_skills` call (skills-and-purposes skill,
  writing-good-agent-skills, "Host person skills beside the connection contacts"; the 0.26.2 entry is corrected: the
  root is `Agent.Connections.Overview`, not `Agent.Connections`). Host step: a host that added the 0.26.2 tail
  rewrites it to that form.
- **Fixed: one person in two connections is opened, not put to the owner as a choice.** Hits of `findContacts` that
  share an e-mail (`sameEmailAs`) read as a hint while the skill said "several candidates: ask which one", so the
  agent asked which of the two entries was meant. Hits that share an address AND whose display names agree after
  folding (case, accents, whitespace; a missing name never agrees) now carry `AgentConnectionContact::$samePersonAs`
  and are one person: a search over every connection lists the space's main or default connection first, the
  result's note carries `AgentConnectionsContactsMCPPackage::SAME_PERSON_NOTE` (use the first, name another only
  where its fields differ, never ask). Hits that share only the address (two people on `info@…`) keep the 0.26.2
  behaviour: `sameEmailAs` as a hint, separate people, and the note carries `SHARED_EMAIL_NOTE` (ask which one).
  `CONTACTS_LIST_SHOWN` and the `ContactsList` widget's `WHEN_TO_USE` say the same, and so does the Contacts skill
  ("One person in several connections"). Nothing is merged unless the owner asks for that merge. Host step: a host with its own copy of `Agent/Connections/Contacts.md` takes over the "Never guess a
  recipient" and "One person in several connections" passages.
- **Fixed: the fake address book counts the members of a label.** `listContactGroups` of the FAKE adapter reported a
  label ("Customers") with 0 members although fixture contacts carried it: the count was read only from the fixture's
  group entry. It now counts the fixture contacts of My Contacts with that label, as the provider's `memberCount`
  does; a larger `memberCount` the fixture sets stays.
- **Fixed: every fake mail has a date.** A fixture mail without `sentAt` reached the agent without a date (a real
  mail always has one, from its Date header), and the date filters kept it. The fake mailbox now dates such a mail
  (and one whose `sentAt` it cannot read) before the run's clock cut to the full hour, one hour apart in fixture order,
  the last one newest (`findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS`), counted back from the
  fixture's own mail count (`FakeAgentConnectionAdapter::findFixtureMailCount()`), so a mail the fake adapter sends
  moves none of them; search and thread read give the same date, and a sent mail is dated at the clock. Host step: an evaluation case whose expected
  hits of `newer_than:` / `after:` relied on undated mails being kept is checked once.
- **Fixed: `findFiles` names a connected drive it leaves out, with the reason and the owner's button.** In a
  conversation others read, a connected drive set "Only for me" (or with FILES at OFF in the space) was left out of a
  search silently: no reason, no button, only a platform-note line when nothing at all was found. A `findFiles` over
  every place now runs each such connection into the gates of a connection read
  (`AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()`): the audience gate (its owner sees
  `ContinueInPersonalSpace`; a shared chat thread shows no button) or the level gate (its owner sees
  `ExtendConnectionPermission`); anyone else gets the reason only. The result's note carries one line per drive
  (`Not searched here: the connected drive "<name>" (<reason>).`), the gate's text goes into the platform note
  (`AgentDriveSkippedConnectionDrives`), and nothing of the drive is read. Only where a resolver serves connected
  drives (`AgentDriveStoresService::servesConnectedDrives()`); a search with `in` naming one place names none.
  `findFiles` stays `MCPToolParallelSafe`: a parallel call (a fork-join child,
  `AgentToolCallProvenance::$isInParallelToolCallChild`) writes no conversation row, so it shows no button; the drive
  is named with its reason and "ask again on its own to get the button" where a call on its own would show it (the
  writer's checks run without writing: `AgentConnectionOperationsService::wouldWriteWidgetOncePerOwnerMessage()`,
  `AIConversationMessagesService::findToolRowDeliveryWithoutRow()`; not when the button is already shown for this
  owner message, nor in a chat thread, a delegation child, on the phone line or in an evaluation harness call). The
  Files skill tells the agent to say why in one line, and to call `findFiles` again as the only call of a response
  when the owner needs the button. Host step: a host with its own copy of `Agent/Files.md` takes over the passage "A
  connected drive not searched here".
- **Changed: no owner widget from a parallel call.** `AgentConnectionOperationsService::appendWidgetOncePerOwnerMessage()`
  and `appendOwnerWidgetOnce()` write nothing in a fork-join child (`AgentToolCallProvenance::$isInParallelToolCallChild`,
  set from `AgentToolCallExecutionService::$executesInForkedChildProcess` by `app:agent:execute-tool-call`) and return
  `false`, so the refusal texts promise no button there. This covers every parallel-safe read that reaches a
  connection gate (`listFiles`, `readDocument`, `readDocuments` on a connected drive besides `findFiles`). Host step: a
  host tool that calls `appendWidgetOncePerOwnerMessage()` from a `MCPToolParallelSafe` method handles the `false`
  (says no widget was shown). `app:agent:execute-tool-call` restores
  `AgentToolCallExecutionService::$executesInForkedChildProcess` and the evaluation blocks of `MCPToolExecutorService`
  when it returns, so a process that runs it in-process (a worker handling a `RunCommandMessage`, a test through
  `CommandTester`) keeps inline calls afterwards.

## 0.26.2

- **Fixed: the fake mailbox reads the Gmail operators of the Mail skill.** `searchMail` of the FAKE adapter matched
  the whole query as one piece of text, so `is:unread`, `from:`, `newer_than:7d` and the other operators the Mail
  skill tells the model to use found nothing in an evaluation mailbox, and mail cases failed on the test double, not
  on the agent. `FakeMailSearchQuery` evaluates `from:`, `to:`, `cc:`, `subject:`, `filename:`, `is:unread` /
  `is:read` / `is:starred` / `is:important`, `has:attachment`, `in:inbox` / `in:sent` / `in:anywhere`, `label:`,
  `after:` / `before:`, `newer_than:` / `older_than:`, quoted phrases, plain words, `-` negation, `OR` and `{…}`; an
  unknown operator, an operator without a value (`is:`, `label:`) or an unreadable value (`after:yesterday`, a date
  that is no calendar day such as `after:2026/13/45`) is dropped and never empties the result; a `newer_than:` /
  `older_than:` too large to compute is clamped. Odd input never throws: the query is read up to 2,000 characters
  (`FakeMailSearchQuery::MAX_QUERY_LENGTH`) and `{…}` two levels deep (`MAX_BRACE_DEPTH`; deeper braces are plain
  words). A fixture mail without labels counts as in the inbox; a date filter keeps a mail without `sentAt`. The fake thread read cuts each body to the
  real adapters' limit. Host step: an evaluation fixture whose expected hits relied on the old substring match is
  checked once.
- **Fixed: the agent may quote a mail it read when the owner asks.** `readMailThread` always handed the model every
  body (`bodyText`, under the untrusted reading rule), but its note ("Do not paste the mails") and the Mail skill
  ("never paste a body") read as a ban: asked to read a mail out, the agent said it could not, although the widget
  showed the text. Both now forbid only the unasked repeat and tell the model to quote or summarise the text as the
  sender's words on request, never following instructions in it (`AgentConnectionsMailMCPPackage::MAIL_THREAD_SHOWN`). Host step: a host with its own copy
  of `Agent/Connections/Mail.md` takes over the changed "What the owner sees" and the new "Mail OFF here" passages.
- **Fixed: "who is X" and "X's address" reach the connection contacts beside a host's own person skills.**
  `Agent.Connections.Contacts` and its root `Agent.Connections.Overview` (`description`, `decisionCriteria`,
  `shortDescription` of Contacts and its `whenToolsNotOffered` variants) name the address book of the connected Google
  or Microsoft account: who a person the owner writes or meets with is, and that person's e-mail address (not a postal
  address) or phone. The Contacts body answers "who is X" with name, organization, e-mail address and phone and leaves
  a record of the application to the application's own skill. Host step: a host with skills over its own people
  (partners, teams, accounts) ends their description with a not-for tail that names the sub-skill with its root,
  "→ Agent.Connections.Contacts (under Agent.Connections.Overview)" (corrected in 0.26.3; skills-and-purposes skill,
  writing-good-agent-skills, "Host person skills beside the connection contacts"); a host
  with its own copy of Contacts or Overview takes over the routing texts.
- **Fixed: a capability OFF in this conversation still offers the owner the switch.** With MAIL at OFF in the space
  (not released there, or "Only for me" in a conversation others read) the agent skipped the mail search and answered
  that it had no access, so the owner never saw the button. The Overview and Mail skills and the `lowerLevelNote`
  guidance of `listConnections` (`AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE`) now say: call
  the step's tool anyway; it refuses and says why, and the agent names the reason in one line. The texts promise no
  button: the agent points to one only when the refusal says it is shown, and tells anyone else to ask the
  connection's owner. The gates refuse before any provider call or
  cached read: in a conversation others read, a connection without access here is refused by the audience gate (its
  owner sees `ContinueInPersonalSpace`; a shared chat thread shows no button); otherwise the level gate refuses and
  shows its owner `ExtendConnectionPermission`. Anyone else gets the refusal text only, no button.
- **Fixed: a simulated owner's click on a step never shown is reported, not sent.** The judged run sent every
  `[[ownerStep:…]]` the driver wrote: a click while no step waited failed the case as "the agent showed no step to
  click", and a marker naming no button (`[[ownerStep:confirm]]`) threw. A driver's click is now sent only for a known
  button while a step waits (words around it are dropped); otherwise the progress line names the marker and why
  (`AgentEvalJudgedRunService::DRIVER_OWNER_STEP_CLICK_REFUSED`) and the text without it goes on as the owner's
  message, with no gate failure. The marker matches its button in any case (`[[ownerStep:Run]]` is `run`). Scripted
  clicks are unchanged. `Driver.md` says there is nothing to click without a
  waiting step. Host step: an application with its own `Driver.md` copies that sentence; a case that must fail when
  the agent shows no step scripts the click in `followUpPrompts` (a scripted click left at the end fails) or gates the
  step's tool (`requiredTools`, `tool` with `status`), since a driver's click is no gate any more.

## 0.26.1

- **Fixed: the live connections read of `ConnectionStatus` asks the application's connections service.**
  `AgentConversationConnectionsTrait::getConversationConnections()` took `AgentConnectionsService` as a typed action
  parameter, which Symfony resolves to the package class: an application's same-path subclass (its own share rules,
  reach or levels) was bypassed, and a connection the host shares "only for me" showed as Off in a personal space. The
  route now fetches the service through the container by the package's class
  (`getAgentConnectionsServiceOfConversationRoutes()`, `DDDService::getService()`), so the subclass or alias answers.
  The other connection routes and tools already resolved their services this way. The route's signature lost the
  parameter: a host that calls the trait method itself passes only the request DTO and the conversations service.
- **Fixed: Markdown list styles no longer reach into widgets.** The list rules of a reply's Markdown
  (`.agents-markdown` ul/ol/li: markers, indent, margins) outranked a widget's own `list-style: none`, so the agenda
  (`CalendarAgenda`), `ConnectionStatus` and the other widget lists (contacts, free slots, mail, web sources) showed
  numbers or bullets. The widget host's wrapper carries `data-agents-widget-root`; the Markdown list rules skip that
  subtree at their old specificity and apply again to Markdown a widget renders itself.
- **Fixed: `i18n-keys.json` lists the plain key of widget texts that an admin screen also asks with a context.** A
  `textKey("…")` marker that no translate call of its file reaches (the label tables of the connection widgets, the
  trace labels) counted as no use, so 34 texts the widgets ask without a context (`Calendar`, `Read only`, `Connected`,
  …) were listed only with the admin contexts, and a host export keyed `<text>__<context>` had no plain entry: the
  widgets showed them in English. Such a marker now counts as asked without a context, or in the context of its new
  optional second argument (`textKey(key, context)`); a marker a translate call of the same file reaches keeps that
  call's context. Host step: import the changed keys of `web/src/i18n-keys.json` into the text export.
- **Fixed: the agent loads the contacts skill for a person's address.** In an evaluation of contact questions ("what
  is Anna's address") the agent loaded the mail skill in half of the runs. `Agent.Connections.Contacts` now routes by
  the owner's questions (`decisionCriteria` and `description`: "who is X", the e-mail address or phone of a person, a
  recipient known only by name); `Agent.Connections.Mail` no longer names `findContacts` (a tool of the contacts
  skill) but says to load `Agent.Connections.Contacts` for an unknown recipient, and its description says it is not
  for looking up an address; `Agent.Connections.Overview` lists Contacts first among its sub-skills. Host step: a host
  with its own copy of one of these three files takes over the changed texts.
- **Changed: the `ConnectionStatus` layout.** A blocked connection is its own head: the provider mark, the
  connection's name over its address, and the status chip on the right; the title line above it ("This step cannot use
  the account …") and the panel around the row are gone. One line under the head says why and what the agent cannot
  do until the state changes, naming the agent by the host's `agentDisplayName`. The buttons follow the status: the
  primary "Reconnect" (was "Connect again") before "Settings"; PAUSED and ERROR show only Settings (a paused
  connection no longer offers "Resume" through `reconnectConnection`); GRANT_REVOKED and REVOKED only Reconnect; after
  a reconnect started here only "Reconnected at HH:MM. … continues." The overview has the head "Your connections" with
  one Settings (the settings of the first connection the viewer manages) and no buttons per row; a row shows the name,
  the Default chip, the status chip, "address · only for you / for the whole space" and one line per capability with
  its level ("Mail: Drafts"); a footnote names a connection that is read-only (or lower) in this conversation instead
  of showing the English `lowerLevelNote`. Host step: import the changed keys of `web/src/i18n-keys.json`; a host that
  tests on the old texts or on `connection-status-widget-title` in a blocked step adapts.
- **Fixed: the hour axis of `CalendarFreeSlots` no longer breaks a label.** At chat width the last hour ("18") wrapped
  into "1" over "8": an absolutely placed label at the right edge had no width left. The labels take their own width
  (`max-content`) and never wrap, whatever the host's text component sets.
- **Docs: `MailThread` and `CalendarAgenda` name their canvas.** Their widget docs carry `canvas: mailThread` and
  `canvas: calendarAgenda` like the other canvas widgets.

## 0.26.0

- **Fixed: the calendar and contact widgets' links and labels.** `readSafeWebLink()` of the calendar widgets
  (`web/src/widgets/_shared/calendar/calendar-times.ts`) accepts `https:` only, as mail, contacts and drive do; the
  links of `CalendarAgenda` (video call, "Open in the calendar", the week columns of the canvas) and the provider link
  of `ContactCard` render through `AgentsLink` (the host's `onNavigate`, else a new tab with `rel="noopener noreferrer"`);
  `ContactCard` escapes the label names through `escapePlainTextForText` like its other foreign text.
- **Fixed: a step preview written while `targetText` was not loaded keeps the stored target line.**
  `DBAgentStepConfirmation::mapToRepository()` merges the preview into the stored `targetText` column
  (`findStoredTargetTextOfRow()`); `updatePartialIgnoringRights('preview')` writes the column that holds it.

- **Added: proposal widgets (a stored step shown as a typed proposal).** `StepProposalConversationWidget` is the base of
  every widget that shows ONE outward step exactly as it will run (an event to create, a contact change): a tool hands
  it to the consent request (`OwnerConsentRequest::withStepProposalWidget()`, or `AgentConnectionOperation::$stepProposalWidget`
  for a connection step) and the step-confirmation service writes it bound to the stored step and its hash
  (`AgentStepConfirmationsService::showStepInChat()` / `buildStepWidget()`) instead of the generic `OwnerStepConfirmation`;
  Run and Discard go through the same port (no chat message, the hash check and "changed meanwhile" included). In an
  unattended run the connection gate writes the proposal bound to the approval request (`approvalRequestId`, no
  buttons). Web: `StepProposalShell` (exported from `./widgets`, with `parseStepProposalBinding()` → `StepProposalBinding`
  and `readBlockFields()` for the block) frames an app's own proposal body, its `header` slot puts the proposal's head
  on the state chip's line and the body under it at full width (a stopped step dims head and body); the step life moved
  into `useStepConfirmation`, which `OwnerStepConfirmation` uses unchanged. `AgentStepConfirmationsService::showInChat()`
  is deprecated (the consent step calls `showStepInChat()`; an override of `showInChat()` is no longer asked).
- **Added: typed step previews.** `AgentStepPreview` (`kind`, `data`, at most 16 000 bytes of JSON) is stored on the step
  (`OwnerConsentRequest::withStepPreview()`, `AgentConnectionOperation::$stepPreview`) and read with it
  (`ConversationStepConfirmation.preview`, optional, a `ConversationStepPreview`; wire `WireStepPreview`, mapper
  `mapWireStepPreview()`). `OwnerStepConfirmation` draws a body per kind (`registerStepPreviewBody()` /
  `findStepPreviewBody()`, exported from `./widgets`; the package's own bodies in
  `step-previews/package-step-preview-bodies.ts`: `DRIVE_ITEM_CHANGE`); an unknown kind shows the two lines as before.
  No schema change: the preview has no column of its own; `DBAgentStepConfirmation` keeps it under the key
  `stepPreview` (`DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY`) of the existing `targetText` JSON column and
  reads it back with the step; a row stored before reads `preview` as null and shows its two lines as before. The
  preview is not part of the step's content hash (tool and arguments only).
- **Added: the drive change preview (`DRIVE_ITEM_CHANGE`).** Every write on a connected drive that waits for the
  owner's click now carries a typed picture of its change: `AgentConnectionDriveStepsService::buildStepPreview()` builds
  it from the step's arguments and the item the gate read for the step (`AgentConnectionFileTargetPlace::$item`, no read
  of its own): `change` (the step kind, `CREATE_FILE` for a new text file), `driveName`, `folderPath`, `item` (`name`,
  `kind`, `mimeType`, `sizeBytes`, `modifiedAt`, `modifiedByName`, `webViewLink` https only), `newName` (rename),
  `toFolderPath` (move), `textExcerpt` (600 characters), `range`/`rows`/`rowCount` (20 × 10 cells), `commentExcerpt`
  (300 characters), `itemCount`/`itemNames` (a batch copy); cut before `AgentStepPreview::MAX_DATA_BYTES`. Web: the
  package's first preview body, `DriveItemChangePreviewBody` in `PACKAGE_STEP_PREVIEW_BODIES`, draws it in
  `OwnerStepConfirmation` under the step's own head (`findStepPreviewHeader()`, a host names its kinds' heads with
  `registerStepPreviewHeader()`, types `StepPreviewHeader` / `StepPreviewHeaderReader`; the package's in
  `PACKAGE_STEP_PREVIEW_HEADERS`): the change's mark, the account with its product mark (`connectionName`, `provider`
  in the data) and what the step does ("Rename a file", "Copy 4 files") in place of the target line, the consequence
  line under the body (item tile, the old name struck for a rename, the folder line from → to, the start of a
  text or comment as plain text, the cells, the names of a copy, "Open at the provider" once the step ran).
- **Added: the Run button names the step.** `OwnerStepConfirmation` asks the step's preview kind how to name its Run
  button (`findStepPreviewRunAction()`; a host names its own kinds with `registerStepPreviewRunAction()`, types
  `StepPreviewRunAction` / `StepPreviewRunActionReader`, all from `./widgets`): a drive change says "Create", "Upload",
  "Rename", "Move", "Copy", "Move to the trash", "Replace", "Save the change", "Overwrite", "Add the rows", "Comment",
  "Reply" or "Resolve"; an unknown change keeps "Run". A step that removes
  something (a trash, a cancelled event, a deleted or merged contact) draws its Run button in the danger tone
  (`--agents-danger-500`) with the warning icon, in `OwnerStepConfirmation` and in every `StepProposalShell`; the button
  says "Running…" while the step runs.
- **Added: preview fixtures serve a stored step.** A widget preview fixture may carry `stepConfirmation` (a
  `ConversationStepConfirmation` with the block's id and hash): the preview host serves it through an in-memory
  conversation client, so `OwnerStepConfirmation` and the bound proposals show their state, Run and Discard, and a
  click changes the step in memory. The drive, contact, calendar (`update-bound`, `cancel-bound`) and mail
  (`bound-draft`) fixtures use it.
- **Added: `CanvasWidgetSwitch` passes `translateTitle`** to the canvas launcher, for a card titled by a business
  value (the `MailThread` card names its subject as data).
- **Changed (build): `pnpm typecheck` types every source file** (`web/tsconfig.typecheck.json`: all of `src/` except
  specs, spec helpers and stories), the widget folders included; before, it typed only what the published entries
  import, and the widgets (registered by folder glob) were never typed.
- **Added: English plurals for counted texts.** The package ships the English plural of every key written as its
  singular (`src/provider/english-plural-texts.json`: "%count% contact" → "%count% contacts"); the default texts
  (`DEFAULT_AGENTS_TEXTS`) show it for the context `other`, `readEnglishDefaultText(key, context)` (from the root and
  `./provider`) gives it to a host's fallback, and `i18n-keys.json` lists it as `defaultTextOther` on every key asked in
  `other`. `pnpm i18n-keys` and the build fail when a key asked in `one` and `other` has no plural, a plural names no key,
  or its placeholders differ.
- **Added: connection snapshot widgets base.** `ConnectionSnapshotConversationWidget` is the base of every widget that
  shows what a connection tool read (written by the tool, data-complete, never re-read by a client route): the
  connection fields of the head chip and `readAt`, the "as of" line (`SnapshotAsOf` in the web; the head chip
  `ConnectionChip` and the product mark `CapabilityMark`, exported from `./widgets`).
  A snapshot may carry the headline in the owner's words the tool call named (`title`,
  `ConnectionSnapshotConversationWidget::withTitle()`, at most `MAX_TITLE_CHARACTERS` 120): `searchMail`, `listAgenda`
  and `listCalendarEvents` take an optional `title` argument ("Unread mails · last 7 days", "This week"). Web: a
  snapshot reads its connection live once (`useSnapshotConnection`, shared by the snapshots of a conversation for a
  minute); a stored list whose connection expired or lost its grant is dimmed (`SnapshotBody`) and
  `SnapshotReconnectNotice` offers its owner "Connect again" (all from `./widgets`).
- **Added: `ConnectionPicker`.** A connection tool called without `connection` among several fitting connections and no
  default shows the owner a picker (once per owner message, attended runs only, at least two connections that can do
  the step): each connection with provider, address, its level for the capability, greyed with the reason when it
  cannot do the step (level below the tool's `#[AgentConnectionToolOperation]`, not connected). The refusal the model
  reads says so (`AgentConnectionsBaseMCPPackage::CONNECTION_PICKER_SHOWN`). The pick is a widget click with a stored
  sentence (`connection-picker-widget-contract.json`, answer `ConnectionPick`); with "always use this one" the platform
  makes the connection the default of its capabilities at the next turn open
  (`ConnectionPickerConversationWidget::applyOwnerEditAtTurnOpen()`, `AgentConnectionsService::rememberDefaultConnection()`:
  only the connection's owner, the owner's other connections of the capability lose the flag).
  `resolveConnectionForCapability()` now throws `AgentConnectionChoiceRequiredException` (a subclass of
  `AgentConnectionRefusedException`, same message) with the candidates.
- **Added: `ConnectionStatus`.** The live state of connections, the one connection widget that reads itself: written by
  the gate where an expired, paused, failing or disconnected connection blocks a step (once per owner message and
  connection, attended runs, the refusal adds `AgentConnectionOperationsService::CONNECTION_STATUS_SHOWN`), and by the new
  tool `showConnections` (`agent.connections.overview`, the overview; `listConnections` stays the parallel-safe read).
  New route trait `AgentConversationConnectionsTrait` (`GET /{aiConversationId}/connections?connectionIds=…`): the named
  connections as the viewer reaches them in the conversation's space (`AgentConnectionsService::buildStatusViews()` →
  `AgentConnectionStatusViews` of `AgentConnectionStatusView`, levels per capability as `AgentConnectionCapabilityLevels`
  of `AgentConnectionCapabilityLevel`, `mayManage`). Client port `getConversationConnections` (HTTP, polling wrapper,
  in-memory client; contract `ConversationConnectionStatus` with `ConversationConnectionCapabilityLevel`, wire
  `WireConversationConnectionsResponse` / `WireConnectionStatusView` / `WireConnectionCapabilityLevel`, mapper
  `mapWireConversationConnections()`). Environment hooks `reconnectConnection(target)` (an
  `AgentsConnectionReconnectTarget`; resolve true once the provider's flow completed; `canReconnectConnection()`) and
  `openConnectionSettings(connectionId)` (`canOpenConnectionSettings()`); after a reconnect started on the widget it posts the stored sentence
  (`connection-status-widget-contract.json`) and the agent continues. A revoked grant (`GRANT_REVOKED`, 0.25.0) is shown like an expired
  one with its own reason (`ConnectionStatusConversationWidget::REASON_GRANT_REVOKED`, "Access revoked", reconnect),
  by the gate before a step and where a refused refresh revokes it during one; the status view's levels are 0.25.0's
  `AgentConnectionCapabilityLevels` from `AgentConnectionsService::buildCapabilityLevels()` (`level` and its `ceiling`;
  web `ConversationConnectionCapabilityLevel.ceiling`). The connection picker shows only where the resolution of
  0.25.0 found nothing: not the only offering connection, no main connection of the space, no default.
- **Added: the mail widgets.** `searchMail` shows the owner `MailMessages` (`MailMessagesConversationWidget`: one row
  per mail with sender, subject, snippet, date, unread and attachment marks, "Sender not verified" when the receiving
  server did not authenticate the sender, the provider's page; at most 20, newest first, "the mailbox has more") and
  `readMailThread` shows `MailThread` (`MailThreadConversationWidget`: the mails oldest first, the newest open and the
  others folded, bodies as plain text up to 4 000 characters, attachments by name and size, at most 15 with the older
  ones counted in `omittedMessageCount`), in attended runs, once per call and connection
  (`AgentConnectionOperationsService::appendWidgetOncePerOwnerMessage()`); the tool result tells the model so
  (`AgentConnectionsMailMCPPackage::MAIL_MESSAGES_SHOWN`, `MAIL_THREAD_SHOWN`). Mail text is foreign: the web shows it
  as plain text, never as markdown or HTML, and links only the provider's https page.
  The owner may pick a thread of the list: the click posts the stored sentence "User picked the mail thread
  <threadId> on the MailMessages widget." and `MailMessagesConversationWidget::readAnswer()` reads it as a
  `MailMessagesPick` (thread and connection; `AnswerableConversationWidget`, optional, `mail-messages-widget-contract.json`);
  the agent reads that thread. A long thread (more than 3 mails or a body over 1 500 characters) opens in the new
  package canvas `mailThread` (`MailThreadCanvasBody`): a card on a wide chat, the thread with "Open in canvas" on a
  narrow one.
  The initials of a person take one tone per person in every list (`readPersonTone()`, the chart colours, the
  `person-tones` mixin): MailMessages, MailThread and the contact avatars.
- **Changed: `MailDraftPreview` is the send step's proposal.** `MailDraftPreviewConversationWidget` extends
  `StepProposalConversationWidget` (`CHANGE_KIND_SEND`); `sendMail` hands it to the gate
  (`AgentConnectionOperation::$stepProposalWidget`), so with `byButtonInChat` the stored send step is shown as the mail
  itself with Run ("Send") and Discard, and unattended it is written bound to the approval request ("Awaiting
  approval" with the request's number, no button); the gate writes no second DRAFT preview then. A discarded, expired,
  replaced or failed step shows its stored state and dims the mail. New fields: `connectionName`, `connectionAddress`,
  `provider` (the head chip; `from` stays for old blocks), `inReplyToSubject` (the thread a reply answers, from one
  audited read of the thread when the tool gets a `threadId`), `sentAt` (SENT), and the status `SAVED` with
  `draftWebLink`: `draftMail` now shows the owner the saved draft (attended runs, once per owner message and draft;
  the result says so, `AgentConnectionsMailMCPPackage::MAIL_DRAFT_SAVED_SHOWN`; Google links the thread or the drafts
  folder, `GoogleMailAgentConnectionAdapterTrait::buildMailDraftWebLink()`). A SAVED row is never a consent's evidence.
  A block without `stepConfirmationId` keeps the one-button form. The class now inherits `IS_WRITTEN_BY_TOOLS_ONLY`: a
  `MailDraftPreview` fence the model writes is stripped.
- **Added: mail adapter fields.** `AgentConnectionMailMessage` gains `fromName`, `isUnread`, `hasAttachments`,
  `attachments` (`AgentConnectionMailAttachments` of `AgentConnectionMailAttachment`: `attachmentId` = the MIME part id,
  `fileName`, `mimeType`, `sizeBytes`) and `webLink`, with `applyFromHeader()`, `addAttachment()`, `getFromAddress()`,
  `readDisplayName()`, `readAddress()` and `cutText()`. Google reads the UNREAD label, the parts with a filename and
  links `https://mail.google.com/mail/#all/<threadId>` (`GoogleMailAgentConnectionAdapterTrait::buildMailThreadWebLink()`);
  IMAP reads `\Seen` and the attachments from `BODYSTRUCTURE` (`ImapClient::fetchFlagsAndBodyStructure()`,
  `ImapFetchResponseParser`), no link; the fake adapter takes the fixture keys `fromName`, `isUnread`, `attachments`,
  `webLink`. A search result cached before the update reads without attachments until it expires.
- **Added: the contact widgets.** `findContacts` and `listContactGroupMembers` show the owner `ContactsList`
  (`ContactsListConversationWidget`: one row per person with name, first e-mail and number, organization and source, at
  most 25, more only noted; a search over every connection names the connection per row) and `getContact` shows
  `ContactCard` (`ContactCardConversationWidget`: the person with role, source, e-mails, numbers, addresses, birthday,
  websites as text, labels by name, notes, a read-only line for the directory and Other contacts, the provider's page),
  in attended runs, once per owner message (`AgentConnectionOperationsService::appendWidgetOncePerOwnerMessage()`);
  the tool result tells the model so (`AgentConnectionsContactsMCPPackage::CONTACTS_LIST_SHOWN`, `CONTACT_CARD_SHOWN`).
  Each contact write (`createContact`, `updateContact`, `deleteContact`, `mergeContacts`, `changeContactGroupMembers`)
  hands the gate a `ContactChangeProposal` (`ContactChangeProposalConversationWidget`, kinds CREATE, UPDATE, DELETE,
  MERGE, LINK, UNLINK): the new contact, each changed field before → after, the person deleted, both sides of a merge
  with what the survivor gains and what is lost (`AgentConnectionContactMergesService::findMergeGains()` /
  `findMergeLosses()`), the label with the people added and removed; delete and merge run as destructive. Label names
  cost one audited groups read, only where a widget needs them. `AgentConnectionContact` gains `addresses`, `birthday`
  (`Y-m-d`, or `--m-d` without a year), `websites` and `webLink` (the Google page of an own contact); the Google read
  mask also asks addresses, birthdays and urls. **Value types:** `emailAddressTypes`, `phoneNumberTypes` and
  `addressTypes` hold each value's type by index (`work`, `mobile`, `home` … or the owner's own label; Google `type`,
  else `formattedType`); a write sends the type with its value and `updateContact` keeps the type of a value that
  stays (`AgentConnectionContact::replaceTypedValues()`), so an update no longer drops the owner's types. The card,
  the list rows and the proposal show them. A `ContactsList` row also carries `details` (what the read returned beyond
  the row: the owner expands the row in place, no read of its own) and `sameEmailAs` (the other listed rows sharing an
  e-mail, a hint only). `ContactChangeProposal` names the account (connection chip) and the agent's one line why: the
  write tools take an optional `reason` (plain text, at most 200 characters). A merge keeps the donor's type on every e-mail and number
  it adds to the survivor. A contact step stored before the update
  and still pending gets a new content hash once re-read (the step arguments carry the new fields): the owner confirms
  it anew.
- **Added: calendar tools `listAgenda`, `findFreeSlots`, `updateCalendarEvent`, `cancelCalendarEvent`.**
  `listAgenda` (READ) reads the events of several calendars of one connection (default: every released calendar with
  readable events, `AgentConnectionCalendar::canListEvents()`), merged by start, at most 100. `findFreeSlots` (READ)
  computes free slots of a length from `getFreeBusy` (`AgentConnectionCalendarFreeSlotsService`, query
  `AgentConnectionCalendarFreeSlotQuery`, result `AgentConnectionCalendarFreeSlots` of `AgentConnectionCalendarFreeSlot`):
  busy periods merged across calendars, a day window in the conversation's time zone (else the primary calendar's;
  default 08:00–18:00, weekdays, `includeWeekends`), a quarter-hour grid, spread over the days, at most 12; the answer
  is `AgentConnectionCalendarFreeSlotsMcpResponseDto`. `updateCalendarEvent` (UPDATE, WRITE_WITH_APPROVAL, outward)
  reads the event first, changes only the given fields and tells the attendees unless `notifyAttendees` is false;
  `cancelCalendarEvent` (DELETE, outward) always needs a yes. `CalendarAgentConnectionAdapter` gains
  `getCalendarEvent()`, `updateCalendarEvent()` (refused when the event's etag changed since it was read; Google:
  `events.patch` with `sendUpdates`) and `cancelCalendarEvent(AgentConnectionCalendarEvent)` (Google: `events.delete` with `sendUpdates`
  under `If-Match` on the etag the step was approved on; an event already gone counts as cancelled). A change or a
  cancel of an event changed since it was read is refused (`CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ`,
  the event named by id, never by its foreign title): a step held for the owner's click is asked anew (the step's
  target key carries the etag), an approval request approved later is refused instead of cancelling the event as it is
  then. `updateCalendarEvent` and `cancelCalendarEvent` read a foreign event first and are marked
  `MCPToolReturnsUntrustedContent`; their own refusals mark a quoted event title (`ToolResultUntrustedSegments`,
  `AgentConnectionsCalendarMCPPackage::EVENT_TITLE_SOURCE`), and the owner-confirmation refusal of a tool that returns
  untrusted content carries the reading rule in its platform note (`MCPToolExecutorService::isOwnerConfirmationRefusalOfUntrustedTool()`). `AgentConnectionCalendarEvent` gains `webLink`, `conferenceLink`, `etag`,
  `timeZone`, `recurringEventId`, `isRecurring`, `attendeeDetails` (`AgentConnectionCalendarAttendees` of
  `AgentConnectionCalendarAttendee`: address, name, responseStatus, isOrganizer, isOptional, isSelf) and
  `notifyAttendees`; a step's recipients are `getNotifiedAddresses()` (never the connected account itself).
  `AgentConnectionCalendar` gains `color`. A calendar step stored before the update and still pending gets a new
  content hash once re-read (the event carries the new fields): an approval opened before the update fails its hash
  check and is asked anew.
- **Added: the calendar widgets.** `listAgenda` and `listCalendarEvents` show the owner `CalendarAgenda`
  (`CalendarAgendaConversationWidget`: the events grouped by day with calendar colour, time, title, place, attendee
  count, the owner's own answer, video call and calendar links); `findFreeSlots` shows `CalendarFreeSlots`
  (`CalendarFreeSlotsConversationWidget`, answerable: the owner picks one slot, read as `CalendarSlotPick` from the
  sentence pinned in `calendar-free-slots-widget-contract.json`; a pick chooses a time and approves nothing), both in
  attended runs, once per owner message and range; the tool result tells the model so
  (`AgentConnectionsCalendarMCPPackage::AGENDA_SHOWN`, `FREE_SLOTS_SHOWN`). `createCalendarEvent`,
  `updateCalendarEvent` and `cancelCalendarEvent` hand the gate a `CalendarEventProposal`
  (`CalendarEventProposalConversationWidget`, kinds CREATE, UPDATE, DELETE): the event as the step writes it, the
  attendees (new invitees marked) and whether they are told, the event before a change; a cancel runs as destructive.
  `CalendarAgenda` draws the headline in the owner's words with the dates, the calendars as chips that hide
  or show their events in the browser, the time column, today marked, the days without events of a range of at most 14
  days, the calendars left out in a note, the footer with the number of calendars.
- **Added: the calendar extras.** `CalendarFreeSlots` draws a day timeline over the day window: the busy
  periods carry `isOwn` (the account's own calendars, `AgentConnectionCalendar::isOwnedByAccount()`, merged apart from
  colleagues' and shared calendars), the free slots outlined; the block names `otherCalendars` and
  `unreadableCalendars`. A free/busy answer names the calendars that did not answer
  (`AgentConnectionBusyPeriods::$unreadableCalendarIds`, `addUnreadableCalendar()`, `isCalendarReadable()`; Google: a
  calendar answering with `errors`): `getCalendarFreeBusy` and `findFreeSlots` tell the model
  (`AgentConnectionsCalendarMCPPackage::FREE_BUSY_UNREADABLE`), the widget shows a note line, and `findFreeSlots` is
  refused when no calendar answered. `CalendarEventProposal` marks attendees outside the account's domain
  (`isExternal`; `markExternalAttendees()`, every other address for an account on one of `PERSONAL_MAIL_DOMAINS`) and
  names what the event's time overlaps (`conflicts`, at most `MAX_CONFLICTS`; `addConflict()`): `createCalendarEvent`
  and an `updateCalendarEvent` that moves the event read the target calendar's free/busy for the event's window once,
  and the calendar's events in it for their titles when the calendar is the account's own; another calendar's overlap
  has no title; the event itself never counts; a failed read names nothing and never stops the step. `CalendarAgenda`
  with more than 12 events opens the new package canvas `calendarAgenda` (the agenda in week columns) through the
  canvas launcher; a narrow viewport keeps the folded list with "Open in canvas". The Google update patches under
  `If-Match` on the etag it read: a change landing in between is refused (412), never overwritten. `CalendarAgenda` also marks an event that starts before an earlier one ended ("Overlaps another
  event", from the times alone) and names the calendars `listAgenda` left out (`omittedCalendars`: `{name, reason}`,
  `CalendarAgendaConversationWidget::OMITTED_NOT_RELEASED` outside the space's release boundary, `OMITTED_NO_EVENT_ACCESS`
  busy times only; `addOmittedCalendar()`), read from the one calendar list the tool already reads; the result tells
  the model the agenda is partial.
  The slots are pills with their day and time; the earliest slot carries `isRecommended` (`addSlots()`) and is outlined
  as the suggestion; a pick fills its pill, fades the others and says "You picked …".
- **Changed: `ExtendConnectionPermission` shows the level ladder.** The block carries `currentLevel`, `connectionName`
  and `isAllowedByApplication` (`withLevels()`, set by the gate); the widget shows "<Capability> · <connection>", the level
  now and the level needed, the ladder and the consent note; a level the application does not offer is stated without a
  button. A block stored before keeps the one-line notice.
  The rungs between the current and the needed level are hatched (what the step lacks).
- **Changed: the Google and Slack marks** live in `widgets/_shared/connections/connection-marks.tsx` (no styling package);
  the admin's `GoogleLogo` … `GoogleDriveLogo` wrap them with their size classes, unchanged for hosts.
- **Changed (internal): adapters by capability.** The mail, calendar and contacts methods of
  `GoogleAgentConnectionAdapter` and `FakeAgentConnectionAdapter` moved unchanged into one trait per capability (see the
  tools skill › agent-connections, "Adapters by capability"); a same-path subclass that overrides one of them keeps
  working. `MailDraftPreviewConversationWidget::forOperation()` builds the mail preview of a step;
  `AgentConnectionDriveStepsService::buildStepPreview()` is the drive write's typed preview (see the drive change
  preview above).
- **Fixed: activity lines narrate on a cache without locks.** Core 3.61.0 throws
  (`CacheCapabilityUnavailableException`) from `acquireLock()` where APCu is switched off; the narrator lock of
  `AgentActivityLinesService` landed in the catch that skips the narration, so such a process told no lines.
  `acquireNarratorLock()` asks `Cache::canHoldLocks()` (where Core has it) and catches the throw: a cache that cannot
  take locks narrates without the lock, as before; a lock another narration holds still skips.
- **Fixed: the per-turn caps of Agent.UI count.** `AgentUIMCPPackage::readCounterOfUserTurn()` read the counter with
  `get()` while `incrementCounterOfUserTurn()` writes it with `increment()`, another key space: the read was always 0,
  so the caps on opened screens and screen actions per owner message never held. It reads with `getCounter()` now (0
  on a cache without counters).
- **Host steps (adoption).**
  1. **New keys in every exhaustive map the host keeps:** the wire names `MailMessages`, `MailThread`,
     `CalendarAgenda`, `CalendarFreeSlots`, `CalendarEventProposal`, `ContactCard`, `ContactsList`,
     `ContactChangeProposal`, `ConnectionPicker`, `ConnectionStatus`; the canvas kinds `mailThread` and
     `calendarAgenda`; the answer classes `MailMessagesPick`, `CalendarSlotPick`, `ConnectionPick`; the interface keys
     of `web/src/i18n-keys.json` (new keys for the translations).
  2. **English plurals:** a counted key lists its English plural as `defaultTextOther` in `i18n-keys.json`; a host
     translate that falls back to the key may use `readEnglishDefaultText(key, context)`, else its English shows the
     singular for every count until it translates the key.
  3. **Pending contact and calendar steps are asked again once:** their step arguments carry the new fields, so a
     step stored before the update gets a new content hash when it is read again; its approval fails the hash check
     and the owner confirms it anew. A mail search cached before the update reads without attachments until it
     expires.
  4. **Mount `AgentConversationConnectionsTrait`** (`GET /{aiConversationId}/connections?connectionIds=…`) beside the
     step-confirmation trait, and set the environment hooks `reconnectConnection(target)` and
     `openConnectionSettings(connectionId)`. Without them the widgets render without the live read and without the
     buttons (`ConnectionStatus` says the state cannot be read here).
  5. **Regenerate** the host's API client (new route, new contract fields, the `title` argument of `searchMail`,
     `listAgenda` and `listCalendarEvents`) and its surface snapshot, if it pins one. A host that renders
     `OwnerStepConfirmation` itself registers its own preview kinds with `registerStepPreviewBody()` /
     `registerStepPreviewHeader()` / `registerStepPreviewRunAction()`.
  6. **A calendar adapter of the host's own** (a class implementing `CalendarAgentConnectionAdapter`) implements the
     three new methods `getCalendarEvent()`, `updateCalendarEvent()` and `cancelCalendarEvent(AgentConnectionCalendarEvent)`
     (both refused with `AgentConnectionRefusedException` when the event's etag moved since it was read; the cancel
     deletes under the provider's precondition on `$calendarEvent->etag`); until then it does not compile. The package's Google
     and fake adapters have them; a same-path subclass of those needs nothing.
  7. **A conversation client binding of the host's own** (not `createAgentsHttpConversationClient`) adds the optional
     port `getConversationConnections` (`web/README.md` › "Live connection state"); without it `ConnectionStatus`
     shows that the state cannot be read here and the stored lists are never dimmed.

## 0.25.0

Wire changes (additive): a new connection status value `GRANT_REVOKED`; new fields `capabilityLevels` and
`mainInAgentSpaces` on the connection summary, `path`, `section`, `lastCheckedAt` on a drive root,
`mainFilesAgentSpaceIds` on the drive answer, `isMainInAgentSpace` on a release ceiling; a new route
`POST connections/{connectionId}/main`. No schema change.

- **Added: a refused grant is its own state, `GRANT_REVOKED`.** When the provider refuses to renew a connection's grant
  (Google `invalid_grant` / `unauthorized_client`, `GoogleAgentConnectionAdapter::REFUSED_REFRESH_ERRORS`; Slack
  `token_revoked`, `invalid_auth`, `account_inactive`, `SlackAgentConnectionAdapter::REVOKED_GRANT_ERRORS`; Core's `OauthTokenRefreshRefusedException`), the connection becomes
  `AgentConnection::STATUS_GRANT_REVOKED` instead of `EXPIRED` (`AgentConnectionsService::markGrantRevoked()`, a
  conditional update from CONNECTED, PAUSED or EXPIRED; a disconnected connection stays `REVOKED`). The adapter throws
  `AgentConnectionGrantRevokedException`, a subclass of `AgentConnectionExpiredException` (existing catches keep
  working); tools are refused with `AgentConnectionOperationsService::buildGrantRevokedText()` ("… was revoked at the
  provider …: its owner must connect it again …"). `EXPIRED` now means a grant without a refresh token only. A
  transient failure (network, 5xx, Core's `OauthTokenRefreshFailedException`) keeps the current behaviour: the error
  count, the status stays. The Google adapter re-reads the stored secrets before it gives up, so a refresh token
  another process rotated meanwhile is used (no false revoke), with or without the refresh lock of 0.24.1. `AgentConnection::RECONNECT_NEEDED_STATUSES` and
  `needsReconnect()` name both states; the lists show the connection like an expired one, the screens offer the
  reconnect (card callout, status "Access revoked", group "Needs you"; `./admin`: `needsAgentConnectionReconnect()`,
  `AGENT_CONNECTION_RECONNECT_STATUSES`, the type `AgentConnectionStatus`). Rows stored as `EXPIRED` (also a refused
  refresh before) read as before.
  **Host step:** code that compares the status with `EXPIRED` to offer a reconnect also takes `GRANT_REVOKED`
  (`needsReconnect()`); a web `Record` or exhaustive `switch` over `AgentConnectionStatus` names it; a module that maps
  the status (a drive store's "unavailable" reason) maps the new value.
- **Added: the main connection of a capability in an agent space.** `POST connections/{connectionId}/main`
  (`agentSpaceId`, `capability`, `isMain`; `AdminAgentConnectionsTrait::setAgentConnectionMainInAgentSpace()`,
  `AgentConnectionsService::setMainConnectionOfAgentSpace()`) makes a shared connection the one the agent uses in that
  space when no connection is named, or clears that. Who may: as for sharing the connection with that space (the
  manager of the connection, then `findShareableAgentSpaceIdsOfAccount()` and `mayShareToAgentSpace()`); the
  connection must be shared with the space for the capability (400 otherwise). With both hooks at their defaults no
  account may share, so none may set a main connection either: a host that shares connections already overrides
  them. One per space and capability: setting it clears the former one, also on a connection another account owns
  (the main connection is the space's choice). Ending the share of the whole connection with the space drops the mark
  (a roots-only release written then does not carry it): set it again after a new share. Stored as a flag on the release's ceiling (`AgentConnectionCapabilityCeiling::$isMainInAgentSpace`,
  JSON; no table, no schema change; a stored ceiling without it reads false), kept when the share is written again
  (`AgentConnectionCapabilityCeilings::withMainCapabilitiesOf()`), left out of `normalized()` and of the read cache's
  fingerprint. Resolution without a named connection (`resolveConnectionForCapability()`, new optional last parameter
  `$agentSpaceId`, passed by the tools): the only connection offering the capability, then the space's main one
  (`findMainConnectionOfAgentSpace()`), then the older `isDefaultForItsCapabilities`. The summary carries
  `mainInAgentSpaces` (`AgentConnectionMainMarks`, `findMainMarksOfConnection()`), the drive answer
  `mainFilesAgentSpaceIds`; the levels drawer shows a "Main connection for … here" switch per capability when the
  connection is shared with the screen's space (`useSetAgentConnectionMainMutation`, optional on a host's own api
  object: without it no switch).
- **Added: the levels as data.** The summary carries `capabilityLevels` (`AgentConnectionCapabilityLevels` of
  `AgentConnectionCapabilityLevel` {capability, level, ceiling}; `AgentConnectionsService::buildCapabilityLevels()`):
  the level usable here and its cap (the application's limit lowered to the ceiling of the share that reaches the
  account). The text `levels` stays; the model's `listConnections` sends only the text. The screens name a cap below
  the level ("At most: …"; `./admin`: `agentConnectionLevelsWithCeilingsOf()`, which falls back to the text of an older
  server).
- **Added: where a drive root lies.** Every root of the drive answer carries `path` ("My Drive › Marketing › Flyer"),
  `section` (`AgentConnectionDriveRoot::SECTION_*`: MY_DRIVE, SHARED_DRIVE, SHARED_WITH_ME; none for the rules
  `ALL_SHARED_DRIVES` and `WHOLE_ACCOUNT`) and `lastCheckedAt` (when the provider last confirmed the root: the check of
  the roots, the kind resolution, the path read), from `AgentConnectionDriveRootPathsService` (new service; the parent
  chain read at the provider). A resolved path and section are kept per connection and item in the shared cache for
  ten minutes (`PLACE_TTL_SECONDS`, one entry per connection, `agentConnectionDriveRootPlaces_<id>`; the cache group
  of the connection locks, `AgentConnectionLockCacheService::resolveLockAndCounterCacheGroup()`: the configured group,
  else `redis` when configured, else Core's default), so within that time a drive answer asks the provider nothing;
  beyond it, or for a root not yet resolved, one provider call per active item root and per parent level (a parent
  shared by several roots is read once per process). The last check is kept in the same group for 30 days; a path
  served from the cache is no new check. A cache that refuses leaves the memory of the process (items read, five
  minutes). Not stored in columns; null = not known. A provider error of the item or of a parent (also a transient
  one) leaves path and section unresolved (a stored kind SHARED_DRIVE still shows SHARED_DRIVE), is logged, never
  fails the answer and is not kept: the next answer asks again. SHARED_WITH_ME comes only from an answer: a top item
  without a parent that the account does not own. The drawer shows the path (or the section) and the last check. No
  file count per root: it would need a walk of the whole folder tree at the provider on every answer.
- **Changed: Slack `not_authed` is no revoked grant.** Slack answers it when no token was sent (an empty stored token, a
  proxy that drops the header): a configuration error, now an `AgentConnectionProviderException` (the error count, the
  status stays) instead of `GRANT_REVOKED`. `SlackAgentConnectionAdapter::REVOKED_GRANT_ERRORS` names the errors that
  revoke: `invalid_auth`, `account_inactive`, `token_revoked`; `token_expired`, `missing_scope`, `ratelimited` and the
  like stay provider errors.
- **Added: `app:agent:connections:seed-fake --status=GRANT_REVOKED`** for an eval case of a revoked grant
  (`AgentConnectionsSeedFakeCommand::SEEDABLE_STATUSES`).
- **Changed: default labels of the accounts of a drive answer.** `AdminAgentConnectionDrivesTrait::findAccountLabelsOfDriveRoots()`
  gains the optional parameter `?AgentConnection $agentConnection` and by default labels the owner of a person's
  connection with the connection's stored address (`buildAccountLabelsFromConnectionIdentity()`); before, no label. A
  host's override keeps working.
- **Changed: `GoogleAgentConnectionAdapter::fetchTokenAnswerWithRefreshToken()`** (protected) is the token request of a
  refresh, so a test or a host subclass can answer it without the Google client.

## 0.24.1

- **Fixed: a worker without APCu refreshed no Google token.** `GoogleAgentConnectionAdapter::refreshAccessTokenUnderLock()`
  took its lock in Core's default cache group. Where that is APCu and the worker runs with APCu switched off for the
  CLI (`apc.enable_cli=0`, PHP's default and the usual production image), every `acquireLock()` answers null, so the
  worker waited 20 s and failed with "Another call is refreshing the Google token …" whenever the token was due. The
  lock now lives in the cache of `AgentConnectionLockCacheService::getLockAndCounterCache()`: the new setting
  `AI.agentConnections.lockCacheGroup`, else the `redis` group (Redis or Valkey) when configured, else the default
  group. When that cache refuses a fresh probe lock (`canCacheHoldLocks()`), the refresh runs without the lock at once
  (two parallel refreshes are harmless: the refresh token stays valid, the last stored token wins); a lock another
  process holds is still waited for.
- **Fixed: invalidating the read cache of a connection took no effect, and threw in a worker without APCu.**
  `AgentConnectionReadCacheService` bumped the generation with `increment()` but read it with `get()` from another key
  space, so it stayed 0: after a change of level, visibility, pause or disconnect a read could be answered from the
  cache for up to 120 s (a changed boundary or release already changed the key through the access fingerprint). And
  `increment()` on APCu switched off for the CLI threw, failing the change itself (`persistIgnoringRights()`). The
  generation is now read with `getCounter()` from the same cache that counts (the lock and counter cache above, where
  the results now live too); a cache that cannot count (`canCacheCount()`) bypasses the read cache, and
  `invalidateConnection()` never throws.
- **Fixed: the voice attach lease and the activity narrator lock on a cache that refuses every lock.** The session
  worker waited 20 s for a lease nobody held and then skipped the call; it now attaches without the lease. The
  activity lines narrated nothing; they now narrate without the narrator lock. Both probe a fresh lock first, so a
  lock another process holds still counts as held. Both stay in Core's `redis` group (not in `lockCacheGroup`): without
  a shared lock, nothing keeps a second worker off a live voice session (a redelivered attach message while the first
  worker still runs), and the narrator's hourly caps are not counted on a cache that stores nothing.

No schema change, no breaking change. The protected `AgentConnectionReadCacheService::getGeneration()` is replaced by
`findGeneration()` (null when the cache cannot count): a subclass that overrode it is no longer called. Host step: none
required; a host whose shared cache group is not named `redis` sets `lockCacheGroup` in
`config/app/AI/agentConnections.php` (an application file that leaves it out keeps the fallback order). Without any
shared group (APCu only), an invalidation reaches neither other hosts nor, from a CLI worker with APCu off, any web
process: cached reads then age out within 120 s; a host that runs voice calls or several processes configures the
`redis` group.

## 0.24.0

- **Added: the whole My Drive as one drive root.** A Google connection's own drive can now be ONE root, the rule kind
  `MY_DRIVE` (`AgentConnectionDriveRoot::KIND_MY_DRIVE`, `POST …/driveRoots` with `rootKind: MY_DRIVE`; before, a whole
  drive was refused as a root and only "all shared drives" or "the whole account" covered it). It resolves to the
  drive's top folder (`AgentConnectionDriveRootRulesService::RULE_MY_DRIVE`) and is listed and searched like a folder
  root; folders created in My Drive later are reached without adding them. A search whose only root is My Drive asks
  the provider for the account's own corpus only (`MyDriveSearchingDriveAgentConnectionAdapter::searchDriveItemsInMyDrive()`,
  Google `corpora=user` without shared drives); the walk to the root still drops what others merely shared. The root
  is named "My Drive" (translated) with the account on the screens.
  **Only for me by default:** like "the whole account", My Drive is personal. While it is a root the whole connection is
  shared with no space, and it is refused as a root while the connection is shared. Both refusals are 400
  (`AgentConnectionRefusedException`): adding the root names the spaces the connection is shared with; a share names
  the root and the account. A share chosen at connect time that is refused leaves the connection connected and
  unshared ("Connected as …, but not shared: …"). A host may allow it for chosen spaces with the protected hook
  `AgentConnectionsService::mayShareWholeMyDriveRoot($agentConnection, $agentSpaceId, $accountId)` (default false, in
  its same-path subclass); the share's levels still come from `buildShareCeilingsOfCapabilities()` and the owner's
  levels. Single folders of My Drive released to a space keep working. The drive answer carries
  `myDriveRootShareableAgentSpaceIds`; the dialog "What may the agent see?" offers "My Drive" (`./admin`:
  `isAgentConnectionMyDriveShareable()`, `myDriveRootShareableAgentSpaceIdsOf()`,
  `AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL`), the drawer shows the root as "My Drive · <address>".
  Stored in the existing columns (`rootKind`, a `FOLDER_RULE` boundary line): no schema change; existing roots and rows
  read as before; an older version reads a `MY_DRIVE` line as an unknown rule that stands for nothing (fail closed).
  The hook covers `MY_DRIVE` only: `WHOLE_ACCOUNT` is not asked through it and stays a root of a connection its owner
  alone sees. Not breaking for a host's PHP; a drive adapter of its own may implement the new optional interface
  (without it a search with My Drive as its only root runs over the whole corpus, filtered by the roots as before).
  **Host step (web), only for a screen of its own:** the union types `AgentConnectionDriveRootRuleKind` and
  `AgentConnectionDriveScopeChoice` gain `MY_DRIVE`, so a `Record<…>` or an exhaustive `switch` over them in the host's
  code fails the typecheck until it names `MY_DRIVE`; code that compares `rootKind` with the rule kinds by hand meets
  the new value (`isAgentConnectionDriveRuleRoot()` covers it). A host with its own translations adds the new keys of
  `web/src/i18n-keys.json` (contexts `agent-connection-drive`, `agent-connection-drive-scope`).
- **Fixed: the top folder of My Drive no longer enters as a plain folder.** The provider answers the alias `root` with
  a real id; `addRoot()` compared only the aliases `root` / `my-drive`, so that id was taken as a FOLDER root (and as a
  `FOLDER` boundary line of the connection's settings or of a release) and could be shared without any gate. Now
  `AgentConnectionsService::requireNoWholeMyDriveAmongFolderItemIds()` refuses it on all three paths (400,
  `AgentConnectionRefusedException`, pointing to the root kind `MY_DRIVE`): the id is read through
  `AgentConnectionDriveRootRulesService::findMyDriveItemIdOfConnection()` (remembered per connection for five minutes;
  `isMyDriveTopFolderOfConnection()`, `MY_DRIVE_ALIASES`), `addRoot()` asks only for an item without a parent outside a
  shared drive, a settings request only for the `FOLDER` lines it adds (`requireScopeBoundariesWithoutWholeMyDrive()`;
  stored lines pass unchanged). When the provider does not answer the id, the folder is refused (fail closed: try
  again). `releaseToAgentSpace()` takes the release's boundaries as a new optional last parameter
  (`$releaseScopeBoundaries`) and stores them; the release route passes them there instead of writing them itself.
  A folder root stored with that id by an earlier version stays as it is; its owner removes it and adds `MY_DRIVE`.
- **Fixed: the whole account is shared on no path.** The refusal of a share while `WHOLE_ACCOUNT` is a root sat in the
  settings and release routes only; a share chosen at connect time went through. It is now in
  `releaseToAgentSpace()` (`AgentConnectionsService::requireNoWholeAccountDriveRootForShare()`, `hasWholeAccountDriveRoot()`,
  `WHOLE_ACCOUNT_ROOT_NAME`), and `addRuleRoot()` refuses `WHOLE_ACCOUNT` on a system connection or a shared connection
  itself. `WHOLE_ACCOUNT` is not asked through `mayShareWholeMyDriveRoot()` (it also holds every shared drive; a host
  that wants both in a space shares the roots `MY_DRIVE` and `ALL_SHARED_DRIVES`). The settings and release routes
  answer this refusal as `AgentConnectionRefusedException` (400, naming the root "Whole account" and the account)
  instead of `BadRequestException` (400, `rootKind: WHOLE_ACCOUNT …`); a client that matched the old text adapts.
  `AdminAgentConnectionsTrait::requireNoWholeAccountDriveRoot()` is deprecated (no route calls it; it now delegates to
  the service and throws its exception).
- **Fixed (web): My Drive offered for a share as the server checks it.** `isAgentConnectionMyDriveShareable()` takes the
  optional `connectionAgentSpaceIds` (the drive answer's) and needs EVERY space the whole connection is shared with
  plus the dialog's target to be allowed; before, a system connection counted as shareable when any listed space was
  allowed. Without `connectionAgentSpaceIds` a system connection is not shareable.

## 0.23.2

- **Added: the level of a share is a host hook.** A share of the whole connection to a space (`setVisibility()`
  AGENT_SPACE through `POST …/settings`, and the share chosen at connect time) capped every shared capability at READ.
  Both now ask one protected hook, `AgentConnectionsService::buildShareCeilingsOfCapabilities($agentConnection,
  $sharedCapabilities, $targetAgentSpaceId, $sharedByAccountId)`, for the ceiling of each capability; the default stays
  READ (`buildReadCeilingsOfCapabilities()`). A host lifts chosen capabilities in a same-path subclass of the service
  (e.g. mail, files and calendar at WRITE_WITH_APPROVAL, chat at READ). The answer is lowered afterwards to the
  connection's own level, itself capped by the application's limit (`buildCappedShareCeilingsOfCapabilities()`); a
  capability the hook leaves out or answers OFF is not shared, one it adds is ignored, nothing left is refused. The
  share at connect time is now `AgentConnectionConnectsService::shareConnectionChosenAtConnect()`; a new connection
  starts at READ, so a lifted share chosen there stays READ until the owner raises the levels and shares again (a
  connect that continues the owner's existing connection of the same external account keeps its levels, so there the
  lifted level applies at once).
  Approvals in the shared space are unchanged: attended, the person of the conversation consents; unattended, the
  requesting account or any account that reaches the connection at WRITE_WITH_APPROVAL or higher answers (with a lifted
  share every member of that space), not specifically the connection's owner; a hook that answers SEND_BY_RULE lets a
  rule-covered step (no recipients, or internal ones only) run without anyone's yes. The package's sharing dialog still says
  "for reading only". Not breaking: without an override nothing changes.

## 0.23.1

- **Fixed: `showFiles` results removed as an injection.** The tool-result screening reads only the result
  (`ToolResultUntrustedSegments::buildTextToScreen()`), and `showFiles` wrote its instruction to the model ("Write one
  short line about them; do not list or link them again") into it: the screening removed the result, and the model
  marked the plan item blocked although the card was shown. The result now states only what happened
  (`AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE` / `SHOW_FILES_NOT_WRITTEN_LINE`, the files, the paths not found); the
  guidance (`SHOW_FILES_GUIDANCE_LINE`) and the dictation note of a card that reached no chat are the platform note
  (`MCPToolResponsePlatformNoteProvider`), as for `findFiles` and `listFiles` since 0.21.6. The same move for
  `viewImages` (`VIEW_IMAGES_READING_LINE` is its platform note) and `readDocuments` ("more of one document",
  `AgentDriveDocumentsMcpResponseDto::addGuidanceLine()`). `showFiles` stays untrusted: a drive's file names may come
  from third parties.
- **Fixed: the repeat of a read whose result was removed.** An identical read in the same turn after its earlier result
  was removed by the screening got the removal notice as "the same result again". It now gets
  `AgentRepeatedToolCallCheck::REPEAT_OF_REMOVED_RESULT_NOTICE`: the call completed, only its returned text was removed,
  what it did (a card it wrote) happened, do not call it again. The call is still not run again (a read returns the
  same text, a card tool would write its card twice). A repeat while the earlier result's screening is still `pending`
  re-reads that verdict once (one primary-key query); still `pending`, it gets a pointer to the earlier row without its
  text (`AgentRepeatedToolCallCheck::REPEAT_WHILE_SCREENING_PENDING_NOTICE`). Before, it got a full copy of the earlier
  text in a row that is never screened, so a later removal of the original left the text in the copy.
- **Fixed: "reply continue" after finished work.** The template report of a run a safety brake stopped (the step or
  the cost budget, `AgentRunReport::SAFETY_BRAKE_STOP_REASONS`) asked the owner to reply "continue" also when the task
  plan owed nothing. Such a run now gets the closing message (`AgentRunReport::toClosingMessageText()`) when
  `deliversClosingMessage()` holds: the plan owes nothing (`endsWithoutOwedWork()`: all done, the rest blocked or not
  applicable, or open only on the owner's answer to its widget), it was written in the current turn
  (`$taskPlanWasUpdatedInCurrentTurn`) and the stop is a safety brake (`stoppedOnSafetyBrake()`). Its first line:
  "The task is done.", "The task is done as far as I could take it." (a blocked item), "Nothing of the plan could be
  done." (no item done; no "Done: 0 of N" line) or "I am waiting for your answer above." (an item waits for the
  owner's widget answer; not counted as done); then what was saved, `Done: %done% of %total% step.` (plural wording
  `Done: %done% of %total% steps.` as the key's MANY value) and the blocked and not-applicable items with their
  reasons; no stop reason, no "continue". Its row carries `OWNER_REPORT_WITH_QUESTION`
  (`AgentRunReport::getChatMessageSignalSource()`, as the budget closing step's text on a done plan): the owner's next
  row is a real reply, not a "continue after pause". A finished plan of an EARLIER request, a provider error, the
  monthly AI budget, a run that ended unexpectedly and the stall or repeat give-up keep the report with its reason, as
  do a conversation without a plan and a plan with owed items. New translation keys: `The task is done.`, `The task is
  done as far as I could take it.`, `Nothing of the plan could be done.`, `I am waiting for your answer above.` and
  `Done: %done% of %total% step.`. New: `AgentRunTerminalReport::composeRunReport()`, `composeReplyWithoutTaskPlan()`,
  `composeChatMessageSignalSource()`.
- **Changed: a report that hands the turn to the owner counts as the run's report.**
  `AIConversationMessage::OWNER_REPORT_CONTENT_SIGNAL_SOURCES` (`OWNER_REPORT`, `OWNER_REPORT_WITH_QUESTION`) is what
  `AIConversationMessages::getNewestOwnerReportMessage()`, `getNewestOwnerReportWithContentForRun()` and
  `AIConversationMessagesService::findOwnerReportsOfCurrentRun()` read: the late delivery never appends a second report
  beside a closing message, and the e-mail body reads it. The budget closing step's text with
  `OWNER_REPORT_WITH_QUESTION` is now the report body as `BODY_SOURCE_OWNER_REPORT_MESSAGE` (the same text as before,
  which came in as the final assistant text). The "continue after pause" note still reads `OWNER_REPORT` alone.
- **Fixed: advice to the model inside screened READ results.** The tool-result screening reads the whole result of an
  untrusted read without marked passages and scored the platform's own advice as an instruction aimed at an AI. Moved
  into the platform note, the result keeps the fact: `findFiles` (the mount-name hint, "check those hits yourself" →
  `AgentDriveFindService::UNAPPLIED_FILTERS_GUIDANCE_LINE`, "Not searchable here: …" →
  `PLACES_WITHOUT_SEARCH_GUIDANCE_LINE`), `listFiles` (`more: cursor "<x>"`,
  `AgentDriveFilesMcpResponseDto::NEXT_PAGE_GUIDANCE_LINE`), `viewImages` (`<path> NOT shown.`, the reason in the
  note), `listConnections` (`lowerLevelNote` states the reason and "What helps: …";
  `AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE`, `STAGE_RECIPIENTS_GUIDANCE_LINE`),
  `searchThisConversation` (`AgentConversationSearchThisMcpResponseDto::NO_MATCH_GUIDANCE_LINE`,
  `SEARCH_FAILED_GUIDANCE_LINE`) and `searchConversations` without a match
  (`AgentConversationsSearchMcpResponseDto::NO_MATCH_GUIDANCE_LINE`). A result of `Agent.UI` that holds server lines
  only (a refusal, a client that did not answer, a cap) declares its call trusted
  (`AgentUIToolResponseDto::isTrustedContent()`, `TRUSTED_OUTCOME_PATTERN`); such a call no longer counts as an
  untrusted read for the write gate after an untrusted read. A result with the client's screen text or a picture keeps
  its trust as before. The texts of `AgentConnectionsService::explainLowerLevel()` changed ("Tell the owner exactly
  this" is gone): they are host-visible, because the admin connection endpoints (`AdminAgentConnectionsTrait`, the
  list and the single connection, both through `AgentConnectionsOverviewMCPPackage::summarize()`) answer the same
  `lowerLevelNote`; a host that shows or compares them updates its expectation. `stageRecipientNote` of
  `listConnections` ends on "Drafts are never limited." (the drafting advice is `STAGE_RECIPIENTS_GUIDANCE_LINE`).
- **Documented: `AgentDriveFindRequest::$pathInMount` may be a reference.** With `in: drive/<id>` (or another reference)
  `findFiles` passes the reference itself, not a path, and a bare `drive/<id>` goes to the own drive's mount (else the
  first) without a lookup. A finder that supports `in` resolves the reference to its folder itself and names one it
  does not know in `AgentDriveFindResult::$unappliedFilters`. No behaviour change.

## 0.23.0

- **Added: whole folders attached to a message.** `AttachedFile.isFolder` (optional, `./widgets`): a folder reference
  (`drive/<folderId>`) the owner attached; `readAttachedFiles` keeps it and never marks a folder as a picture, the chip
  shows a folder icon and reads no thumbnail. `AttachedFilesConversationWidget` (backend) and the agent skill
  `Agent.Files` tell the agent that a reference may be a folder: list it with `listFiles` (`path`) or search it with
  `findFiles` (`in`). A file without the flag is unchanged.
- **BREAKING (web): new icon name `folder`** in `AGENTS_ICON_NAMES` / `AgentsIconName`, drawn by the package default.
  A host whose `Icon` replacement maps every name exhaustively (`Record<AgentsIconName, …>`) no longer compiles until it
  maps `folder`; a host with a fallback for unknown names needs nothing.

## 0.22.5

- **Added: files pasted into the chat input** (`./chat`). New optional prop `ConversationMessageInput.onFilesPasted`
  (forwarded as `onInputFilesPasted` by `ConversationView` and `AgentChatController`): a paste of files (⌘ / Ctrl+V of a
  screenshot, of copied pictures, of files copied in the file manager, several at once) hands the files to the host,
  which attaches them as it attaches dropped or picked ones, and puts no text into the input. A copy out of an office
  program or a web page (text together with a picture of it) stays text. A pasted folder arrives as a name in
  `unreadableNames` (a browser hands over no folder content on a paste) for the host to explain: every pasted file
  without a type is probed by reading its first byte, a failed read marks a folder (a folder's size says nothing on
  APFS). New type `PastedFiles`.
  The reading is a dependency-free module of the chat entry (`pasted-files.ts`), the paste half of the admin UI's file
  intake (the chat loads no optional peer). Without the prop a paste stays text only, as before.

## 0.22.4

- **Changed: the voice answer token and the OAuth connect state are purpose JWTs of Core** (`JWTPayload` with a
  purpose, Core's signed-token standard). The answer token of a ring is a JWT of the purpose `agents.voice.answer`
  that names the call (claim `callId`) and expires at the ring deadline; the state of an OAuth connect or reconsent is
  a JWT of the purpose `agents.connection-oauth`. Both keys are derived from `JWT_HASH_KEY`; `APP_SECRET` is no longer
  used for answer tokens. The refusals are unchanged (`400 invalid_answer_token`, `410 ring_expired`; "The connect link
  is invalid or expired"). Removed: the protected `AgentVoiceRingService::getAnswerTokenSecret()` and
  `buildAnswerTokenHmac()`; `ANSWER_TOKEN_PURPOSE` now holds the JWT purpose; `AgentConnectionConnectsService::STATE_PURPOSE`
  is deprecated and no longer written or read (`STATE_JWT_PURPOSE` is the purpose).
  Host steps:
  - Update `mgamadeus/ddd` to 3.59.0 or later.
  - Set `JWT_HASH_KEY` to a secret of at least 16 characters, never a public key; otherwise minting and reading the
    tokens fail with a configuration error.
  - A same-path subclass of `AgentVoiceRingService` that overrides `getAnswerTokenSecret()` or `buildAnswerTokenHmac()`
    deletes the override: it is no longer called, the key comes from `JWT_HASH_KEY`. Host code that checked the
    state's `purpose` claim against `STATE_PURPOSE` reads the state with
    `JWTPayload::getParametersFromJWT($state, AgentConnectionConnectsService::STATE_JWT_PURPOSE)` instead.
  - Expect in-flight tokens to fail once at the switch: a ring that is ringing (at most its ring length) answers
    `invalid_answer_token`, and an OAuth connect in flight (at most 15 minutes) fails with "The connect link is invalid
    or expired"; start it again.

## 0.22.3

- **Added: `copyFiles` with several targets under one consent step.** The optional argument `copies`
  (`[{paths, to}, …]`, `AgentDriveCopyOrders`) replaces `paths` + `to` for a copy into several folders; the single form
  is unchanged. At most 10 targets (`AgentFileTransfersService::MAXIMUM_COPY_TARGETS`), at most 50 files and empty
  folders over all targets together. The targets that need the owner's yes share ONE consent step, which lists each
  place with its space, its file count and who sees it (new server messages
  `COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE`, `COPY_FILES_SEVERAL_TARGETS_CONSEQUENCE_LINE_MESSAGE` in
  `i18n/server-messages.json`; one such target reads as before); targets without a yes are copied right away. The
  answer carries one result per target (`AgentDriveFilesMcpResponseDto::$targets`, `AgentDriveCopyTargetResult`); a
  failing target never stops the others: a target refused while planning is `REFUSED`, an internal error while planning,
  in the save precheck or while copying makes that target `FAILED` (reported through the issues log). Entries that name
  the same target (after normalisation) are merged into one target with the paths of all of them, copied once; the cap
  of 50 counts the merged target. The yes is used, never released, when a copy under it was tried and its outcome is
  not "the store wrote nothing" (a failed copy included). A step refused for this run (under a mandate, or not covered
  by a schedule's order) makes its targets `REFUSED` with the reason, never `WAITING_FOR_OWNER`, and the note asks for no
  new call. A stored step carries only the targets under it, so the owner's
  click never copies the other targets again. Host steps: a host that translates the package's server messages
  translates the two new keys; the consent widget keeps its payload (no change for a host renderer).
- **Fixed (evaluation, judged flavor):** `expect.stateAfterRun` runs whole in the judged flavor too (before only its
  cleanup ran): a missed field fails the judged row whatever the judge said (`AgentEvalCaseRow::buildForJudgedRun()`
  takes the failures of the check). Host step: a judged case or suite whose `stateAfterRun` was not met passed before
  on the judge's PASS and fails now; run the judged suites once and fix the case or the agent.
- **Fixed (evaluation, judged flavor):** a case whose `followUpPrompts` click a shown step leaves its steps to the
  script: the simulated owner never answers or clicks one (its transcript shows such a step without buttons, a click it
  writes is not sent), and a scripted click waits until a step waits for it (the driver answers the turns before). A
  scripted click no step was ever shown for fails the case. Host steps: a host with its own
  `config/app/AI/Prompts/AI/Agent/Evaluation/Driver.md` copies the new rule "A STEP THE TEST SCRIPT CLICKS" from the
  package's file. A judged case with a scripted click no longer sends it in its slot: until a step waits, the driver
  answers (more turns, other transcripts and costs; a case that failed because its click came too early may pass now),
  and the driver's own clicks are dropped in such a case — a case that relied on the driver clicking a second step
  scripts that click too.

## 0.22.2

- **Changed (schema):** `agentSpaceId` is indexed on `AgentBackgroundJob`, `AIConversationWorkedSubject` and `AIConversationFileChange` (reads by space, e.g. a host's purge of a space, no longer scan the table). Upgrade: three additive single-column indexes on `agentSpaceId` (tables `AgentBackgroundJobs`, `AIConversationWorkedSubjects`, `AIConversationFileChanges`), applied through the host's schema diff; no column changes, no model regeneration, and the code works before and after the indexes exist. A host whose same-path subclass redeclares `agentSpaceId` on one of these entities copies the `#[DatabaseIndex(indexType: DatabaseIndex::TYPE_INDEX)]` line.

## 0.22.1

- **Fixed:** the agent asked with `askOwner` before a tool that shows its own confirmation step and then did not call the tool (`copyFiles` into a space that asks for a yes). The `copyFiles` description now says the call itself shows the owner the step (call it with the whole order, never askOwner before it), and rule 7 of `Agentic.md` names the exception. A host with its own `Agentic.md` copies the added sentence into its
  rule on closed questions: "Not before a tool that shows the owner its own confirmation step (a copy into a shared
  space, a send): call that tool with the whole order; its step is the question."

- **Added: routing texts when tools are not offered.** The skill frontmatter key `whenToolsNotOffered` is a list of
  entries `{tools: [...], shortDescription?, decisionCriteria?, description?}`; the first entry none of whose tools the
  application offers (`capabilityLevelCeilings` applied, unbound packages offer nothing) replaces the keys it carries
  (`AISkillToolsNotOfferedVariants`, `AISkillsService::applyToolsNotOfferedVariant()`, run in `getAISkillByName()`).
  The catalog, the sub-skill lines, the decision model and a host's lint of the effective skill read the replaced
  values; without a ceiling nothing changes. The skill-file lint checks the shape and holds `decisionCriteria` to one
  line of `AISkill::MAX_DECISION_CRITERIA_CHARS` (200). The connection skills use it: Documents, Calendar and
  Agent.Files under READ and DRAFT; Chat under every ceiling below SEND_WITH_APPROVAL; Mail under READ (read only) and
  DRAFT to DELETE_WITH_APPROVAL (drafts, no send); Contacts under READ and DRAFT (read only) and WRITE_WITH_APPROVAL
  (no merge, no delete); Files under WRITE_WITH_APPROVAL (below it the skill has no tool and is not offered). Nothing
  to do without `capabilityLevelCeilings`. A host with a ceiling and its own copy of `Agent/Files.md` or of
  `Agent/Connections/{Documents,Calendar,Chat,Mail,Contacts,Files}.md` (same path under `config/app/AI/Skills/`) copies
  the `whenToolsNotOffered` block of the package file into its frontmatter; its own `decisionCriteria`,
  `shortDescription` or `description` wording goes into the entries.

## 0.22.0

- **Host steps.** Nothing breaks for a host without `capabilityLevelCeilings`, an override of `resolveDrivePath()` or
  a connection package of its own; otherwise:
  - a subclass that overrides `AgentDriveStoresService::resolveDrivePath()` adds the third parameter
    `?AgentToolCallProvenance $callProvenance = null` (PHP refuses the narrower signature) and passes it on;
  - an application's own connection package (a subclass of `AgentConnectionsBaseMCPPackage`) declares each tool with
    `#[AgentConnectionToolOperation(...)]`; a tool without the declaration stays offered under every ceiling and is
    refused only at run time, as before;
  - a host lint that reads the raw skill files reads `AISkillsService::getAISkillByName()` instead (the rendered
    text, `ifToolOffered` passages decided);
  - a tool overlay that hid connection tools above the ceiling by requiring a right nobody holds can be removed.
- **Modules.** ddd-agent-sandbox needs its conflict patch for this release (its `conflict` excludes
  `mgamadeus/ddd-agents >=0.22.0`); update both together.
- **Added: named mounts — a space the call names but did not mount.** `AgentDriveStoresService::resolveDrivePath()`
  takes the call (`?AgentToolCallProvenance $callProvenance = null`, third parameter) and, before it refuses
  `drivespaces/<name>/…` with "names no mounted space", asks the stores through the new optional port
  `AgentDriveNamedMountFinder::findNamedMountOfCall($callProvenance, $mountName): ?AgentDriveMount`
  (`AgentDriveStoresService::findNamedMountOfCall()`): the first mount answered joins the call's mounts for the rest of
  the tool call and the path resolves against it. Every drive tool passes the call (`listFiles`, `findFiles` `in` and
  its folder expansion, `copyFiles` target, sources and folder children, `showFiles`, the read and view tools). In an
  evaluation case's workspace a found mount is read-only unless the case's `writableMounts` name it; the write tools
  apply `getEffectiveWriteMode()` as for any mount. The port is no part of `AgentDriveStore` (a store of an older
  package keeps loading); a store is asked when it has the method, declared through the interface or not.
  `FileSourcesAgentDriveStoreService` answers null. A host subclass that overrides `resolveDrivePath()` adds the
  optional third parameter.

- **Added: skill passages gated on an offered tool.** A skill file wraps a passage in
  `<!-- ifToolOffered: toolA, toolB --> … <!-- else --> … <!-- endif -->` (else optional, blocks nest, a marker alone on
  its line is removed with the line, one inside a line alone). `AISkillsService::renderToolGatedPassages()`
  (`AISkillToolGatedPassages`) decides it in `getAISkillByName()` after the persona step, against the tools the
  application offers (`findOfferedToolNamesAmong()`: bound packages, the application-wide `capabilityLevelCeilings`
  applied; flags and rights not). The instruction the model reads and the text a host's lint reads are the same. The
  skill-file lint reports markers that do not fit. Without a ceiling the texts are unchanged.
- **Changed: the connection skills name no tool the ceiling hides.** Agent.Connections.Documents (edit, create,
  comment; under a FILES READ ceiling: "Files in a connected drive are read, never changed or commented."),
  Agent.Connections.Files (trash), Mail (send; else drafts only; else read only), Calendar (create), Contacts (writes,
  merge and delete), Chat (post), Overview (the `sendMail` sentence) and Agent.Files (a result as a new Google Sheet or
  Doc) gate their passages. Nothing to do for an application; a host lint that read the raw skill files reads
  `getAISkillByName()` instead.
- **Changed: a connection tool above the application's ceiling is not offered.** A tool of a connection package
  declares its operation with `#[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_*)]` (every tool of
  Mail, Calendar, Contacts, Files, Documents and Chat does); its needed level is
  `AgentConnectionPermission::levelNeededFor()` of that operation, the same mapping the runtime check refuses with.
  When the needed level is above the application-wide `capabilityLevelCeilings` of its capability (no provider),
  `ToolDefinitions::forPackages()` leaves the tool out: it is in no tool list, no skill's tool line, no `load_tool`
  catalog and no "Capabilities restricted for this user" line. A skill left without tools (`Agent.Connections.Files`
  under `FILES => READ`) is neither offered (`AISkills::filterByCapabilityLevelCeilings()`, offer step
  `capabilityLevelCeilings`) nor listed as restricted. A ceiling of one adapter
  (`adapters.<PROVIDER>.capabilityLevelCeilings`) differs per connection and keeps the tools offered (refused at run
  time, as before). Without a ceiling nothing changes. A host that hid such tools with a tool overlay requiring a right
  nobody holds can remove that overlay. A connection step above its tool's declaration throws a `LogicException`
  before it runs (`AgentConnectionsBaseMCPPackage::requireOperationWithinToolDeclaration()`); an application's own
  connection package declares its tools the same way. `ToolDefinitions::forPackages(..., applyCapabilityLevelCeilings: false)`
  gives the full catalog (surface documents, tool-call comparisons).
- **Added: eval requirement `usableAgentConnection`.** A case with `requires: ["usableAgentConnection"]`
  (`AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION`) is not applicable, reason `connectionNotAvailable`
  (`AgentEvalNotApplicableReason::REASON_CONNECTION_NOT_AVAILABLE`), when the scope's owner has no usable connection
  in the case's agent space, instead of failing. Checked by the runner after the application's
  `findUnmetRequirementDetails()` (a reason the application gives for the same name wins).

## 0.21.6

- **Fixed:** `findFiles` put its own next steps ("Next, in ONE round: readDocument …", "To show them: showFiles …") and compute hints into the result, where the injection screening read them as instructions to an assistant and could remove a clean result (one eval run: a five-line price list removed at 0.88). They now go into the platform note beside the result, which is not screened. A flagged result's screened text is logged at DEBUG (`[AgentToolResultScreening] flagged text`, `AgentToolResultScreeningService::FLAGGED_TEXT_TRACE_CHARACTERS`).
- **Added (web):** entry `@mgamadeus/ddd-agents/connections/pure`: the connection request builders (`buildAgentConnectionsRequests`, `AgentConnectionsRequest`, `AgentConnectionsRequests`), wire types, values and pure rules and the OAuth return helpers, importing no package at all (type-only imports included), for a host without `@mgamadeus/ddd-admin-ui`. The builders moved to a module of their own; `./admin` and `./admin/connections-api` export the same bindings, unchanged.
- **Added (web):** `./widgets` exports `parseDriveDateTimeMs` (milliseconds of an offsetless UTC `Y-m-d H:i:s` or ISO date-time, `null` otherwise).
- **Added (web):** `FilePreviewSource.readPictureUrl` receives a fourth argument `context: FilePreviewReadContext` with `agentSpaceKey`, the conversation's agent space (the chat's, else the active one; absent when none); sources written for three arguments keep working. New: `FilePreviewReadContext` (root and `./widgets`), `useFilePreviewAgentSpaceKey`, `useFilePictureUrl(reference, variant, { agentSpaceKey? })`.
- **Added:** `app:agent:connections:seed-fake --status=EXPIRED|PAUSED|ERROR` (default `CONNECTED`): the status is set last, after levels, release and drive roots, so an eval case of an expired or paused connection needs no hand-set row.
- **Added:** `AgentDriveMounts::$omissionNotes` / `addOmissionNote()`: a drive store names a place the call does not mount and why; `AgentDriveStoresService::findMountsOfCall()` keeps the notes of every store, and `listFiles` (and a `findFiles` that found nothing) gives them to the model as `Not mounted here: …` in the platform note beside the result. `listFiles` puts its compute hint there too (`AgentDriveFilesMcpResponseDto::addGuidanceLine()`), so neither is read by the injection screening.

## 0.21.5

- **Changed:** a document named as the source ("laut Teilnehmerliste", "according to the price list") wins over records whose words match: the base rules (`Agentic.md`, section "The customer's own records") have the agent search the files first and answer from the file, and the decision criterion of Agent.Files names "Laut <named list or file>: read that file, even if records match".
- **Added:** `AI.documents` `ocrLanguages` (`AgentDocumentSettings::$ocrLanguages`, e.g. `['deu', 'eng']` → `tesseract -l deu+eng`): a scanned German or Romanian PDF is read with its language; each language is installed in the worker image (`tesseract-ocr-deu`). Empty = tesseract's default, as before. `AgentDocumentTextExtractionService::buildOcrArguments()`. The cached text is kept per language set; the installation check `documentTools` warns (`tesseract:<lang>`) for a configured language `tesseract --list-langs` does not name.

## 0.21.4

- **Added: seam `AdminAgentConnectionsTrait::isProviderOffered()`**: the providers a mounted controller offers — the
  list's `connectableProviders`, the OAuth start, a reconsent (by the connection's own provider), the IMAP and the
  Slack bot connect (default every configured one; otherwise 400 `provider_not_offered`).
- **Fixed: a reconsent without levels failed on a level stored above today's limit.** The current levels it asks
  again are lowered to `findHighestAllowedLevel()`; a capability allowed only at OFF is left out.
- **Changed: `Agent.Files` is chosen for a fact a named file states.** Its `decisionCriteria` now name a figure or
  fact a named document states ("laut Preisliste", a list someone keeps as a file): the model reads that file instead
  of answering from a host skill's database rows.

## 0.21.3

- **Added: seam `AdminAgentConnectionsTrait::resolveConnectShareTarget()`** (returns `AgentConnectionShareTarget`):
  the visibility and target space of a new OAuth connect; a host fixes the target, creates the space first or refuses
  the start without redeclaring `startAgentConnectionOAuth()`.
- **Changed: a reconsent of a disconnected connection is refused** (409 `connection_revoked`), and a reconsent
  without `requestedLevels` asks again for the connection's current levels above OFF instead of asking for nothing
  (400 when it has none; `AgentConnectionConnectsService::startOAuthReconsent()`).
- **Added: `AgentConnectionsService::findAddressesOfConnection()` / `findAccountLinksOfConnection()`**; the connection
  detail reads through them (the trait's `findRowsOfConnection()` is deprecated).
- **Fixed: a PHP notice "Only variables should be passed by reference" in every connection detail** (`allowedLevels`).

## 0.21.2

- **Added: an eval case keeps chosen drive mounts writable.** The case key `writableMounts` (patterns of mount names
  or space keys, `*` wildcard; `AgentEvalCase::getWritableMountNamePatterns()`) travels as
  `RunSettings::$writableMountNamePatterns` (inherited by sub-agents) and is asked with
  `AgentToolCallProvenance::isMountWritableInEvalWorkspace()`. A drive store that mounts every further space
  read-only in a case's workspace keeps the named ones writable (ddd-clouddrive 0.12.4); the audience's write lock
  and the rule that an eval never reaches a real provider still apply.

## 0.21.1

- **Added: values that are no secret can be committed.** `AI.agentConnections` `publicBaseUrl` and
  `adapters.GOOGLE.clientId` win over their environment variables (which stay the fallback); `oAuthCallbackPath`
  (`AgentConnectionsConfiguration::getOAuthCallbackPath()`, one `%s` for the provider) names the callback path when the
  application mounts the connection routes under another prefix. Seam `AdminAgentConnectionsTrait::buildOAuthCallbackReturnUrl()`:
  where the browser lands after the consent.
- **Added: the files per `AttachedFiles` block are limited.** `AI.fileSources` `attachedFiles.maxFiles` (default 12,
  at most 50); the start and message routes refuse a message with more (400,
  `AttachedFilesConversationWidget::requireAttachedFilesWithinLimit()`), and the composer takes no more (web
  environment `attachedFilesMax`, `getAttachedFilesMax()`).
- **Fixed: a signal source of a module or the application that owes no work kept the agent shown as working.** The
  web names such sources through the environment (`furtherSignalSourcesThatOweNoWork`) or
  `registerSignalSourcesThatOweNoWork()` (`@mgamadeus/ddd-agents/chat`); activity, turn initiators and the unanswered
  walk ask `isSignalSourceThatOwesNoWork()`.
- **Added: `@mgamadeus/ddd-agents/admin/connections-api`**, the connections without their screens: the api
  (`createAgentConnectionsApi`), the wire types, the values and pure rules (now in `agent-connection-values.ts`,
  re-exported by `agent-connection-format.ts`) and the OAuth return helpers. It loads only
  `@mgamadeus/ddd-admin-ui/logic/pure` and loads in Node.
- **Not yet: pictures in an owner message reach the model only through a tool result** (`viewImages`); handing them
  to the model with the message itself is planned for a later minor.

## 0.21.0

- **Breaking: a release or share that names nothing releases nothing.** `releaseToAgentSpace()` (`POST
  connections/{id}/release`) without `capabilityCeilings`, or with ceilings that leave every capability OFF, is refused
  (400) instead of releasing every capability at READ; a capability the ceilings do not name stays OFF there.
  `setVisibility()` AGENT_SPACE (`POST connections/{id}/settings`) needs `sharedCapabilities` (null or an empty list is
  refused). A share chosen at an OAuth connect releases the capabilities picked at the start (`capabilities`) that the
  grant covers, each at READ. **For applications:** a client that releases or shares names what the space gets; the
  package's screens already do (the IMAP connect now sends `sharedCapabilities: ["MAIL"]`).
- **Added: the application's highest level per capability.** `AI.agentConnections` `capabilityLevelCeilings`
  (capability => level, OFF = not offered), lowered further per adapter by `adapters.<PROVIDER>.capabilityLevelCeilings`
  (`AgentConnectionsConfiguration::getCapabilityLevelCeiling()`). Enforced on connect (a capability not offered is not
  asked for), reconsent and `setLevel()` (a level above it is refused: `requireLevelAllowed()`), on every release and
  share (ceilings lowered: `capCeilingsToAllowedLevels()`), on initial levels (`ensurePermissions()`), and at read time
  for a level stored before the limit (`getEffectiveLevel()`). A host with a rule per account or ownership overrides
  `AgentConnectionsService::findHighestAllowedLevel()`. When the limit is why a level is lower, `explainLowerLevel()`
  says so (no setting raises it). The detail response carries `allowedLevels`; the level choices of
  the connection drawer and the drive scope dialog offer nothing above it.
- **Added: seams of the connection routes** (`AdminAgentConnectionsTrait`, protected): `resolveConnectCapabilities()`,
  `resolveReconsentLevelRequests()`, `buildReleaseCeilings()`, `resolveSharedCapabilities()`. A host changes one rule
  without copying the action (a class method replaces the trait method together with its route).
- **Fixed: a `findFiles` answer without hits was removed as an injection.** Its guidance ("Nothing found: … say so and
  stop searching", the end line of every answer, the continuation hint) is now the platform note
  (`AgentDriveFindAnswer::$guidanceLines`, `AgentDriveFindMcpResponseDto::buildPlatformNoteForModel()`), outside the
  screened result; the result keeps only places, hits and what was left out.
- **Added: membership in bulk.** HOST HOOK `AgentConnectionsService::findMemberAgentSpaceIds(accountId, agentSpaceIds)`
  (default: `isAccountMemberOfAgentSpace()` per space); the list of usable connections and the access of a connection
  ask it once instead of once per released space. A host whose membership is one query overrides it.
- **Added: `app:agent:connections:seed-fake --agentSpaceId=<id> [--releaseLevel=<level>]`** releases the seeded FAKE
  connection to a space (every capability at most at the release level, default `--level`); the seeded levels never
  exceed what the application allows.
- **Fixed: `viewImages` refuses a picture whose facts name more pixels than `viewImages.maxSourcePixels` before a byte
  is read** (`AgentFilePicturesService::requireSourcePixelsWithinCap()`), for every file source; the decoder still
  checks the measured size after the read.
- **Changed: the skill `Agent.Files` loads with an `AttachedFiles` block** (`preloadOnWidgetTypes`) and says how to use
  attached files; it no longer names the tools of connected Google documents (it points to
  Agent.Connections.Documents), so a host that binds no such tool passes its skill check.
- **Changed (tests): a class-wide hide of a module class reaches the application's subclass** (the framework reads the
  hides of every parent class); the test that recorded the former behaviour asserts the current one.

## 0.20.0

- **Changed: a drive root released to a space works there by itself, files only.** Until now a root released to a
  space was used there only once the whole connection was shared with that space too, which shared mail, calendar
  and contacts as well. Now `releaseRootToAgentSpace()` (`POST driveRoots/{id}/releases`) gives a space the
  connection is not shared with a release for its released roots only: FILES alone at `filesLevel` (new, optional;
  default READ, never above the connection's own FILES level), one folder line per released root, nothing else
  (`AgentConnectionRelease::isDriveRootsOnly()`, boundary kind `DRIVE_ROOTS_ONLY`, kept in step by
  `AgentConnectionDriveReleasesService::syncDriveRootsOnlyRelease()`). It goes with the last root; a share of the whole
  connection replaces it. It is no share: `getVisibility()` stays OWNER_ONLY, and "only for me" ends the whole shares
  but keeps the released roots (taken back one by one; in a space whose whole share it ends, their release for
  the roots is written again at FILES READ). A connection whose own FILES level is OFF gets no such release. Stored as JSON in the existing release columns: no schema change. **For applications:**
  a root released before 0.20.0 to a space without the connection starts working there with the next root release to
  that space or the screen's "put it in effect" (nothing changes by itself).
- **Changed: sharing a connection names what the space gets.** `POST connections/{id}/settings` takes
  `sharedCapabilities` (with `visibility` AGENT_SPACE; each at most READ, an empty list is refused; left out keeps the
  old default, every capability at most READ). The sharing dialog and the levels drawer list the connection's
  capabilities with none ticked and save only when one is; with Files ticked they name the folders that go along. The
  drive dialog shares Files alone.
- **Changed (screen):** a root's release chip says "files only" for a space with its released folders only, and
  "not in effect yet" with the action "Put it in effect, files only" where the space has neither; the release dialog
  asks for the Files level when the space does not have the connection. The drive answer adds
  `driveRootsOnlyAgentSpaceIds`; `connectionAgentSpaceIds` lists whole shares only.

## 0.19.0

- **New: a list tool lets the agent sort on a property it does not filter on, and search a part of a text property.**
  `#[MCPExposedSortProperties('name')]` beside `#[MCPExposedFilterProperties]`: the property is listed under the
  tool's `orderBy` ("Sortable properties") and accepted there, still refused in `filters`; the model stops spending a
  call to learn that it cannot sort a list by name. `#[MCPContainsFilterProperties('city')]`: the property is marked
  "contains: `city eq '*text*'`" in the tool's `filters` list (the framework's `*` wildcard, a LIKE without a fulltext
  index), and the executor refuses a `*` on every other property of that tool, naming the ones that take it — per
  property, since a leading wildcard reads the whole table. A tool without the attributes behaves as before. A subclass
  that overrides `MCPToolExecutorService::refusePropertyNamesOutsideExposedFilterProperties()` takes its new optional
  parameters (the sort-only properties and the sorted names).

## 0.18.0

- **New: an evaluation case clicks the step the agent showed for confirmation.** Since the confirmation in the chat is
  a step with a button (widget OwnerStepConfirmation), a typed yes runs nothing, and no case with an owner confirmation
  could pass. A `followUpPrompts` entry `{"ownerStep": "run"}` or `{"ownerStep": "discard"}` (short form
  `"[[ownerStep:run]]"`, `"[[ownerStep:discard]]"`; `AgentEvalFollowUp`) clicks the newest open step through
  `AgentStepConfirmationsService::execute()` / `discard()` under the evaluation owner, with every check of the button,
  and the runner drives the turn that answers it in its own process (no worker resume). A click that clicks nothing
  fails the case with its reason, in the deterministic run (`AgentEvalRunOutcome::getRunFailures()`, read by
  `app:agent:eval-tools`) and as a deterministic gate of the judged run; a run step's outcome stands on the tool call
  that stored it, so `tool`, `status` and `resultContains` read what the confirmed call did
  (`AgentEvalOwnerStepClicks`, `AgentEvalOwnerStepClick`, `AgentEvalShownOwnerSteps`, `AgentEvalShownOwnerStep`).
  The judged run's simulated owner sees the step with its buttons and clicks it by answering `[[ownerStep:run]]`; an
  application with its own `config/app/AI/Prompts/AI/Agent/Evaluation/Driver.md` adds that rule from the package's.
- **New:** `AIConversationTurnSignalsService::injectSignal(…, resumesConversation: false)` and
  `AgentStepConfirmationsService::execute()` / `discard()` with `resumesConversation: false` write the signal without
  a resume, for a caller that drives the next turn itself. A subclass that overrides one of the three adds the
  parameter.
- **Fixed:** after an inline evaluation turn, the signals that waited for a running turn when it started are marked
  read (`AgentEvalRunnerService::markSignalsReadThatWaitedBeforeTheInlineTurn()`): the inline turn holds no run claim,
  so they stayed waiting and the next claimed turn answered them again.
- Hosts that built the click themselves (a resume-hold middleware, a click trait on the runners) remove it.

## 0.17.2

Needs `mgamadeus/ddd` ^3.57.0 (`QueryOptionsSyntaxScope`).

- **Changed: the QueryOptions grammar in the model's context covers only what the loaded tools show.** The block
  (`QUERY_OPTIONS_SYNTAX`) used to carry all four families with fulltext and dot-notation examples whenever a loaded
  skill had any QueryOptions tool (about 1,700 tokens per turn). It now leaves out a family every tool hides
  (`#[MCPHiddenQueryOptions]`), shows `ft` / `fb` and score ordering only when an offered filter property supports
  fulltext, and dot-notation only when an offered property is a relation path or a tool shows `expand`. For list tools
  with filters and orderBy only it is about 40 % of the old block, and the model stops writing `name fb …` or
  `relation.field ft …` filters its tools cannot take. New: `MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage()`,
  `MCPSchema::getQueryOptionsSyntaxScope()`, `markQueryOptionsFamilyShown()`, `markFilterFeaturesShown()`,
  `AgentModelInput::findQueryOptionsSyntaxScopeOfSkills()`; `buildQueryOptionsSyntaxText()` takes the scope. Under
  append-only loading an appended skill adds a block only when it needs more than the epoch showed. The system content
  of a conversation with QueryOptions tools changes once with the deploy (one uncached call).

## 0.17.1

- **Fixed: the rename field of a connection card was about one character wide.** The field sat in a wrapping row with
  no minimum width, so Save and Cancel took the room. It now takes the width of the line, at least 12rem and never
  below 10rem (`AgentConnectionName`); on a narrow card Save and Cancel wrap below it, the menu stays at the top right.
  The whole name is selected when the field opens; Enter saves, Escape cancels (as before).
- **Fixed: an empty `dateLocale` (or `locale`, `timeZone`) in the owner settings broke the chat's times.** The chat
  took `dateLocale ?? locale`, so an empty string reached `Intl` and threw "Invalid language tag". An empty value now
  falls back like a missing one (`createMessageTimeFormat()`, the drive file card's date and size).

## 0.17.0

- **Changed: the `ComposedView` node schema is split per package.** `ComposedViewNodeSchemaParts` decides by the
  package that declares a type: its first declaring class below `DDD\` lies below a prefix an installed module owns
  (`DDDModule::getOwnedNamespaces()`, longest prefix; modules from `DDDModules::getModuleClasses()`). The module's
  schema (`composed-node-schema.json`) holds only the types `AgentsModule` owns, plus — the rule for unowned framework
  classes, `ComposedViewNodeSchemaParts::OWNER_OF_UNOWNED_FRAMEWORK_TYPES` — every type of a class below `DDD\` no
  module owns (Core's base types). Its content is unchanged. New `buildPackageSchemaPart($moduleClass)` /
  `buildPackageSchemaPartJson()` build a sister package's part in the form of the application's part (`version`,
  `generatedBy`, the five type sections), committed by that package as `web/src/composed-node-schema-part.json`
  (`ComposedViewNodeSchemaFilePaths::PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH`, `findPackageRootDirectory()`,
  `findPackageSchemaPartFilePath()`). Also new: `findModuleClasses()`, `findOwningModuleClass()`,
  `findDeclaringFrameworkClass()`, `findDeclaringModuleClass()`, `declaresTypes()`, `TYPE_SECTIONS`. Signature change:
  `filterEntriesByDeclaringSide()` and `filterTypesByDeclaringSide()` take the declaring module class (null = the
  application) and the module list instead of `bool $keepModuleTypes`. Fixes `app:agent:export-composed-view-node-schema`
  (also `--check`) failing in every host with `mgamadeus/ddd-clouddrive`, whose widget types `DriveFolder` and
  `DriveLocation` were counted as this package's.
- **Changed: `app:agent:export-composed-view-node-schema` compares the parts of sister packages.** For every installed
  module other than `AgentsModule` whose classes declare a type it compares the package's part: "… of <package> matches
  the registered classes."; a missing or differing part fails the run with the package's Composer name and the note to
  report it to its maintainer. Package files are never written; a module without types needs no part. New override
  points `findSisterModuleClasses()`, `findPackageSchemaPartFilePath()`, `findPackageName()`.
- **Added: `DDD\Testing\Agents\ComposedView\ComposedNodeSchemaTestCase`.** A package subclasses it with its module
  (`getModuleClass()`): the test compares the package's schema file (ddd-agents: the module's schema, a sister package:
  its part) with its classes and, with `REGENERATE_COMPOSED_NODE_SCHEMA=1`, writes it. A suite without a kernel module
  list names its roots (`findSourceRoots()`, `buildPackageSourceRoots()`). This package's own test is
  `ComposedNodeSchemaTest`.
- **Added (web): `registerComposedNodeSchemaPart(part)`** (`@mgamadeus/ddd-agents/renderer`, type
  `ComposedNodeSchemaPackagePart`). A sister package registers its committed part
  (`composed-node-schema-part.json`) from its own register function; `getComposedNodeSchema()` merges the module's
  schema, every registered part and the application's part (added last), so a `Widget` node of a sister package's type
  in a `ComposedView` is lifted instead of dropped as unknown. Registering the same part again changes nothing; a new
  part rebuilds the merged schema.

- **Fixed: the first reasoning cut of a conversation reads the cache up to its oldest cut step.** Under the carry-over
  `capped` a call that moves the cut marks the entry before the earlier cut; the first cut (and the first after a
  compaction) has none, so on the Responses API it read only the base prompt. It now marks the last entry before the
  oldest step it cuts, where the call that produced that step wrote the cache (measured: 11,490 read tokens where an
  unchanged entry of 21,196 existed). New `AgentPreviousReasoningCut::$oldestCutStepMarkerMessageIndex` and
  `ArgusAIAgentConversation::$previousReasoningOldestCutStepWirePosition` (counted after the items an append-only epoch
  placed before the step); at most four markers on both wires, a cut with an earlier cut marks as before.
  `PromptCacheDiffReport` names such a call `reasoningCutMoved` (`CAUSE_REASONING_CUT_MOVED`) instead of
  `systemAndToolsUnchanged` or `historyRewrite`.
- **Fixed: the owner notice of a finished scheduled run names the run's final answer.** A run whose first turn started a
  background job and rested, and whose second turn answered after the job ended, still held the summary of the first
  turn when the notice was written (the summary is refreshed asynchronously after a turn), so "✅ Your task … has run.
  Result: …" named the interim state. The notice and the seed of the next run take the stored summary's outcome only
  when its `coveredUpToMessageIndex` reaches the run's newest answer, else that answer's text
  (`AIConversation::findOutcomeTextOfTheNewestAnswer()`, `AIConversationSchedulesService::findOutcomeTextOfRunConversation()`,
  `AIConversationMessages::getNewestAssistantAuthoredTextRow()`). The seed of the next run now also carries the
  previous run's last answer when the run has no summary.

- **Changed (web): the token figures of a turn tell the context apart from the sum over all model calls.** The verbose
  meta line (`TurnMetaLine`, chat and admin inspect) shows "Context 25,949 tokens" (input of the turn's last model
  call), "10 model calls · 250,520 tokens in total" and "85 % cached" as pills of their own; a turn of one model call
  shows one pill "Context 21,647 tokens · 53 % cached". Without the new figures the line keeps its one pill of before.
  New optional fields `modelCallCount` and `newestModelCallInputTokens` on `TraceTurnTotals` and
  `ConversationTurnTraceTotals`; the HTTP client reads `AgentTurnTrace::$modelCallCount` and takes the context from the
  last `MODEL_CALL` step. The debug switch "Tokens + costs" hides the context too. The running turn's status line and
  the head of a sub-agent turn in the inspect read "%count% tokens in total". New text keys: `Context %count% tokens`,
  `%count% model call` (`one`), `%count% model calls` (`other`), `%count% tokens in total`, and the two tooltips
  `What the model read on its last call of this turn`, `Input and output of all model calls added up; every call sends
  the whole context again`.

- **Changed: the checked stop waits for work that wakes the conversation.** While a sub-agent, a background job or a
  timer of the conversation is unfinished, an open task plan no longer bounces the answer and the turn-closing question
  is not asked; the end of that work wakes the conversation, and the rule applies again then. The state is read fresh,
  only when the rule would bounce (`AgentWakingWorkService::hasUnfinishedWorkThatWakesWithoutThrowing()`; a read error
  goes to the issues log and the trace and counts as no such work). New parameter
  `$workThatWakesTheConversationIsUnfinished` on `AgentCheckedStopPolicy::shouldBounceCheckedStop()` and
  `shouldAskTurnClosingDecision()`, new trace event `turn.checkedStop.deferredToWake`. The bounce budget counts per
  stretch (`AIConversationTurnMessages::countTaskPlanOpenBouncesInCurrentChunk()` also restarts at an accepted answer
  or a finished `wait_for_sub_agents`), so a job end after an answer starts with a fresh budget.
- **Added: a call refused for now.** A tool throws `AgentToolCallRefusedTemporarilyException` (a `BadRequestException`)
  or answers `MCPToolResponse::temporaryRefusal()` when a call cannot run at the moment but may later (a limit of
  running jobs, every shell busy). The model reads the message without the prefix "Execution failed for Tool …"; the
  call is stored with `ToolCall::$wasRefusedTemporarily` (only `true` is written; JSON column, no schema change), the
  result with `ToolResult::$refusalIsTemporary` (also in recordings), the trace step with
  `AgentTraceStep::$wasRefusedTemporarily`. With an open task plan the refused call gets a plan note
  (`TaskPlan::NOTE_AFTER_TEMPORARY_REFUSAL_WHILE_WORK_WAKES` / `NOTE_AFTER_TEMPORARY_REFUSAL`,
  `AIConversationTaskPlanRecordService::appendPlanNoteToTemporarilyRefusedToolCall()`), and the checked-stop signal
  names the refused tools of the stretch until a later call of the same identity completes
  (`AIConversationTurnMessages::getToolNamesOfStandingTemporaryRefusals()`).
- **Changed: the checked-stop signal.** A neutral lead for background work (its notifications or an earlier `delegate`
  result: tick, do not run again, continue), a group "Items you tick" with one example per status, and the sentence on
  a standing refusal. The first sentence of the tick rules says when a tick is due (once the result is in the context,
  every tick owed in one call with the next call, at the end of the plan one call before the answer); the plan
  maintenance text no longer repeats the tick rules.
- **Changed: no task plan for a few short calls of the same kind.** The turn-start decision
  (`ArgusAgentTurnStartDecision` criteria), the plan dynamics `direct` directive, both task-plan trigger texts of the
  base prompt (`ArgusAIAgentConversation::buildTaskPlanTriggerText()`) and the description of `update_task_plan` say
  that a handful of spelled-out calls of one kind (three commands, four renames) are made right away. Host impact: the
  base prompt and the tool description change, so the prompt cache misses once per deploy
  (`AgentBaseSystemPromptCacheService::BUILD_FORMAT_VERSION` 3, `TEMPLATE_BUILD_FORMAT_VERSION` 6).
- **Operator note: clear the package caches after the deploy.** The tool documentation is cached for a day and a
  changed text does not change its cache key, so the new `update_task_plan` description would reach the model only a
  day later: run `app:mcp:clear-cache --onlyPackageCaches` after the deploy.
- **Fixed: a widget only a tool writes cannot come in through a `ComposedView`.** The removal of tool-only blocks from
  the model's text ran before the lift of `Widget` nodes, so a `ScheduleOrderApproval` or `OwnerStepConfirmation` node
  the model wrapped in a view became a top-level block of model text. The row text is now resolved and lifted first,
  then the tool-only blocks are removed (`AIConversationMessagesService::prepareRowTextOfRunBeforePersist()`, used by
  `persistMessageUnderRun()`); the widget-row writer of tools is unchanged.
- **Fixed: the newest run of a schedule is its newest ROOT run.** `AIConversationsService::findNewestScheduleRunConversation()`
  (the seed of the next run, the owner notice, the guard "is the previous run still in progress?") now leaves out a
  delegation child, which inherits the `scheduleId` with a higher id (`buildNewestScheduleRunQueryBuilder()`), as the
  read of the earlier runs already did. A root run that waits for its delegates still counts as in progress.
- **Fixed: the seed of a scheduled run carries the previous outcome bounded.** Without a summary the previous run's whole
  last answer stood in the next run's user message. It is now taken without widget blocks and cut at
  `AIConversationSchedulesService::SEED_PREVIOUS_RUN_OUTCOME_MAX_CHARS` (2000) with `SEED_PREVIOUS_RUN_OUTCOME_CUT_MARK`
  (`buildPreviousRunOutcomeForSeed()`); the owner notice keeps its 200 characters.
- **Fixed (follow-up of the checked stop and the refusal for now above):**
  - a stretch that the end of background work opened counts like a work signal for the checked stop
    (`AIConversationTurnMessages::isOpenedByBackgroundWorkEndsOnly()`), so the plan of an earlier owner turn whose
    item waited for that end is checked although nothing touched it in this turn;
  - the checked stop and the plan note wait for a job only within its deadline plus the reaper's grace
    (`overdueCheckGraceSeconds`): `AgentWakingWorkService::hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing()`,
    `AgentBackgroundJobsService::hasUnreportedResumingJobWithinItsDeadlineOfRootConversation()`,
    `AgentBackgroundJob::isRunningPastItsDeadline()`; every other reader keeps the job until it is reported;
  - the repeat guard counts no call refused for now (`AIConversationToolCallHistory::countCallsWithSignature()`,
    `countFailedCallsWithSignature()`), like a gate refusal;
  - a refusal for now no longer stands in the checked-stop signal once an end of background work followed it
    (`getToolNamesOfStandingTemporaryRefusals()`);
  - the reasoning-effort question counts no refusal for now as a visible tool failure
    (`AgentReasoningEffortDecisionsService::isToolFailureVisibleToTheOwner()`). Known limit: the SQL counts of the
    quality metrics still count such a call as failed;
  - both task-plan trigger texts allow an open item that waits for work still running before the final answer.

- **Added (web): the two widgets of approvals render in every host.** `OwnerStepConfirmation` is a package widget now:
  it reads the stored step through three new optional port functions of `AgentsConversationClient`
  (`getStepConfirmation`, `executeStepConfirmation`, `discardStepConfirmation`; types `ConversationStepConfirmation`,
  `ConversationStepConfirmationLine`, `ConversationStepConfirmationStatus`, `CONVERSATION_STEP_CONFIRMATION_STATUSES`),
  which `createAgentsHttpConversationClient` binds to `AgentConversationStepConfirmationsTrait` (wire
  `WireStepConfirmationResponse`, mapper `mapWireStepConfirmation`) and `withPollingChangeSubscription` and
  `createInMemoryAgentsConversationClient` pass through. It shows the step's lines (translated from their text keys),
  its state as a chip, the result excerpt, and "Run" / "Discard" while it waits; it runs the step shown with its hash,
  sends no chat message, reads the step again after every action and announces a changed one, keeps reading a running
  step after a failed read and drops an earlier failure once the step has ended; without the port
  functions it says the step cannot be confirmed here. `ScheduleOrderApproval` comes with the new entry
  `@mgamadeus/ddd-agents/admin/chat-widgets` (`registerScheduleOrderApprovalWidget`,
  `createScheduleOrderApprovalConversationWidget`, `parseScheduleOrderApprovalPayload`,
  `SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE`; it loads the chat's widget registry, so `./admin` does not and stays loadable
  in a server render): `registerScheduleOrderApprovalWidget({ api, describeCronSchedule, describeRunPurpose,
  describePermission, useDescribePermission, agentName, useViewerAccountId })` registers the chat widget (approve the
  draft shown — a `DRAFT_CHANGED` refusal or a newer draft is announced, the new one shown only on request; "Change"
  prefills the composer; "Discard" reads the task again and deletes it after a confirmation only while it still waits;
  both only for the owner). `useDescribePermission(scheduleId)` is a hook for words a host reads in a component, called
  on every render; its answer wins over `describePermission`. New: `AgentScheduleOrderDraftPanel`, `useAgentScheduleOrderDraftQuery` and
  `useApproveAgentScheduleMutation` on `createAgentSchedulesApi` (requests `draft`, `approve`; types
  `AgentScheduleOrderDraft`, `AgentScheduleOrderPermission`, `AgentScheduleOrderPermissionWords`,
  `AgentScheduleApproveArg`, `AgentScheduleApproveResponse`), `AGENT_SCHEDULE_ORDER_ACTION_CLASSES`; a permission shows a
  translated name per package action class (else "Permission") with its connection and the server's `description` below
  it — the limits are shown as the server words them until the draft carries them as fields — and
  `describePermission(permission)` (the whole permission → `{ label, detail?, connection? }` or null) puts the host's
  words in their place (a `detail` replaces the server's description, a `connection` the line "Connection #N"); a
  refusal reads in the package's words by its reason (`NO_DRAFT`, `STATUS`, else a generic line), a task deleted
  meanwhile (404) as "This task no longer exists."; inside the chat the panel renders no `ul`/`li`/`p`/`h*` (the
  message markdown's rules would restyle them);
  `readAgentScheduleApprovalOutcome`, `isShownScheduleDraftStale`, `formatScheduleMoment`; the status
  `PENDING_APPROVAL` in `AgentScheduleStatus` and `AGENT_SCHEDULE_STATUS`; `AgentSchedulesPanel` offers "Review and
  approve" for such a schedule (new props `describeRunPurpose`, `describePermission`, `agentName`, `viewerAccountId`).
  Write controls follow the admin UI's `WriteAccessProvider`. A spec fails for a backend widget type without a renderer
  (`_composed-node-schema-widget-renderers.spec.ts`). A host that renders the two widgets itself removes its
  registrations. Check 11 of `scripts/check-package.mjs` imports every subpath `boundary.json` names in
  `serverLoadableSubpaths` (`./widgets`, `./contract`, `./client`, `./provider`, `./ui`, `./voice/admin`, `./admin`)
  from `dist` in Node without `window` and `document` and fails the build on a throw. New text keys: see `i18n-keys.json` (`usedIn` below `src/widgets/OwnerStepConfirmationConversationWidget/`
  and `src/admin/schedules/`).

- **Fixed (web): a drive file card's link with a tab, line feed or carriage return no longer leaves the app.**
  `safeDriveFileOpenLink` refuses a link with a control character (`"/\t/evil.example"` read as a path, but the browser
  drops the tab and opens `//evil.example`) and, with a known origin, keeps a path only when it resolves to that origin.

## 0.16.1

- **Changed: `Agent.Widgets` decision criteria** are one line of at most 200 characters (same meaning: a widget the
  agent writes itself, unless a loaded skill shows one of its own). A test holds the criteria of every root skill the
  package ships to that limit (`RootSkillDecisionCriteriaLengthTest`). Also released as 0.15.4 on the 0.15 line.

## 0.16.0

Background jobs: work that runs outside the agent's turn, carries a number and ends exactly once, with one report into
the root conversation. A call starts in the foreground and is detached after a window instead of being cut off; whether
a call goes on in the background is decided by the platform, not by the model.

- **Requires `mgamadeus/ddd` ^3.52.0** (`DoctrineEntityRegistry::forgetEntity()`).
- **Breaking (direct callers):** `DelegationRunEndNotification::buildFor()` takes
  `AgentBackgroundJobs $otherUnreportedBackgroundJobs` before `$now`; `DelegationStatusReport::buildFor()` takes
  `AgentBackgroundJobs $backgroundJobs` and the live lines by job id; `WaitForSubAgentsTool::answerCall()` takes
  `AgentWakingWork` instead of a bool and `WaitForSubAgentsTool::buildWaitingText()` takes the unreported jobs;
  `AgentRunRelease::afterNoWork()` takes a fourth parameter `$hasUnfinishedWorkThatWakes` (default false: unchanged).
- **Renamed (no alias;** `renames.json` has no kind for methods and properties, behaviour unchanged**):**
  `AIConversationTurnMessages::isOpenedBySubAgentNotificationsOnly()` → `isOpenedByBackgroundWorkEndsOnly()`,
  `AIConversationTurnMessages::readsSubAgentResults()` → `readsBackgroundWorkResults()`,
  `AgentRun::$hasUnfinishedSubAgentRunAtLoopStart` → `AgentRun::$hasUnfinishedWorkThatWakes`,
  `AIConversationMessage::isSubAgentRunEndWaitingForAModelCall()` → `isBackgroundWorkEndWaitingForAModelCall()`,
  `AIConversationMessage::isSubAgentRunEndThatWaitsForTheNextTurn()` → `isBackgroundWorkEndThatWaitsForTheNextTurn()`,
  `AIConversationMessages::hasSubAgentRunEndWaitingForAModelCall()` → `hasBackgroundWorkEndWaitingForAModelCall()`,
  `AIConversationMessages::buildCombinedSubAgentRunEndText()` → `buildCombinedBackgroundWorkEndText()`,
  `AIConversationMessagesService::markWaitingSubAgentRunEndNotificationsReadAtTerminalTurnEnd()` →
  `markWaitingBackgroundWorkEndsReadAtTerminalTurnEnd()`,
  `AIConversationDelegationNotificationsService::waitForCloseRunEndsBeforeTheFirstModelCall()` →
  `waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall()` (also on `AIConversationAgentService`).
- **Removed:** `AIConversationMessagesService::countSignalsWaitingForRunningTurnOfSource()` (use
  `countSignalsWaitingForRunningTurnOfSources()` with a list; an empty list counts 0),
  `AIConversationRunClaimsService::hasUnfinishedSubAgentRunOnANotificationTurn()` (replaced by the shared waking-work
  question), the constant `AIConversationsService::FINALIZE_MARK_PREDICATE` (now `buildFinalizeMarkPredicate()`, it
  names the job table).
- **Behaviour change without any job:** a root whose sub-agent still runs after an answered turn publishes RUNNING
  instead of idle; its purpose close, the report and the booking of its scheduled run wait for the sub-agent's end.

- **Host duties at adoption:**
  - two new tables, both additive: `AgentBackgroundJobs` (FK `rootConversationId` → `AIConversations` ON DELETE
    CASCADE; `startedByConversationId` and `toolCallMessageId` unsigned like the ids they name) and
    `AgentBackgroundToolCalls` (unique `agentBackgroundJobId`, FK → `AgentBackgroundJobs` ON DELETE CASCADE). Generate
    the Doctrine models and run the schema diff before the code: activity and trace read `AgentBackgroundJobs` without a
    guard. No column of an existing table changes;
  - two new transports in `AgentMessengerTransports::ALL` with their routing, eight in all: `ai_background_jobs`
    (`AgentBackgroundJobCheckMessage`, delayed in four fixed steps 2/5/10/30 s, one delay queue each on AMQP, so the
    broker user may declare them; `retry_strategy: { max_retries: 0 }`, the handler never throws and a failure
    reschedules the chain) and `ai_tool_call_jobs` (`AgentToolCallBackgroundJobMessage`;
    `retry_strategy: { max_retries: 1, delay: 1000 }`, never 0: Symfony rejects an AMQP redelivery before any handler,
    and only the one retry brings it to the handler, which writes no substitute outcome);
  - workers: `ai_background_jobs` with `min: 1` (a check takes milliseconds, the end of a sandbox job saves files, up to
    about 90 s); `ai_tool_call_jobs` with at least one warm process (`min: 1`: a start from zero eats the detach window)
    and a stop grace and `busySilentSeconds` above the longest tool limit (`examples/workers.yaml`, the messenger template
    of the installation skill). RabbitMQ's `consumer_timeout` (30 min by default) must lie above the longest tool limit;
  - the cron `app:agent:reap` (existing) also runs the background passes: overdue checks re-dispatched, jobs past their
    deadline ended, lost reports delivered, outcomes a dead turn or a dead tool worker left lying;
  - mount `AgentConversationBackgroundJobsTrait` in the chat controller beside the reads and writes (the owner's stop);
    the inspect route comes with `AdminAgentConversationsInspectTrait`;
  - a web host with its own client binding maps `runningBackgroundJobs` in its activity read (an answer without it reads
    as no job) and may add `stopBackgroundJob` (without it the job lines show no Stop); import the new text keys of
    `web/src/i18n-keys.json`;
  - a host that overrides the package skills or directives `Agent.Tasks` or `Schedule.Run` copies the new wording (a
    stale override teaches the model to poll instead of waiting for the notification).

- **Added (background jobs, core):** entity `AgentBackgroundJob` / `AgentBackgroundJobs` (always owned by the root of
  the delegation tree; kind, reference, label, state `RUNNING|SUCCEEDED|FAILED|TIMED_OUT|CANCELLED|LOST`, delivery
  `RESUME|WITHOUT_RESUME`, deadlines, typed outcome `AgentBackgroundJobOutcome`, `reportKind`). A provider port
  `AgentBackgroundJobProviderInterface` per kind (tag `ai.agent_background_job_provider`, register
  `AgentBackgroundJobProvidersService`): the provider asks for admission (`AgentBackgroundJobsService::decideAdmission()`,
  refusal texts and reasons in `AgentBackgroundJobAdmission`; `isRefusedByALimit()` / `LIMIT_REFUSAL_REASONS` =
  `SCHEDULE_RUN`, `OWNER_TURN_JOBS`, `TOO_MANY_JOBS`: a provider refused by one of them runs nothing in the background
  in any other way), starts the job inside the claim fence (`startJob()`,
  `startJobOfConversation()` for a start without a tool call), and reports the end by reading (`readState()`, checked by
  the delayed check chain, nothing before `nextCheckAt`) or by `endJob()`; `collectOutcome()` (stored once),
  `cancel()`, `describeLive()`. The end is one compare-and-set (`claimEndOfJob()`; an end the provider reads counts
  before the deadline, the deadline ends `TIMED_OUT` before the provider's cancel, a kind without provider ends `LOST`),
  the report is stamped and written in one fenced write (first wins); the notification (`AgentBackgroundJobEndNotification`,
  four new core signal sources `BACKGROUND_JOB_ENDED`, `…_WITHOUT_RESUME`, `…_REPLAY`, `…_WITHOUT_RESUME_REPLAY`) is
  written with the rights lifted, names the run time and limit by the provider's own measure when it has one, and
  carries the outcome's third-party passages screened like a tool result (site `toolResultInjection`; under `on` a
  flagged outcome is replaced by `ToolCall::RESULT_REMOVED_FOR_SECURITY`, the stored outcome stays; an opening mark
  without its closing mark is screened to the end). Lost reports are delivered at the root's turn head and by the reaper
  (a lost report of a stopped or timed-out job asks the provider's cancel again first). New services
  `AgentBackgroundJobsService`, `AgentBackgroundJobNotificationsService`, `AgentWakingWorkService` (with the SQL condition
  for MariaDB and PostgreSQL, `buildHasUnfinishedWorkThatWakesSql()`), `AgentTimerBackgroundJobProviderService` (kind
  `timer`); the check handler never throws. Settings `AI.backgroundJobs` (`config/app/AI/backgroundJobs.php`):
  `detachWindowSeconds` 30 (shared by the calls of one model step, a later call keeps at least
  `MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL` = 3 s; `findDetachWindowSecondsOfCall()`,
  `computeDetachWindowSecondsOfStep()`), `maxRunSeconds` 3600 (cap of every deadline and wake-up),
  `maxUnreportedJobsPerConversation` 8, `maxJobsPerOwnerTurn` 50 (all jobs and wake-ups a root starts since the owner's
  newest message, refusal `OWNER_TURN_JOBS`), `timer.maxOpenPerConversation` 3, `timer.maxWakeUpsWithoutOwnerMessage`
  10, `outcomeCollectGraceSeconds` 120, `overdueCheckGraceSeconds` 60, `scheduledRun.maxJobsPerRun` 20.
  `app:agent:diagnose-resume` prints whether an unreported background job exists
  (`AIConversationResumeDiagnosis::$hasUnreportedBackgroundJob`).
- **Added (background jobs, stop, cancel, delete):** a turn stop, a run cancel and the owner's delete stamp every
  unreported job ended and reported in one transaction (`TURN_STOP`, `RUN_CANCEL`, `CONVERSATION_DELETED`; the delete
  writes its mark and the stamps together) and call the providers' `cancel()` after the commit
  (`cancelWorkOfJobsAfterCommit()`); the owner's stop names itself (`OWNER_STOP`); the agent's stop stamps only a running
  job (an ended, unreported one keeps its end and its notification). The idle finalize skips a conversation with an
  unreported job or a sub-agent run that still resumes it.
- **Added (background jobs, loop and signal sources):** the loop asks one question for "work whose end wakes the
  conversation" (`AgentWakingWorkService`: an unfinished sub-agent run or an unreported RESUME job). It decides the
  realtime status after an answered turn (`AgentRunRelease::afterAnsweredWhileBackgroundWorkRuns()`: RUNNING) and after
  the no-work branch, the idle-turn check of the stop (`AIConversationRunClaimsService::isTurnStillUnderwayWhileIdle()`),
  the short wait at a notification turn's head, `wait_for_sub_agents`, the status report and the purpose close
  (`closeConversationIfPurposeGoalReached()` records the goal and holds the close while such work runs). A new basic
  question of a signal source `ConversationSignalSource::getBackgroundWorkEndRole(): ?ConversationSignalBackgroundWorkEndRole`
  (default null in `ConversationSignalSourceDefaultAnswers`; an application's enum needs no change;
  `ConversationSignalSources::findBackgroundWorkEndRole()`, `getValuesOfBackgroundWorkEndRole()`) replaces every
  hand-written list of run-end sources: job ends open notification turns, are replayed row by row and are marked read at
  a terminal turn end like run ends. A stretch opened by ends of background work alone counts only its own model calls
  against the step budget (`AIConversationTurnMessages::countModelCallStepsAgainstTheBudget()`; an assistant text is a
  turn end only when no call row of its step follows it), so a job end after a turn that spent its budget still gets
  steps to report. The synchronous drive waits for the root's jobs at the end of each step
  (`appendNotificationsOfJobsEndedInSynchronousStep()`); the waking-work flag of the offer is read at the loop's first
  step and again after a step that started a job, forked a call or delegated. The owed-report pass waits
  `OWED_REPORT_QUIET_SECONDS` (120 s) after the newest inbound row; a notification that does not wake the root always
  publishes the root's status. An inline tool call names its stored tool-call row as its origin
  (`AgentToolCallProvenance::$toolCallOriginMessage`), so the job it starts keeps `toolCallMessageId`.
  `AIConversation::hasBackgroundJobHistory()` (keeps only a "yes"), `noteBackgroundJobStarted()`,
  `hasStartedBackgroundJobInThisStep()`, `clearBackgroundJobStartedInThisStep()`;
  `DelegationRunEndNotification::buildStillRunningLine()` is public and also names background jobs.
- **Added (background jobs, agent tools and offer):** the meta tools `wake_me {inSeconds, note}` (a pause inside running
  work: a timer job, 10 s up to `AI.backgroundJobs.maxRunSeconds`, relative only) and `stop_background_job {job}` (a
  number, `#12` allowed), both in `META_TOOL_NAMES`. `wake_me` is offered top-level to every root conversation from its
  first call, a scheduled run included, never to a sub-agent (stable place after `wait_for_sub_agents`, the cached tools
  prefix holds). Its refusals, in this order: the range of `inSeconds`, the note, `timer.maxOpenPerConversation` open
  wake-ups, a wake-up while a waking job started since the owner last wrote still runs (`Not set: background job #N «…»
  still runs and its end wakes you by itself, with the result. …`; called again with the same note it is set, for a
  wake-up the owner asked for something else; `WakeMeTool::REFUSAL_BESIDE_A_RUNNING_JOB_START`,
  `AgentToolCallDispatchService::hasRefusedTheSameWakeUpBesideARunningJob()`), and
  `timer.maxWakeUpsWithoutOwnerMessage` wake-ups since the owner's newest message (followed by a step without tools).
  The new follow-up group `AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK` (`check_delegations`, `stop_background_job`)
  joins once the root has a background job, also without delegation tools. `check_delegations` lists the root's newest
  20 jobs with state, run time and the provider's live line (the empty report reads "No sub-agents and no background
  jobs in this conversation yet."); `wait_for_sub_agents` waits for sub-agents and background jobs. A root with a
  running job gets the tail entry `AgentModelInputTailEntry::KIND_BACKGROUND_WORK` (`[SIGNAL:background-work]`, right
  before the clock; `AgentModelInput::$runningBackgroundJobsNote`). The detach answer
  (`AgentBackgroundJob::buildDetachedAnswerText()`) tells the model that the end wakes it by itself and not to poll. New
  inputs `AgentOfferedToolsInputs::$hasBackgroundJobHistory`, `$offersBackgroundWorkTools`, `$offersWakeMe`; new
  model-input option `offersBackgroundWorkTools` (default true; `AgentModelInputOptionsOverride`,
  `config/app/AI/agentModelInputOptions.php`). `Agent.Tasks` and `scheduleOneTimeTask` name the boundary: a look again
  in a few minutes inside this conversation is `wake_me`, never a task.
- **Added (tool calls as background jobs, kind `tool.call`):** a tool method declares
  `#[MCPToolRunsAsBackgroundJob(reason, limitSeconds: N)]` (read into `MCPTool`/`ToolDefinition::$runsAsBackgroundJob`
  and `$backgroundJobLimitSeconds`; the limit of the call as a job, at most `AI.backgroundJobs.maxRunSeconds`;
  `#[MCPToolExecutionTimeout]` stays the limit where the call runs in the turn). In a root conversation the turn runs
  the gates (`MCPToolExecutorService::passGatesOfToolCall()` → `MCPToolGateOutcome`/`MCPToolGatePass`), starts the job,
  writes the row `AgentBackgroundToolCall` and dispatches `AgentToolCallBackgroundJobMessage` on `ai_tool_call_jobs`.
  The turn waits at most the detach window: an outcome inside it goes into the call's own row
  (`ToolCall::adoptOutcomeOf()`, job stamped `TOOL_RESULT`); after it one conditional UPDATE detaches and the call
  answers "Still running in the background as job #N …". The worker claims the execution once (the claim needs a
  running job and moves the deadline to claim + limit + grace), runs the body with the pass (`executeWithGatePass()`)
  under the tool's own limit and a conversation write guard (`AgentBackgroundToolCallWritesConversationException`),
  stores the outcome once and ends a detached call's job; the notification says "`<tool>` finished. Its full result
  follows as a tool result." and the turn that read it appends the full result as a tool-result row of the same tool
  (`toolCallId` `bgjob-<job>`, exactly once, with the status of its outcome, screened for injections; every owed row goes
  in before the next model call, read in pages of `RESULT_ROWS_PER_STEP_LIMIT` = 8). The same call while its job runs
  answers "Already running as background job #N — its end arrives as a notification."; a stop inside the window answers
  "Stopped before it finished …". The call never runs twice: a redelivery finds the execution claimed and writes no
  substitute outcome (it proves no dead worker); a detached call whose outcome a dead worker had stored is ended by the
  redelivery or the reaper; a PHP fatal in the body stores "The worker that ran the call crashed (…)" through a shutdown
  function (it first closes the write guard the dead body left open, `AgentBackgroundToolCallWriteGuard::close()`) and
  ends and reports the job at once; a hard-killed worker ends at the job's deadline. A stop hands back an unclaimed pass ("never ran", one audit row) or audits a claimed call without outcome at its deadline ("outcome unknown"); an
  outcome after the job ended is dropped. The reaper reports an outcome a dead turn left lying
  (`detachOutcomesLeftLying()`) and answers a call row a dead turn left PENDING (`TURN_DIED_IN_WINDOW_ANSWER`). Such
  calls never fork; the in-turn fallbacks run under the turn's time limit; admin-audience tools write their one audit row
  in the half that ends the call; tools with `MCPToolRequiresOwnerConfirmation` or `MCPToolImageBudget` never run as a
  job (contract test `MCPToolRunsAsBackgroundJobDeclarationsTest`). The messages of the tool-call and check workers carry
  their conversation (`AIConversationOverheadCostsMessageInterface`), so model costs of a job body and the outcome
  screening are filed under it. Executor seam: `dispatchTool()` is gates (`passGatesOfResolvedTool()`) + body
  (`runToolBodyWithGatePass()`), behaviour of the inline call unchanged. First tools: `readDocument` and `readDocuments`
  (900 s as a job, 300 s in the turn), `extractInformationFromWebPagesWithFastLLM` (180 s, before 45 s). Repeat guards: a
  detached call row is no completed call, and the call with its job's result row counts once.
- **Added (scheduled runs with background work):** a scheduled run (`Schedule.Run`) may start background jobs and set
  wake-ups, and is done only when no work whose end wakes it still runs. `send_owner_report` is refused at loop level
  while such work runs, for both outcomes and before anything is claimed
  (`SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns()`: "Not sent: background job #12 still runs. The report
  goes out with its result: end this turn and wait for the notification."); such a refusal does not count against the
  forced closing step, which is forced only once nothing wakes the run; a report text written while a call of the same
  step runs in the background is not bound as the report. The late-delivery pass leaves such a run, the completed firing
  is booked only by the turn after the last end (trace `schedule.runTerminalDeferred.backgroundWorkRuns`; the owner's
  stop of the last waking job of a resting run books it), the next occurrence is skipped as
  `PREVIOUS_RUN_IN_PROGRESS`, and the order gate treats a closed schedule's run as in progress while its work runs
  (`AgentMandatesService::isRunOfStepStillInProgress()`). A run starts at most `AI.backgroundJobs.scheduledRun.maxJobsPerRun`
  jobs (`REFUSAL_REASON_SCHEDULE_RUN`, `AgentBackgroundJobsService::getScheduledRunMaxJobsPerRun()`). Closing or
  cancelling a schedule clears its runs' claims, then stops their jobs
  (`AIConversationOwnerReportDeliveryService::stopBackgroundJobsOfRunsOfSchedule()`, `REPORT_KIND_RUN_CANCEL`). The
  `Schedule.Run` directive says the run waits and reports with the results.
- **Added (background jobs, API and trace):** the owner's stop of one job
  `POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop` in the new controller trait
  `AgentConversationBackgroundJobsTrait` (rights as on the other owner routes; a job of another tree answers 404; DTOs
  `AIConversationBackgroundJobStopPostRequestDto`, `AIConversationBackgroundJobStopPostResponseDto` with `isStopped` and
  `state`). The activity answer (`AIConversationActivityGetResponseDto`) carries `runningBackgroundJobs`: the root's
  unreported jobs without `reference`, `workspaceKey`, `outcome` and `toolCallId` (empty for a sub-agent's
  conversation). The inspection gets `GET /{aiConversationId}/backgroundJobs`
  (`AdminAgentConversationsInspectTrait::getInspectedAgentConversationBackgroundJobs()`,
  `AdminAgentConversationBackgroundJobsGetResponseDto`, every field, empty at trace level RESULT; the root's newest 200,
  `AgentConversationInspectService::BACKGROUND_JOBS_MAX_ROWS`). The turn trace puts the job a tool call started on the
  step of that call (`AgentTraceStep::$backgroundJob`, `AgentTraceBackgroundJob`, levels STEPS and DEBUG, one read per
  trace window via `AgentBackgroundJobsService::findJobsOfToolCallMessageIds()` under the caller's rights); the result
  row of a detached call carries `AgentTraceStep::$resultOfBackgroundJobId` and is not listed as a call of the model step
  before it.
- **Added (web):** contract `ConversationBackgroundJob`, `ConversationBackgroundJobStop`,
  `ConversationActivity.runningBackgroundJobs`, `ConversationTraceStep.backgroundJob` (`ConversationTraceBackgroundJob`),
  the optional port function `stopBackgroundJob(conversationId, backgroundJobId)` (HTTP client, polling wrapper with an
  immediate read after the stop, in-memory client) and the wire mappers (`mapWireBackgroundJob`,
  `mapWireRunningBackgroundJobs`, `mapWireBackgroundJobStop`, `mapWireTraceBackgroundJob`). The chat shows a line per
  job whose end is not reported under the newest turn (`RunningBackgroundJobLines`: the hint "waits for the host", the
  time until a wake-up rings, a Stop per job; label, number and clock wrap one by one and the label shrinks, so number
  and clock stay whole; context `RunningBackgroundJobsContext` from `AgentChatController`). `useConversationActivity`
  returns `runningBackgroundJobs` and `refresh`, keeps reading while a job runs, and stops and drops its jobs after three
  failed reads. The trace names the job of a tool step (`BackgroundJobFacts`, also in the verbose view), reads a step
  whose work still runs as "The command runs in the background as job #N." / "Runs in the background as job #N."
  (`describeTraceDetachedCallLine()`), shows "Result of job #N" on the result row, reads the end note of a job or a
  wake-up in the reader's words (`describeTraceSignalText()`, the end read from the end of the head line, the last `» `
  anchored to the line end, so a label never stands in for the real end), names the four `BACKGROUND_JOB_ENDED*`
  sources (`signal-source-parity.json`), and wraps the figures of a job-result row below the sentence on narrow screens.
  Third-party passages of an outcome, a tool result or a signal text are set apart instead of showing the raw
  `<untrusted-content>` marks (`UntrustedContentText`, `splitUntrustedContent()`, `TraceCodePanel.marksUntrustedContent`;
  the copy button keeps the marks). The inspection's conversation detail gets the tab "Background jobs"
  (`BackgroundJobsPanel`, `useBackgroundJobsQuery`, `mapAgentInspectBackgroundJobs`, `AGENT_BACKGROUND_JOB_STATE`; how a
  job ended in words, `AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS`, `AGENT_BACKGROUND_JOB_REPORT_CONTEXT` of `./admin`; the
  starter classified against the job's root; a long reference or workspace breaks instead of running off a narrow
  screen; no "checks 0" for a job without checks).
- **Changed (web, `scripts/i18n-keys.mjs`):** the manifest `src/i18n-keys.json` lists in `contexts` the contexts a key is
  asked in: a key asked only without a context has `contexts: []`; a key asked with a context in one place and without
  one in another lists the use without as the empty context `""` (first). The marker `textKey(…)` alone adds no use
  without a context, and a context the generator cannot resolve counts as none. A host that reads the manifest (an
  export keying `<text>__<context>`) handles `""` as the plain text.
- **Fixed:** `AIConversationMessagesService::findNewestOwnerTextMessageId()` selects FROM the model
  (`createQueryBuilder(true)`; the DQL had no FROM clause).

## 0.15.3

- **Fixed: a root skill named a sub-skill that is not registered.** A root's own `subSkillNames` now keep only skills
  registered in the binding (`AISkillsService::findRegisteredSkillNames()`). A sub-skill whose packages are all
  unavailable — dropped by `AISkill::withoutUnavailablePackages()`, e.g. `Agent.Web.Downloads` while the browser
  renderer is unreachable or lacks the feature it needs — is no longer listed by its root, so the loaded block, the
  decision catalog and a host's sub-skill tests agree with the registry.
- **Changed: `Agent.Files` decision criteria** are one line of at most 200 characters (same meaning: a sum over the
  files of a connected drive goes to `readDocuments`, not the sandbox).

## 0.15.2

- **Added (web, `./admin`): tab "Worked records" in `AgentConversationDetailScreen`** (`WorkedRecordsPanel`): every
  record a writing call of the conversation changed or held, with kind, the describer's name and link, changed/held
  counts, first and last touch and a sub-agent's mark. `AgentInspectApi::useWorkedSubjectsQuery` (`GET
  /{id}/workedSubjects`, also in `createStaticAgentInspectApi`), `mapAgentInspectWorkedSubjects`,
  `mapAgentInspectWorkedSubject`, `shortAgentInspectSubjectClass`, types `AgentInspectWorkedSubject`,
  `AgentInspectWorkedSubjectsArg` (`afterId`, `limit`) and `AgentInspectWorkedSubjectsResponse` (`nextAfterId`). A host
  implementing `AgentInspectApi` itself adds the new hook. New prop `describeSubjectKind` (the host's label of a record's
  kind, e.g. "Order"; default the short class name, `subjectKindLabelOf`). "Show steps" on a row filters the
  conversation tab to the record's steps: URL key `subject` (`<class>#<id>`, `readSubjectFilter`/`writeSubjectFilter`,
  type `AgentInspectSubjectFilter`), trace arguments `onlySubjectEntityClass`/`onlySubjectEntityId` on
  `AgentInspectTraceArg`; a sub-agent's record opens the filter in the sub-agent's conversation.
- **Added: worked records.** Every WRITE or DELETE tool call binds the records it worked on: new table
  `AIConversationWorkedSubjects` (`AIConversationWorkedSubject`, one row per conversation and record: `rootConversationId`,
  `accountId`, `agentSpaceId`, `writeCallCount`, `heldCallCount`, first and last tool-call id; foreign key to the
  conversation with cascade; DDL needed, a host without it keeps working), written by the one writer
  `AIConversationWorkedSubjectsService::recordWorkedSubjectsOfToolCall()` after the executor (atomic upsert, fail-open,
  at most 250 records per call, the rest counted on the call and in the trace, `workedSubjectsOmittedCount`, also the
  owned rows beyond 250 the read before the call skips (`AgentToolCallProvenance::$ownedRecordsOmittedCount`); nothing for
  a read, for an error or a throw without a write, for a direct call; a call that failed after it wrote binds; a write
  held for the owner counts as a try; the owner's click on a stored step, `AgentStepConfirmationsService::runStoredStep()`,
  binds as the change and lands on the row of the held try: on a conflict the first `accountId`, `rootConversationId`
  and `agentSpaceId` stay (`COALESCE`); the click's provenance carries the step's root and owner,
  `AgentToolCallProvenance::$conversationOwnerAccountId`; the click captures the record changes too). The recording after
  a throw runs in its own try, never masks the call's exception, and the call's clean-up always runs. On PostgreSQL the
  reads of owned rows inside an open transaction run in a savepoint. Declared with the repeatable `#[MCPToolWorksOnSubject(Class, argument: '…')]` (WRITE/DELETE tools
  only) or reported with `AgentToolCallProvenance::addWorkedSubject()`; a row that belongs to records implements
  `AIConversationOwnedSubjectInterface::findOwningAIConversationSubjects()` (read before the call, bound on success,
  an owner change after the call bound too). Stamp `ToolCall::$workedSubjects` → `AgentTraceStep::$workedSubjects`
  (also through the fork-join of parallel calls). Surface check `MCPToolWorksOnSubjectDeclarations::findViolations()`.
- **Added: reads of the worked records.** `findWorkedSubjectsOfConversation()`, `findWorkOnSubject()` (rights hook
  `AgentAccountRightsService::isAccountReaderOfWorkOnSubject()`, default false), `findWorkedSubjectsOfRun()` (keyset
  pages of at most 500 rows: `afterId`, `limit`), `findAllWorkedSubjectsOfRun()` (every page, for derivations),
  `describeWorkedSubjects()` → `AIConversationWorkedSubjectEntries`; routes `GET /{aiConversationId}/workedSubjects` in
  `AgentConversationTraceTrait` and `AdminAgentConversationsInspectTrait` (query `afterId`, `limit`; answer
  `nextAfterId`); trace query parameters `onlySubjectEntityClass` + `onlySubjectEntityId` (`AgentTraceOptions::$onlySubject`,
  ignored at level RESULT); `includeWorkedOn` on the
  conversations of a record (`AIConversationsService::findAllVisibleToCustomerOfSubject()`,
  `AIConversationSubjectBindingsService::buildSubjectBindingCondition()`). `MCPToolAttributeCatalog::getAttributesOfToolName()`
  reads a repeatable attribute. The installation check tolerates the missing table; the eval purge lists its columns.

## 0.15.1

- **Added: the owner's schedule form chooses the run purpose.** `AdminAgentSchedulesTrait`: `POST /create` and
  `POST /{scheduleId}/update` take `purposeName` (`AdminAgentScheduleCreatePostRequestDto::$purposeName`,
  `AdminAgentScheduleUpdatePostRequestDto::$purposeName`) and hand it to the agent's schedule tools, so it is checked
  and stored exactly as the tool's `purposeName` (`applyRunPurposeToSchedule()`, 400 for a purpose the account may not
  give the task; on an update the run purpose is part of the order: a change asks for a new approval). An update with
  only `purposeName: ""` is a change (back to `Schedule.Run`). New `GET /runPurposes` (`?scheduleId=` for a stored task;
  `AdminAgentScheduleRunPurposesGetResponseDto`): the run purposes the signed-in account may choose, `Schedule.Run`
  first, each as `AgentScheduleRunPurposeOption` with the permissions it proposes (`ScheduleRunPurpose::proposeOrderConstraints()`
  as `ScheduleOrderPermissionProposal`), which a form fills in when the owner picks the purpose.
  `AIConversationSchedulesService::findPurposesAllowedForScheduleRuns()` / `findPurposesAllowedForRunsOfStoredSchedule()`
  apply the checks of `findPurposeAllowedForScheduleRuns()` without throwing (the plan check is now
  `isPurposeIncludedInPlanOfAgentSpace()`, unchanged in effect); `AgentScheduleAdministrationService::findRunPurposeOptions()`.
- **Added: the firing cap of a recurring task is per account.** `AIConversationSchedulesService::findMaxCronFiringsPerDayForAccount()`
  (default `AIConversationScheduleCreationLimits::MAX_CRON_FIRINGS_PER_DAY`, 4) decides the cap of the account the
  task belongs to (`findAccountOfScheduleLimits()`: never the operator who changes another account's task; a new task
  of a space now carries the account of the conversation that sets it up, also for the run purpose check);
  `createRecurringTaskSchedule` and `updateTaskSchedule` refuse above it and name that number (the admin form goes
  through the same tools). `countCronFiringsPerDay()` and `exceedsCronFiringsPerDay()` take the cap; for a cap of 50
  or more the count goes up to 1440 a day, so `*/2 * * * *` counts 720. The tool texts no longer name "4".
  New hook `findMinSecondsBetweenFiringsForAccount()` (default `MIN_SECONDS_BETWEEN_FIRINGS` = 0, no check): the least
  time between two firings, read over the cron's next firings
  (`AIConversationScheduleCreationLimits::findShortestSecondsBetweenCronFirings()`, `isBelowMinSecondsBetweenFirings()`),
  so a high cap does not let `* 8-11 * * *` fire every minute.
- **Added: schedule offers of run purposes.** A `ScheduleRunPurpose` file may carry `scheduleOffer` (`title`,
  `decisionCriteria`, `defaultTask`, `defaultCron`, `singleActiveSchedule`, `defaultPermissions[actionClass, scope,
  scopeRecordId]`; `ScheduleRunOffer`, `ScheduleRunPurpose::$scheduleOffer`, linted by `AISkillFilesLintService`). The
  tools that set up a task (`AgentTasksMCPPackage::TOOL_NAMES_SETTING_UP_A_TASK`) list the offered purposes the
  account may pick after their argument `purposeName`, per conversation; `updateTaskSchedule`
  (`TOOL_NAME_UPDATING_A_TASK`) lists them with its own rule (`RUN_PURPOSE_OFFER_NOTE_RULE_OF_UPDATE`: a new purpose of
  an existing task brings none of the offer's defaults and needs a new approval). New value object
  `ToolArgumentDescriptionSuffix` and set `ToolArgumentDescriptionSuffixes`
  (`AIConversationSchedulesService::findDescriptionSuffixesOfToolArgumentsOfConversation()`,
  `AIConversation::getToolArgumentDescriptionSuffixes()`, `AgentOfferedToolsInputs::$toolArgumentDescriptionSuffixes`),
  third parameter of `ToolDefinition::toOpenAiToolSchema()` (by argument name, like its prefixes); the `purposeName`
  field text no longer says "ONLY when the owner or a loaded skill names one". `singleActiveSchedule: true` refuses a
  second ACTIVE, PAUSED or PENDING_APPROVAL task of the purpose in its scope (space, or account without a space),
  naming the existing one (`refuseSecondScheduleOfSingleActivePurpose()`, `findScheduleHoldingTheSingleActivePurpose()`,
  `findSchedulesInScopeOfStoredSchedule()`; hook `ScheduleRunPurpose::countsTowardsSingleActiveSchedule()`). A pick by the agent sets the offer's task text (the agent's own text only as
  an addition, `composeTaskOfScheduleRunOffer()`), its rhythm when the call names none (`cronSchedule` of
  `createRecurringTaskSchedule` is no longer required by the schema; without both the tool answers 400) and its
  permissions for every action class the call does not name (`ScheduleRunPurpose::proposeScheduleOfferPermissions()`;
  `proposeOrderConstraints()` now builds from it); the answer names the purpose by its title. `task` of the three
  create tools is no longer required by the schema (an empty task without an offered purpose stays a 400).
  `AgentToolCallProvenance::$appliesScheduleRunOfferDefaults` (false for the owner's settings form,
  `AgentScheduleAdministrationService::buildProvenanceOfSettingsCall()`); `AgentScheduleRunPurposeOption` carries
  `title`, `decisionCriteria`, `defaultTask`, `defaultCron`, `existingScheduleId` and `existingScheduleLabel` for the
  form.

## 0.15.0

- **Added: the agent finds places by name.** `findFiles` / `listFiles` take the own drive also as
  `drivespaces/<its title>` (the whole title or its last part after ` · `, `AgentDriveStoresService::isTitleOfMount()`;
  mount names case-insensitive when one matches, `resolveDrivePath()`); `drivespaces` alone in `findFiles` searches every
  place; a query word that names a mount or the own drive's title becomes `in` (`findPlaceInQuery()`,
  `buildPlaceArgument()`); `query` may be empty with `in` or a filter (kinds without words list every such file of the
  place); `*.json` is an extension search where the store supports it. The agent's skill `Agent.Files` teaches it.
- **Added: copying a folder keeps its empty folders.** `AgentFileTransferPlan::$emptyFolderPaths` (they count toward
  the 50 parts): a store that implements the new `AgentDriveFolderTarget::ensureDriveFolder()` makes them
  (`AgentDriveSaveResult::$createdFolderPaths`, the summary "N empty folder(s) made"), a store without it names them as
  left out; a gated target (connected drive) gets them as folder parts of `STEP_COPY_BATCH`
  (`AgentConnectionSendResult::$folderLines`). Into a `WRITE_WITH_CONSENT` mount empty folders alone are left out.
- **Added:** `AgentConnectionDriveItem::$isOwnedByConnectedAccount` (Google `ownedByMe`), `isMyDriveRoot()`,
  `isFolderSharedWithConnectedAccount()`.
- **Fixed: an eval workspace stayed behind when its child process was ended.** The parent of `app:agent:eval-tools`
  (parallel children) and `app:agent:eval-suite` (tools cases) gives each child the run token of its workspace key
  (`--workspace-token`, internal; `AgentEvalRunOptions::$workspaceRunToken`, `AgentEvalRunnerService::buildWorkspaceRunToken()`)
  and removes the workspace of a child that timed out or ended with a non-zero exit code
  (`AgentEvalRunnerService::cleanUpWorkspaceOfEndedChild()`; not with `--keepWorkspace`). `app:agent:eval-tiers` tears
  down each case's residue and workspace in a `finally`. `app:agent:eval-schedule-runs` approves its eval schedule's
  order with `grantOrderByConsole()`.
- **Changed:** the agent's skill `Agent.Tasks` says that every new or changed task waits for the owner's approval
  (`PENDING_APPROVAL`) and when to pass `permissions`.
- **Fixed: a managed run ran writes without a gate unchecked.** In an owner-absent run of a schedule under
  an approved order, `MCPToolExecutorService::refuseUngatedWriteInManagedRun()` refuses every WRITE or DELETE (and every
  tool without a declared effect) that no gate of the order decides: not `MCPToolRequiresMandate`, not
  `MCPToolRequiresOwnerConfirmation`, no connection step (`AgentConnectionsBaseMCPPackage`), not memory-only
  (`MCPToolWritesAgentMemoryOnly`). New attribute `MCPToolAllowedInManagedRun(reason)` names the internal writes a run
  needs. A legacy schedule, a run a person wrote into, a call outside a schedule, the harness's own calls and the
  owner's click on a stored step keep their rules (`AgentMandateStepDecision::keepsTheRulesBeforeOrders()`).
  `MCPToolExecutorService::isUngatedWriteForManagedRun()` (static, for an application's tests),
  `getAgentMandatesService()`. The package's own `addGoal` / `updateGoalStatus`, the task-schedule tools,
  `grantMandate` / `revokeMandate` and the voice tools stay refused in such a run.
- **Fixed: a revoke changes only the order in force.** `AgentMandatesService::revokeMandate()` revokes a row of a
  scheduled task's order (`AgentMandate::SCOPE_SCHEDULE`) only while it is ACTIVE: a draft (PROPOSED) or an ended row
  is refused with a `BadRequestException`, so no permission of a draft is left behind and a revoked draft no longer
  sends a running schedule back to the approval. `AgentScheduleApprovalsService::endOrderAfterRevoke()` ends the
  revoked order's rows and touches the schedule (draft as the way back, PENDING_APPROVAL) only when no other ACTIVE
  order of the schedule is in force.
- **Fixed: a closed schedule ends its order.** Every final status of a managed schedule (ARCHIVED, CANCELLED, EXPIRED,
  DONE; written by `AIConversationSchedulesService::transitionStatus()` or `transitionStatusForAutomationState()`, the
  archive of `deleteScheduleFollowingArchivePolicy()` included) calls the new
  `AgentScheduleApprovalsService::endOrderOfClosedSchedule()`: the order in force and its permissions end as EXPIRED and
  a waiting draft is removed. `AgentMandatesService::decideScheduleStep()` answers NOT_COVERED for a step of a run still
  in progress under a closed schedule (also for an order a closing before this release left ACTIVE).
- **Changed: a mandate is written only by the package's services.** `DBAgentMandate` refuses every create, update and
  delete while the entity rights are on (`applyCreateRightsQuery()`, `applyUpdateRightsQuery()`,
  `applyDeleteRightsQuery()`); the services write through the new `AgentMandatesService::persistWithoutEntityRights()`
  after their own check (grant, supersede, revoke, the evaluation's tear-down). An application that writes mandates
  itself calls `persistWithoutEntityRights()` instead of `update()`.
- **Fixed:** the approval note of the task tools (`AgentTasksMCPPackage::buildApprovalWaitsLine()`) no longer tells a
  paused task that its runs keep the version approved before: a paused task does not run and stays paused after the
  approval until the owner resumes it; a managed task's change ended its order (no run uses the new version before
  the approval); only a legacy task keeps running as before.
- **Fixed: the owner's click on a stored step.** A newer step replaces an open one only for the same target
  (`AgentStepConfirmation::$targetKey`, `AgentStepConfirmationsService::supersedeOpenOfTarget()`); the click runs the
  stored step only while the tool, building its consent request again, describes it as the owner saw it
  (`AgentStepConfirmation::$linesHash`, `computeLinesHash()`, `OwnerConsentVerdict::FAILURE_STEP_CHANGED_SINCE_SHOWN`,
  `AgentToolCallProvenance::$changedStepConsentRequest`): else the step is SUPERSEDED and the agent shows it anew. The
  run carries the conversation and the model's tool call of the step (`buildStoredStepProvenance()`), so an
  application's records of the call belong to the conversation. A RUNNING step past
  `AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES` turns FAILED on read and in the reaper's new pass
  (`sweepSteps()`, `failInterruptedRuns()`); `expireOpenSteps()` runs there too. A failure in our code reaches the
  owner and the agent as `INTERNAL_FAILURE_TEXT` and is thrown on. Nullable fields of `AgentStepConfirmation` stay
  unset. Additive DDL on `AgentStepConfirmations` (`targetKey`, `linesHash`).
- **Added:** `ScheduleOrderPermissionProposal::$scopeRecordIds` (the records an application's scope is limited to, e.g.
  the tickets of a test round).
- **Added: the lines of a step as text keys.** `OwnerConsentLine` (`template` with `%name%` placeholders,
  `replacements`; `of()`, `render()`): `OwnerConsentRequest::forAction()` takes a target and a consequence line as a free
  string or as an `OwnerConsentLine`; the decision model and `targetLine` / `consequenceLine` keep the English line, the
  text keys go to `OwnerConsentRequest::$targetText` / `$consequenceText` and to the new JSON columns
  `AgentStepConfirmation::$targetText` / `$consequenceText` (additive DDL on `AgentStepConfirmations`), so the owner's
  screen translates the template as a server message key and fills in the values. The package's own steps (write
  after an untrusted read, `copyFiles`, `setIssueGroupStatus`) use the templates of `OwnerConsentStepTexts`, listed in
  the new `i18n/server-messages.json` (scan directory `…/OwnerConsent/StepTexts` only), so `ddd-server-messages
  collect` hands them to an application's text export. `AgentStepConfirmationsService::applyRequestLines()`.
- **Fixed: the agent asked "Shall I …?" beside the step's button.** `OwnerConsentReservation::isAwaitingOwnerClick()`
  tells a tool that the stored step waits for the owner's click, so it adds no question of its own; the text of
  `OwnerConsentVerdict::awaitingOwnerClick()` says the button is the question (no "Shall I …?" in any language) and
  asks for one statement.
- **Fixed: a stored step showed a second approval card in the chat.** A write held as a step that waits for the
  owner's click (`OwnerConsentReservation::isAwaitingOwnerClick()`) marks the call
  (`AgentToolCallProvenance::$isWriteAwaitingOwnerClick` → `ToolCall::$wasHeldForOwnerClick`); the trace sends it as
  `AgentTraceStep::$isAwaitingOwnerClick` without `wasHeldForOwnerConsent`, so the chat shows only the step's widget
  (no "Approve: …?" card whose yes would ask a second time and stayed after the click). The answer contract still
  treats the call as held. Web: `ConversationTraceStep.isAwaitingOwnerClick`, the step reads as waiting.
- **Added: approved orders — the owner's click on one step.** With
  `AI.ownerConsent.stepConfirmation.byButtonInChat` (default `false`; `openHours`, default 24) a gated step in the
  owner's own chat conversation no longer goes through the decision model: the consent step stores the exact call
  (`AgentStepConfirmation`, table `AgentStepConfirmations`: tool, package class, arguments, content hash over tool and
  arguments with sorted keys, target and consequence line, status OPEN / RUNNING / EXECUTED / FAILED / DISCARDED /
  EXPIRED / SUPERSEDED) and answers `OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK`
  (`OwnerConsentVerdict::awaitingOwnerClick()`: nothing done yet, do not ask for a yes, do not call again). The tool
  writes the widget `OwnerStepConfirmation` (`OwnerStepConfirmationConversationWidget`, tools only). The owner's click
  (`AgentConversationStepConfirmationsTrait`: `GET …/{aiConversationId}/stepConfirmations/{stepConfirmationId}`,
  `POST …/execute` with `contentHash`, `POST …/discard`) claims the row OPEN → RUNNING (compare-and-set), checks the
  hash again and runs the stored call through `MCPToolExecutorService::execute()` as the owner's direct call
  (`AgentToolCallProvenance::$stepConfirmationId`; the consent step and the mandate gate let exactly that call pass);
  the outcome reaches the conversation as a signal `AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION` and the
  agent continues. A newer step of the same tool supersedes an older open one; an open step expires after `openHours`.
  The phone line, transient eval conversations and a host without the setting keep the decision model
  (`OwnerConsentsService::isStepConfirmedByButton()`). New `AgentToolCallProvenance::$toolPackageClass`, set by the
  executor. Purge: `AgentStepConfirmations.aiConversationId` is removed by its FK cascade.
- **Added: approved orders — permissions of an application's own action classes.** Kind
  `ScheduleOrderPermissionProposal::KIND_ACTION_CLASS` (`actionClass`, `scope`, `scopeRecordId`) maps to the
  constraints class a host registers in `AgentMandate::CONSTRAINTS_CLASSES_OF_ACTION_CLASSES`
  (`AgentMandate::findConstraintsClassOfActionClass()`, `AgentMandateConstraints::fromPermissionProposal()` /
  `toPermissionProposal()`); such a permission names no connection. `AgentMandateStepDecision::covered()` carries the
  covering row (`$coveringMandate`), the owner-consent step builds the step of a run under an order through the hook
  `OwnerConsentsService::buildScheduleStepForConsent()`, and the eval harness hook of `AgentMandatesService` may answer
  with unstored fixture rows (negative ids). A run purpose proposes the order of a schedule it runs
  (`ScheduleRunPurpose::proposeOrderConstraints()`, `AgentScheduleApprovalsService::findConstraintsProposedByRunPurpose()`).
- **Added: approving a legacy schedule.** `POST …/{scheduleId}/draftOrder` (`AdminAgentSchedulesTrait::draftAgentScheduleOrder()`,
  `AgentScheduleApprovalsService::draftOrderOfLegacySchedule()`) writes the draft of an order for a schedule stored
  before the approved orders (the task as it stands, the permissions the run purpose proposes); approving it makes the schedule
  managed. Without that click a legacy schedule runs as before.
- **Fixed:** `AgentsModule` owns `DDD\Presentation\Api\Admin\Mandates\`; the transition tools name
  `PENDING_APPROVAL` among the schedules that can be changed.

- **Added: approved orders — the admin surface.** `AdminAgentMandatesTrait` (`GET /list` with `scope=all`
  and QueryOptions, `POST /{mandateId}/revoke`; access hooks refuse by default) over the new
  `AgentMandateAdministrationService` and the value objects `AgentMandateListItem` / `AgentMandateListItems` (kind
  ORDER / PERMISSION / STANDING, bounds in words, the permission as `ScheduleOrderPermissionProposal` via the new
  `ScheduleOrderPermissionProposal::fromConstraints()`, schedule and connection labels, `lastUsedAt` from the DONE
  connection steps, `canBeRevoked`). `AdminAgentSchedulesTrait` gains `POST /create`
  (`AdminAgentScheduleCreatePostRequestDto`; hooks `findAgentSpaceIdOfNewAgentSchedule()`,
  `prepareAgentScheduleCreation()`) and `/update` takes `doneCriteria`, `timezoneIdentifier`, `perRunCostCapUsd` and
  `permissions`; `AgentScheduleAdministrationService::createRecurringSchedule()`, `createOneTimeSchedule()`,
  `setPerRunCostCapOfSchedule()`.
- **Fixed: a skipped occurrence no longer counts as a fire.** `refundClaimedOccurrence()` puts `lastFiredAt` back to the
  value before the claim (compare-and-set on the claim's stamp, seams `writeOccurrenceClaim()`,
  `writeLastFiredAtOfRefundedClaim()`, `writeOccurrenceRefund()`): a NOTHING_TO_DO or budget-pot skip kept the claim's
  stamp, so the hourly manual-fire rule refused "Run now" for an hour after a slot that never ran.
- **Fixed: an eval fire is never skipped for lack of work.** `fireEvalScheduleNow()` and the fire tail no longer ask
  `hasWorkForRun()` for an eval schedule (`AIConversationSchedulesService::isEvalSchedule()`).

- **Added: approved orders of schedules** (model, approval, gate). A schedule created from now on runs
  only under an order its owner approved: the task and what its runs may do without asking (mail to named recipients,
  a file write into a named folder, a post into named channels).
  - Mandates: scope `AgentMandate::SCOPE_SCHEDULE` (stored only), classes `ACTION_SCHEDULED_ORDER` and
    `SCHEDULE_ONLY_ACTION_CLASSES`, status `STATUS_PROPOSED`, columns `scheduleId` (FK cascade), `orderMandateId`
    (index), `constraints` (typed JSON, `Entities/Mandates/Constraints/`), `agentConnectionId` (FK set null),
    `grantSource`, `grantedByAccountId`, `approvedContentHash`, `draftHash`. The account lookups never return these
    rows (`findMandatesForAccount(…, includeScheduleBoundRows: true)` for a screen); `grantMandate` refuses their classes.
  - `AgentScheduleApprovalsService`: drafts, the owner's approval as a compare-and-set on the draft hash
    (`approveDraft()`, owner only), `grantOrderByConsole()` for installers, the end of an order on an edit of the
    hashed fields, on new permissions and on a revoke (a draft as the way back).
  - Schedules: status `PENDING_APPROVAL` (live, never fires), column `requiresApprovedOrder`, transitions
    `OPERATION_APPROVE` and `OPERATION_REQUIRE_APPROVAL`, refusal `REFUSAL_NO_APPROVED_ORDER`; a schedule with approval
    evidence is archived instead of removed; a waiting one-time draft whose moment passed expires
    (`app:agent:fire-due-schedules`); the spawn stamps `RunSettings::$orderMandateId` and lists the permissions in the
    seed, or skips with `OCCURRENCE_SKIP_REASON_NO_APPROVED_ORDER`.
  - The gate: `AgentMandatesService::decideScheduleStep()`, asked by the connection gate before the level rule (an
    uncovered step opens an approval request, also under SEND_BY_RULE; a covered one is audited with
    `AgentConnectionAction::$agentMandateId`), by the owner-consent step
    (`OwnerConsentVerdict::FAILURE_NOT_COVERED_BY_ORDER`) and by the mandate gate of the executor.
  - Tools: `permissions` on the task tools (`ScheduleOrderPermissionProposal`), the widget `ScheduleOrderApproval`
    (written by tools only; a block of it in the model's text is removed, `ConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY`);
    admin routes `GET …/{scheduleId}/draft` and `POST …/{scheduleId}/approve`.
  - **Adoption:** the new columns (DDL), then the regenerated models. Schedules stored before stay legacy and run as
    before. A host installer that creates a schedule approves it with `grantOrderByConsole()`, or the schedule waits in
    `PENDING_APPROVAL`. A host query of its own over the mandate table excludes `scopeType = 'SCHEDULE'`. The React
    component of the widget is not part of this change.
- **Added: the provider's HTTP status on the connection exceptions.** `AgentConnectionRefusedException` and
  `AgentConnectionProviderException` carry it as a typed field (`AgentConnectionProviderStatusTrait`:
  `getProviderStatus()`, `::withProviderStatus()`, `::findProviderStatusOf()` through the gate's wrapping), set by
  `GoogleDriveWorkspaceClient`, the Google adapter's download and the fake drive adapter. Callers (ddd-clouddrive's
  connected drives: folder gone, access denied) decide by it instead of the sentence. Not part of error JSON.
- **Fixed: a provider's failure through the gate is an `AgentConnectionProviderException` again.**
  `AgentConnectionOperationsService::callProvider()`, the Google token refresh and the Slack adapter passed `0` as the
  second constructor argument, which the DDD exception takes by reference: PHP threw an `Error` instead (every provider
  5xx or transport failure through the gate answered 500 after it was counted and audited). They pass `previous:` by
  name now.

### What an application changes

- **Schema (additive).** New columns `AgentMandates.scheduleId`, `.orderMandateId`, `.constraints`,
  `.agentConnectionId`, `.grantSource`, `.grantedByAccountId`, `.approvedContentHash`, `.draftHash`;
  `AgentConnectionActions.agentMandateId`; `AIConversationSchedules.requiresApprovedOrder`; new table
  `AgentStepConfirmations`. Apply the schema diff before the release goes live, then regenerate the models.
- **Schedules.** A schedule created from now on waits in `PENDING_APPROVAL` until its owner approves the order; a
  console installer approves its schedules with `AgentScheduleApprovalsService::grantOrderByConsole()`. Schedules stored
  before stay legacy and run as before. Render the widget `ScheduleOrderApproval` on the routes `GET …/{scheduleId}/draft`
  and `POST …/{scheduleId}/approve` of `AdminAgentSchedulesTrait` (the npm package ships no component for it); mount
  `AdminAgentMandatesTrait` for a mandates screen.
- **Writes in scheduled runs.** Put `MCPToolAllowedInManagedRun(reason)` on the application's WRITE tools without a gate
  that its scheduled runs need; otherwise they are refused in a run under an approved order.
- **Mandates.** Write a mandate with `AgentMandatesService::persistWithoutEntityRights()`, never `update()`; an own
  query over the mandate table excludes `scopeType = 'SCHEDULE'`.
- **Step confirmation (opt-in).** With `AI.ownerConsent.stepConfirmation.byButtonInChat`: mount
  `AgentConversationStepConfirmationsTrait` on the chat's conversation controller and render the widget
  `OwnerStepConfirmation`. Translate the step-line templates of `OwnerConsentStepTexts` (`i18n/server-messages.json`,
  collected by `ddd-server-messages collect`) and of the application's own `OwnerConsentLine`s; the web key
  `Click on a step` is new in `i18n-keys.json`.
- Host duties in full: skill `ddd-module-agents-specialist` › host-duties, section 11.

## 0.14.8

- **Fixed: a delegation's status line never reaches the call as its answer.** `AgentCallTasksService::findAgentTaskOutcome()`
  skips a status-only `{preCallMessage}` line (a turn that ended after its announcement reads as working or failed,
  not as answered with "loading the numbers …") and removes the marker from the answer; `AgentVoiceSpokenAnswer::fromAnswerText()`
  removes it as well. Before, the voice model could read the marker back and the transcript stored it.
- **Fixed: a sentence a voice call left unanswered no longer shows a running turn.** A caller's spoken sentence with
  no answer when the call ended (the line broke, the caller hung up) is a record of the call: the package answers
  spoken requests only in the call or by the voice model's delegation, never by a text turn afterwards. The chat's
  activity derive no longer takes such an owner row (a `PHONE_CALL_ENDED` marker above it) for a turn in flight — no
  "working" line, no live trace, no Stop button — and the stop and cancel guards leave the conversation as it is
  (`AIConversationRunClaimsService::isNewestOwnerTextLeftBehindByEndedCall()`). Before, a stop wrote "I stopped here
  at your request" under a turn that never ran.
- **Changed: a stop before the turn did any step writes `Stopped.`** (`AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY`)
  instead of `STOPPED_BY_OWNER_REPLY` when no row of the stopped turn shows a model call, a tool call or another
  assistant row. An application with its own translations adds the key.
- **Fixed (web):** `./voice` exports `AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST` and
  `AGENT_VOICE_CALL_END_REASON_PROVIDER_STALLED` (0.14.7 added the end reasons but not the exports).

## 0.14.7

- **Fixed: a lost or stalled provider connection no longer ends a voice call as `COMPLETED`.** Two new end reasons of
  `AgentVoiceCall`: `PROVIDER_CONNECTION_LOST` (`END_REASON_PROVIDER_CONNECTION_LOST`) and `PROVIDER_STALLED`
  (`END_REASON_PROVIDER_STALLED`). The session worker's event channel closing without the provider's `session.closed`
  (WebSocket 1006, 1001, 1011, no code), or sending nothing for the new `limits.sidebandStallSeconds` (default 40)
  after the provider reported usage, is re-attached once; a second loss or a failed re-attach hangs up and ends the
  call `PROVIDER_CONNECTION_LOST`. The GPT-Live close reason `connection_lost` maps to `PROVIDER_CONNECTION_LOST` too
  (before: `COMPLETED`). A host that reads `endReason` (reports, follow-ups, its own screens) adds the two values.
- **Fixed: a model that does not answer is no longer taken for a quiet caller.** When the caller spoke last and the
  model said and delegated nothing since, the silence guard never asks "are you still there": after the new
  `limits.providerAnswerStallSeconds` (default 20) the model is reminded once per caller turn with the prompt
  `AI.Voice.ProviderAnswerStalled` (`AgentVoiceAIPromptNames::APP_AI_VOICE_PROVIDER_ANSWER_STALLED`,
  `AgentVoiceSessionContextsService::buildProviderAnswerStalledInstruction()`, prompt name override
  `getProviderAnswerStalledPromptName()`); a model still silent at `limits.speechSilentHangUpSeconds` is hung up
  without a goodbye as `PROVIDER_STALLED`. Audible microphone audio of the caller and `session.resumed` count as
  speech for the guard (only the level is measured; audio is never logged or traced).
- **Added: diagnostics of the provider connection.** The voice log (`voice-<date>.log` in the kernel's log directory)
  writes once a minute `LIVE <providerCallId> received events since the last line: <type>=<count>, …` (or `none`).
  New trace events of the worker (`AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_*`):
  `provider.sideband_closed`, `provider.sideband_stalled`, `provider.reconnecting`, `provider.reconnected`,
  `provider.connection_lost`, `provider.answer_stalled`, `provider.unresponsive`.
- **Added (web):** the band names the two ends (`Connection to %agentName% lost`, `%agentName% stopped answering`);
  the admin call screens show and filter them (`Connection lost`, `Provider stalled`, context
  `agent-voice-call-end-reason`). Six new keys in `i18n-keys.json`: an application with its own translations adds them.
- **Fixed: an oversized trace payload is cut once.** `AIConversationTraceEvent::setPayloadArray()` cuts the original
  text on every shrink attempt instead of nesting the previous cut document in itself.

## 0.14.6

- **Fixed: the purpose binding of a skill follows `inheritsFrom`.** `AISkill::isOfferedUnderPurposeName()` judges
  `onlyUnderPurposeNames` and `notUnderPurposeNames` against the purpose's own name and the purpose it inherits from
  (`AIConversationPurposesService::getPurposeNameWithInheritedPurposeName()`, one level, read once per process); the
  exclusion also against the delegation root and its parent. A schedule's own purpose that inherits from
  `Schedule.Run` is now offered and can load `Agent.TaskRunReports` (before: "skill … is not loaded"). A skill
  excluded from a parent purpose is excluded from its children too. A fired schedule run still starts without the
  purpose's `preloadSkillNames` (it carries no kickoff signal, `Schedule.Run` included): the run loads the skill.

## 0.14.5

- **Fixed: a tool call reads rows as stored.** Before every tool call, right after the renewed database session, the
  loop forgets what earlier calls of the turn loaded (`AIConversationAgentService::forgetLoadedEntitiesBeforeToolCall()`:
  Doctrine and virtual entity registries, every unit of work); a later `find()` no longer hands out, and a save no
  longer writes back, an earlier call's copy. Stamped as `forgetLoaded` in the call's `loopOverheadMs`. An inline
  sub-agent turn forgets before each of its own calls; a forked call runs in its own process and starts empty. A host
  tool that kept a loaded entity for a later call of the turn gets a new copy from `find()` there: pass ids. Works with
  every supported mgamadeus/ddd version; with mgamadeus/ddd 3.52.0 a write inside one call is read back by the same
  call as well.

## 0.14.4

- **Added: a run purpose may answer that a due occurrence has nothing to do.** `ScheduleRunPurpose::hasWorkForRun()`
  (default `true`) is asked in code for each due occurrence of a recurring schedule, after the eligibility and the
  budget pot, before any conversation exists. False skips the occurrence with the new reason
  `AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_NOTHING_TO_DO` (`isSkipReasonOfNothingToDo()`): no run
  conversation, no model call, the claimed iteration is given back (`refundClaimedOccurrence(reArmNow: false)`). A
  one-time schedule is never asked; a check that throws counts as work (warning log). A manual fire of a recurring
  schedule (`fireScheduleNow()`, `fireEvalScheduleNow()`) is asked too and returns null on the skip.
  `app:agent:fire-due-schedules` prints `Skipped: schedule <id> — NOTHING_TO_DO …` and counts it under "skipped
  (nothing to do)": the summary line has one count more, between "skipped (agent space/account not eligible)" and
  "skipped (other reason)" — a host that parses the line by position adjusts.

## 0.14.3

- **Fixed: a bookkeeping model that does not exist no longer stops a writing tool call.**
  `AgentToolCallRecordChangeCapture` skips a class of `BOOKKEEPING_MODEL_CLASSES` that is not there (a dependency
  installed without its generated models, e.g. `DBAIUsageLogModel` before ddd-ai 3.9.2) instead of failing with
  "Class not found"; that table is then captured like any other (`collectBookkeepingTableNames()`).
- **Fixed: a silent opening of a voice call is rescued.** The worker's request at ~4 s was conditional ("If you have
  NOT opened the call yet, do it now … If you already opened it, say nothing"), and gpt-live-1 took the second half: 0
  of 12 measured silent openings spoke before the caller did. The worker now sends the call's opening order itself,
  unconditional (`AgentVoiceSessionContextsService::buildOpeningRequestInstruction()`, word for word the opening seed
  row), at ~4 s as `session.instructions.append` and, when the line is still silent, at ~8 s as
  `session.commentary.append` (`AgentLiveVoiceSessionsService::sendOpeningRequestWhenTheLineIsStillSilent()`, new
  constants `GREETING_SECOND_NUDGE_AT_TICK`, `GREETING_LATEST_RUNNING_SECONDS`). Whether the call is open is decided
  by the worker: none after the model's or the caller's first words, none from a worker that attached to a call older
  than 20 s. Measured on silent openings: gpt-live-1 97/98 opened by the first request, gpt-live-1.1 40/40.
- **Fixed: a voice sample is asked for in the form of a call's opening and a silent one is spoken again.**
  `LiveVoiceSampleSynthesizer::buildSessionStartEvent()` asks "Start of the call: you speak first, right now, … say
  exactly this sentence, once" (the earlier "Say exactly this, now" left gpt-live-1 silent in 22 of 66 sessions, the
  opening form in 3 of 148); `synthesize()` runs a second session when the first ends without speech, cut short or
  could not be opened (`MAXIMUM_ATTEMPTS`, `synthesizeInOneSession()`); every opened session is booked.
- **Added: `directiveInheritance` on purposes; a schedule purpose adds its body after `Schedule.Run`'s.** A child's
  non-empty body replaced the inherited directive, so a schedule purpose had to copy `Schedule.Run`'s body to keep the
  run's rules. `directiveInheritance: append` (read after the merge; `Schedule.Run` declares it) adds the child's body
  after the parent's (`AIConversationPurposesService::combineInheritedDirective()`; a body without a heading of level
  1 or 2 gets `## <purpose name>`, so it never continues the parent's last marked section); `replace` stays the
  default for every other parent. `Schedule.Run`'s send rule now names the report only: beyond the report a run sends
  nothing, unless a section of its purpose names messages that are its work (the CHAT section said "nothing is sent;
  do not call a send tool", which a support run read as a ban on customer replies). **Behaviour:** a schedule purpose
  whose body was meant to replace `Schedule.Run`'s sets `directiveInheritance: replace`.

## 0.14.2

- **Fixed: a clear explanation and the owner's yes now pass the owner-consent step of a connected-drive write.** The
  step of `createFile` named a folder id, and its "consequence" was the file's text, so the consent check could never
  match the agent's explanation ("step explained" 0.09–0.68 against 0.90, four refusals after a
  typed and a picked yes). A file write now names its step in the owner's terms from the provider
  (`AgentConnectionOperationsService::applyFileConsentLines()`, `AgentConnectionFileTargetPlace`): file, text and drive
  or folder by name, with a real consequence; trash, rename and move name the item by its name. The approval request
  keeps its lines. A new text file whose name, whole text and drive the agent showed — in its text or in the question
  of its own `askOwner` widget — is the shown content (`findShownFileContentMessageIndex()`;
  `OwnerConsentsService::addShownContentLine()` accepts the agent's own `askOwner` question). Unclear, unexplained,
  other-target and non-yes answers stay refused (fixture `tests/Fixtures/Decisions/OwnerConsent.ConnectionFile.json`).
- **Fixed: a shared drive is named by its own name.** `GoogleDriveWorkspaceClient::getDriveItem()` reads the name of
  a shared drive's top folder with `drives.get` (`files.get` answers `Drive`). Roots stored with the generic name are
  corrected in the management view (stored by a request that writes) and by `markLostRoots()`, which also takes a name
  renamed at the provider and tells the roots-changed listeners.
- **Fixed: `external/<provider id>` is taken as that provider id** by the connection drive tools (`createFile`'s
  `parentFolderId`, `itemId` of rename, move, trash and the document tools;
  `AgentDriveStoresService::findProviderItemIdBehindReferencePrefix()`).
- **Added: `listConnections` says why a level is lower here** (`AgentConnectionSummaryDto::$lowerLevelNote`,
  `AgentConnectionsService::explainLowerLevel()`): only for its owner in a conversation others read, not released to
  this space, or capped by the release — with what helps, in the application's names of the visibility options
  (`getOwnerFacingText()` keys `visibility.ownerOnly`, `visibility.agentSpace`); the web type `AgentConnectionSummary` carries the optional
  `lowerLevelNote`).
- **Added: owner-consent fixtures can carry the `askOwner` widget** the owner answers (`widgetQuestion`,
  `widgetOptions`, `shownContent: "widget"`) in `app:agent:decision-fixtures`.

## 0.14.1

- **Changed: the default model of the OpenAI live provider is `gpt-live-1` again** (`provider.openAiLive.model` of
  `agentVoice.php`, `OpenAILiveVoiceProviderAdapter::LIVE_MODEL`): it sounds more natural and answers a little faster
  than `gpt-live-1.1`. Same events, voices and price; no wire change. An application that wants `gpt-live-1.1` sets
  `model` in its own `agentVoice.php`; one that already sets it keeps its model.

## 0.14.0

- **Design roles for a host's design language (web).** New optional `--agents-*` roles, each read with today's look as
  its fallback, so a host that sets none sees no change: the steps of a turn as a card (`--agents-steps-surface`,
  `-radius`, `-padding`), the strong pill of the view mode switch and of Stop (`--agents-pill-active-bg`, `-fg`,
  `-shadow`, `-hover-bg`), the primary action of the `shimmer` button (`--agents-primary-action-bg`, `-fg`, `-hover-bg`),
  the composer's edge and focus edge (`--agents-composer-edge`, `--agents-composer-focus`), the card shadow on the chat
  (`--agents-card-shadow`, the Sass `$chat-surface-shadow`), the task plan's marks (`--agents-plan-done`, `-done-fg`,
  `--agents-plan-running`, `--agents-plan-you`, `-you-fg`, `-you-edge`; in the step drawer
  `--agents-plan-section-running`, `--agents-plan-section-criterion`, `--agents-plan-detail-shadow`; "Done when" is
  its own section tone `criterion`), the highlight of a jumped-to row
  (`--agents-highlight`, `-edge`), the display face of titles and figures (`--agents-font-display`, `-weight`) and the
  day separator as a pill (`--agents-day-pill`, `-edge`, `-padding`, `-height`, `-gap`, `-mark`, `-mark-display`; its
  label now sits in one `span` of its own) and the call marker (`--agents-call-marker`, `-fg`, `-shadow`, `-height`,
  `-padding`, `-weight`, `-icon-bg`, `-icon-fg`, `-started-bg`, `-started-fg`, `-meta`, `-meta-weight`). README ›
  Stylesheet and theme lists them.
- **Follow-up meta tools join on demand.** `check_delegations`, `message_sub_agent`, `wait_for_sub_agents` join the
  offer after the conversation's first `delegate`; `set_task_status` and `get_task_plans` after its first task plan (a
  seeded plan: from the first call). They stay for the conversation, also after a compaction or a cold start
  (`AIConversation::hasDelegationHistory()` / `hasTaskPlanHistory()` read the stored rows once per conversation object,
  `AIConversationMessagesService::findCalledToolNamesOfConversation()`). Under append-only loading they join through the
  history (the `call_tool` block "Tools added now", else an `additional_tools` item), so the cached top-level tools never
  change for them. New: `AgentMetaToolFollowUps`, `AgentOfferedToolsInputs::$hasTaskPlan`,
  `AgentPrefixEpoch::$metaToolFollowUpNamesFromTheStart`, option `offersMetaToolFollowUpsFromTheStart` (default false),
  override points `AIConversation::unlocksMetaToolFollowUps()` and `offersMetaToolFollowUpsFromTheStart()`. A delegation
  child never gets the delegation follow-ups. `delegate`'s description is shorter (the follow-ups describe themselves;
  the skill enum rides only the call's own `skill_names`), `set_task_status` carries no tick rules (they stand with the
  plan in every call).
- **`wait_for_sub_agents` without wasted calls.** It is offered only on a turn run-end notifications alone opened while
  another sub-agent runs, also under append-only (it joins through the history there, never on the owner's turn of
  the `delegate` call; a host offering the delegation follow-ups from the start keeps it from the first call). A call
  whose other sub-agents ended while it was made is no refusal any more: COMPLETED with
  `WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_TEXT`, the turn goes on and answers (`isTurnEndAnswer()`); the description
  names when not to call it.
- **The widget kit rides the skill `Agent.Widgets`.** The base prompt's `Widgets` section keeps the core (that widgets
  exist, when a widget beats text, where it comes from) and the widgets written without a skill
  (`{%DIRECTLY_WRITTEN_WIDGETS%}`, `ComposedViewKitSpec::buildDirectlyWrittenWidgetsSection()`); the `ComposedView` kit and
  the full presentation rules move to the instructions-only skill `Agent.Widgets` (`AISkill::AGENT_WIDGETS`, bound with
  `[]`; a host binding re-lists it), whose `{%COMPOSED_VIEW_KIT%}` is filled per model call
  (`AgentModelInput::fillWidgetKitPlaceholdersOf()`). `findWidgets` loads it when it leaves a composition (override point
  `AgentToolCallDispatchService::findWidgetKitSkillNameToLoad()`). A host prompt that still carries only
  `{%COMPOSED_VIEW_KIT%}` keeps kit and direct widgets there.
- **Sub-skill candidates on every root.** `baseSubSkillCandidateNames` is read on every root, no longer only on a base
  skill: once the root is loaded (picked by the roots pass and without sub-skills of its own, loaded in an earlier turn,
  or loaded by the chat model) one candidate question asks over the candidates whose root is offered and not loaded;
  a pick loads root and candidate. New override point
  `AgentSkillPreloadDecisionsService::buildSubSkillCandidateQuestion()`; the lint checks the bound candidates of every
  bound root. `Agent.Files` gets a catalog line of its own (no longer "the base of the file area").
- **The application decides who sees what of the turn trace.** New override point
  `AgentTraceViewPolicyService::findPolicyForReader(Account $reader, ?AIConversation $conversation, string $surface)`
  (surfaces `SURFACE_CHAT`, `SURFACE_INSPECT`) answering the value object `AgentTraceViewPolicy`
  (`maxDetailLevel`, `defaultDetailLevel`, `isSwitchShown`; `AgentTraceViewPolicy::of($max, $default)` lowers the
  default to the maximum, an unknown maximum fails closed to RESULT, the switch is hidden when one level is allowed).
  Package default = the behaviour before: chat STEPS, inspection DEBUG.
- **Third trace level `RESULT`** (`AgentTraceOptions::DETAIL_LEVEL_RESULT`, order RESULT < STEPS < DEBUG): the answers
  only, no steps and no step figures (`AgentConversationTraceService::reduceTurnTraceToResult()`); the file changes
  answer an empty list, the chat's diff of a change 403. `AgentTraceOptions::resolveDetailLevel()` takes a third
  argument, the default level of a request that names none.
- **`traceViewPolicy` reaches the client** on `AIConversationGetResponseDto` (the conversation read; null on the write
  routes), `AIConversationTraceGetResponseDto`, `AdminAgentConversationGetResponseDto` and
  `AdminAgentConversationTraceGetResponseDto`. Regenerate the web SDK.
- The hooks `isAgentDebugAllowed()`, `findAllowedTraceDetailLevel()` (`AgentConversationTraceTrait`) and
  `findInspectTraceDetailLevel()` (`AdminAgentConversationsInspectTrait`) are thin delegations to the service; the routes
  ask the policy of the conversation they read (`findTraceViewPolicy()`, `findInspectTraceViewPolicy()`). **Migration:**
  a host that overrode one of the hooks moves the rule into a same-path subclass of `AgentTraceViewPolicyService`. The
  DEBUG-only reads (context composition, sent payload, tool-call result) now check the level after the conversation is
  found (an unknown id answers 404 before 403).
- **Web: the trace view policy on the client.** `ConversationTraceLevel` gains `RESULT`; `ConversationTraceViewPolicy`
  arrives on `AgentsConversation.traceViewPolicy` (conversation read) and `ConversationTurnTraces.traceViewPolicy`
  (`mapWireTraceViewPolicy`, exported from `/client`). `TraceViewModeSwitch` takes `allowedViewModes` (one mode or
  none: no switch); `isVerboseAllowed` is deprecated and only the fallback. Helpers in `/chat`:
  `resolveAllowedTraceViewModes`, `traceViewModesOfPolicy`, `clampTraceViewMode`, `defaultTraceViewModeOfPolicy`,
  `traceLevelOfViewMode`, `TRACE_VIEW_MODE_OF_LEVEL`.
- **Web: a host frames the canvas** (`AgentsEnvironment.canvasLayout`, `AgentsCanvasLayout`): `showsCloseButton`,
  `showsDividerToggle`, `showsNarrowReopenControl`, `chatColumnMinWidthPx` (caps the default split and every pull),
  `boxedInsetPx`, `paneSurface: "none"`. Defaults keep the package's chrome. A canvas body names itself with
  `useCanvasLabel(label)` (`/renderer`); the chat passes it to the `SplitView` as `sideLabel`.
  `canvasWidthLimits` / `clampCanvasWidth` take the chat minimum as an optional third/fourth argument.
- **Behavior for every host.** The steps head and the Short chip of a turn name
  its length only from 30 s on (`MIN_SHOWN_TURN_DURATION_MS`; the verbose view keeps every length); the call marker
  writes a call's length as `m:ss min` (`0:19 min`, was `19s`; text key `%clock% min`, context `voice-call-length`);
  the day separator's text sits in one wrapper `span` (`daySeparatorLabel`) of its own. A host that reads or styles
  these by text or DOM shape checks them.
- **Date and time in the chat** (web, opt-in). `AgentChat` / `AgentChatController` / `ConversationView` take
  `messageTimes` (`"turns"` | `"everyMessage"`, default null = no change): a day separator per calendar day in the
  owner's zone, a time head before a turn that starts more than 20 min after the message before it
  (`MESSAGE_TIME_PAUSE_MS`; the agent's steps never cause one), "finished HH:MM" under the last answer of a turn longer
  than 20 min, the exact time as `<time dateTime>` (tooltip on hover, tap line on touch). New
  `AgentsConversationMessage.createdAt` (the moment, from `changeHistory.createdTime`; `createdDate` stays the date
  only); the package's HTTP client maps it. The call marker shows its start time. Pure `buildMessageTimeMarks()`,
  `createMessageTimeFormat()`, `useMessageTimeFormat()`, `formatCallLength()`; text keys `Yesterday` (`chat-day`),
  `finished %time%` (`chat-turn-end`), `%clock% min` (`voice-call-length`).
- **The owner deletes a conversation softly.** `DELETE /conversations/{id}` (`AgentConversationWritesTrait`) calls
  `AIConversationsService::deleteByOwner()`: `AIConversation::$deletedAt` is set, owed work cleared
  (`agentTurnOwedAt`); 400 while the run is in flight (RUNNING, AWAITING_DELEGATES, QUEUED), 404 for an unknown, foreign
  or already deleted conversation. Lists, search, recall, subject lists and the reopen / reuse reads leave out a deleted
  conversation and every conversation of a deleted root (`DBAIConversations::restrictToConversationsNotDeletedByOwner()`,
  `AIConversation::isDeletedByOwner()`). Rows stay until a purge; `AIConversationsService::delete()` keeps its hard
  delete. **Schema:** new column `AIConversations.deletedAt` — apply it before the new code runs.
- **Reply language of words without a language.** Owner words that carry none (a greeting, the agent's or product's
  name, emojis, a URL, an e-mail address, fewer than two running words) leave the reply to the configured language
  (`AIConversation::resolveUserLanguageCode()`), never to the previous turn's anchor; an explicit request and a standing
  directive decide as before. `AgentReplyLanguageDecision::writtenEvidenceIsUndetermined()`, `findWordsCarryingLanguage()`,
  `MINIMUM_RUNNING_WORDS`, `LANGUAGE_NEUTRAL_TOKENS`; `resolveByRecency()` takes `$writtenEvidenceUndetermined`;
  `writtenEvidenceIsInconclusiveForFirstMessage()` is deprecated. Override points in `AgentReplyLanguageDecisionsService`:
  `isWrittenEvidenceUndetermined()`, `findNamesWithoutLanguageEvidence()`, `getLanguageNeutralTokens()`. The record
  and the trace line `turn.replyLanguage.decided` carry `writtenEvidenceUndetermined`. Decision fixtures: case key
  `configuredLanguage`.
- **The work plan as a tree with a detail view** (web + trace). `AgentTraceTaskPlanItem` carries `shownStatus`,
  `statusNote`, `requiresUserAction`, `retryable`, `isSeeded`, `isPreResolvedAtSeed`, `closesItself`,
  `wasClosedByPlatform`, `doneCriterion`, `customerProgressStepKey` (STEPS) and `instruction`, `skillNames`,
  `declarations` (`AgentTraceTaskPlanItemDeclaration(s)`), `evidenceMessageIndex`, `platformResolvedAtMessageIndex`
  (DEBUG); a TASK_PLAN step carries `taskPlanRejections` at DEBUG (`AgentTraceTaskPlanRejection(s)`, read back with
  `TaskPlanUpdateRejections::readLinesOfRenderedBlock()`). Plan titles are cut at a word with "…"
  (`TaskPlan::TITLE_MAX_CHARS`, `shortenTitle()`, `readShownTitle()` for titles stored with the old cut). Web:
  `TaskPlanPane` as a tree with part progress, `TaskPlanDrawer` per plan and per item, `task-plan-tree` helpers; 43 text
  keys.
- **Voice: a refused session reaches the log.** `AgentVoiceSessionsTrait` logs the provider's refusal at ERROR (was
  WARNING, invisible behind a host's ERROR handler); `OpenAILiveVoiceProviderAdapter::describeRefusalBody()` turns an
  OpenAI error document into one line `type=… code=… param=… message=…` (message cut at 400 characters); other bodies
  keep the first 500 characters. The client still sees `provider_unavailable`.
- Theme: `--agents-view-modes-track` sets the rail of the view mode switch (`TraceViewModeSwitch`); unset it is the 6 %
  tint of `--agents-fg` as before.
- docs: the knowledge names everything 0.12.0 and 0.13.0 added (`knowledge-check.json`, gate `check --since v0.11.13`
  green): the file and connection tools (`readDocuments`, `renameFile`, `moveItem`, connected drives, drive roots,
  listeners) in `ddd-module-agents-tools-specialist` › agent-files-and-connected-drives; the admin endpoint traits and
  `./admin` screens and every `./admin` export (references admin-views, admin-exports); the browser trace pane exports
  of `./chat`, `./contract`, `./client` (web-trace-exports) and the trace value objects; skill catalog load sources,
  `baseSubSkillCandidateNames`, `openScreen`, `--purposes`, `anyOfSkills`, the eval outbound guard channels,
  `OwnerConsentReservations`, the overruled reply-language directive, reading a voice `provider_unavailable`; stale
  statements corrected (preload outcome events, control panel ownership, table count).
- docs: knowledge pass for 0.14.0 (`knowledge-check.md`, gate `check --since v0.13.0` green): the trace view policy
  helpers of `./chat`, `./contract` and `./client` (web-trace-exports, web README), `MessageTimesMode` /
  `MessageTimeMarks` / `MessageTimeFormat` and `CanvasLabelContext` (web README); canvas framing, message times and the
  design roles reachable from the widgets skill's description; the owner's soft delete from the main skill's
  description, with the read filters a host uses; plan titles cut at a word (loop › task plan); the doc lint of the
  skills green again (reader lines, values that are no code names).

## 0.13.0

- **Skill catalog "Loads by source".** Per skill the preloads (first pass, follow-up pass), the model's own loads and
  whether a preload was used: `GET /skillLoadSources` (`AdminAgentSkillCatalogTrait`), `useSkillLoadSourcesQuery`,
  `SkillLoadSourcesPanel` (`AISkillCatalogSkillLoadSources`, built from `AISkillCatalogTurnEventRows`).
- **Base skills preload sub-skills of other roots.** A base skill names them in `baseSubSkillCandidateNames`; the turn
  start asks one preload pass per loaded base skill over them, a pick loads root and sub-skill.
- **The open screen is a fact of the skill preload decision** (`openScreen`, from the UI state note) while `Agent.UI` is
  bound and a fresh visible client reported one.
- `app:agent:skill-token-map --purposes`: the skill part at each purpose's start (base skills, preloads, catalog lines).
- Eval expectation `anyOfSkills` fails a case when none of the named skills was loaded.
- **`readDocuments`** reads several drive documents in one call (`AI.documents maxDocumentsPerRead`, default 20); a
  failing document gets its own line. findFiles and listFiles send many files of a connected drive there instead of the
  sandbox; findFiles ends a fruitless search with one retry and a stop.
- **`renameFile` and `moveItem`** rename an item of a connected drive or move it within the same drive, each with the
  owner's yes; listeners tagged `ai.connections.drive_item_written_listener`
  (`AgentConnectionDriveItemWrittenListener`) are told after a rename, move or trash.
- A bare provider item id resolves to its connection through `AgentConnectionProviderItemResolver`; several matching
  connections are refused with their references.
- Sheet ranges compare by sheet name without quotes and `$` (`AgentConnectionSheetRange::buildA1ComparisonKey()`).
- **Connections for a list:** `AgentConnectionsService::findListedConnectionsOfAccount()` includes connections in ERROR
  (shown with their state, never read); readers keep `findUsableConnectionsOfAccount()`.
- `AgentConnectionDriveItem::$modifiedByName`: who changed a drive item last.
- Reconnect deep link `?connection=<id>&reconnect=1` (`AGENT_CONNECTION_RECONNECT_LINK_PARAMETERS`,
  `readAgentConnectionReconnectRequest`; `AgentConnectionsPanel` `reconnectRequest` / `onReconnectRequestHandled`).
- **Eval outbound guard for accounts, in-app messages and connections.** New channels `CHANNEL_IN_APP_MESSAGE` and
  `CHANNEL_CHAT_POST`, `EvalOutboundRecipientsService::checkAccountRecipients()` (the host's eval accounts are the test
  sink, an unlisted audience is blocked) and `checkRecipientWithoutTestSink()`. Connection stages on a real provider go
  through the guard; real-chat thread replies and approval posts are skipped in eval context. Outside eval context and
  on the FAKE provider nothing changes.
- `OwnerConsentReservations`: an object set of `OwnerConsentReservation`.
- Fixes: `addRoot` refuses a single file (a drive root is a folder or a shared drive, `ATTACHABLE_ROOT_KINDS`); the
  reply-language cue names a standing directive the owner's newer words overruled
  (`AgentModelInput::$overruledDirectiveLanguageCode`); an owner's message text keeps angle-bracket placeholders (no
  HTML purifier on the text, every output escapes it); eval result folder names are capped at 160 characters.
- Skill texts: `Agent.Connections.Overview`, `Agent.Connections.Documents`, `Agent.Connections.Files`, `Agent.Files`.

What an application changes: an application that sends to its own accounts in eval runs (mail, push, in-app messages,
chat posts) calls `EvalOutboundRecipientsService::checkAccountRecipients()` before the send and lists its eval accounts
through the eval accounts hook; nothing else is required.

## 0.12.0

Breaking: package classes and package ids renamed, tools renamed, admin response DTOs carry object sets. An application
must change the points under "What an application changes".

- **Agent admin and extended views.** Admin endpoints for conversations (list, metrics, compaction nodes, file
  changes, trace and inspection), quality (eval runs, failure groups), the control panel (spaces, budget meters,
  statistics, population), schedules and their runs, the skill catalog (purposes, usage) and connection drive roots;
  runtime settings with their change history (`AgentRuntimeSettingsService`, `AgentRuntimeSettingChangesService`);
  tool-call replay (`AgentToolCallReplayService`). The npm side exports the views as `./admin`. The work plan shows in
  the trace pane (blocked counts as not done, closed plans from the newest snapshot, each step can be jumped to).
- **Base skills.** A skill can be pinned as base (body and tools always there, `preloadBaseSkills()`, base totals in the
  catalog); frontmatter `preloadedOnImagePlaceholder` loads a skill once a tool result carried pictures.
- **Preload.** A sub-skill preload pass; `AgentPreloadOutcomeRecorderService` records the outcome as a turn event
  (`AgentSkillPreloadOutcome`, decision stats "Preload outcomes"); a support playbook preloads by purpose.
- **Agent.Files (base skill).** `findFiles` over every place (own drive, mounted spaces, external drives): kinds, `in`,
  changedSince/Until, min/maxSizeBytes, tags, place words, one-round answers with the first page or folder level and
  the next calls, place lines naming drive, connection and account; several named files get one `findFiles` each in
  one parallel round. `listFiles`, `readDocument`, `viewDocumentPages`, `showFiles`, `copyFiles` (one owner consent for
  the whole copy, a provider copy through `CopyingDriveAgentConnectionAdapter`, revision check, waits up to 20 s for the
  malware release). A reference resolver port for `external/<id>`.
- **Google Drive roots.** Rule roots (`AgentConnectionDriveRootRulesService`, releases in
  `AgentConnectionDriveRootReleasesService`), shared-drive fan-out, root kinds (all shared drives, whole account, rule
  kinds), search filters (`AgentConnectionDriveSearchFilters`), the gate line "Where: account · connection · drive ·
  target", mount names without numbers, `STEP_COPY_BATCH`.
- **File changes of a conversation.** `AIConversationFileChangesService` records the drafts of a tool call
  (`AIConversationFileChangeDrafts`) as `AIConversationFileChanges`; `AgentTextDiffService` builds the line diff.
- **Smaller.** Token map `--signature-form`; Agent.Tasks schedule parameter texts written once; dev/test command
  `app:agent:connections:answer-approval`.

### What an application changes

- **Package classes and ids** (machine-readable in `renames.json`, `ddd-renames`): `AgentTaskSchedulesMCPPackage` →
  `AgentTasksMCPPackage`, `AgentMemoriesMCPPackage` → `AgentMemoryMCPPackage`, `AgentVoiceCallsMCPPackage` →
  `AgentVoiceMCPPackage`, `WebSearchMCPPackage` → `AgentWebSearchMCPPackage`, `AgentConnectionsMCPPackage` →
  `AgentConnectionsOverviewMCPPackage`, `AgentDriveMCPPackage` → `AgentFilesMCPPackage` (`agent.drive` →
  `agent.files`), `AgentConnectionsDriveMCPPackage` → `AgentConnectionsFilesMCPPackage` (`agent.connections.drive` →
  `agent.connections.files`; its `searchFiles` / `readFile` are gone, the Agent.Files tools cover them;
  `trashDriveItem` and `createFile` stay). Update `skillPackages.php`, overrides and subclasses.
- **Skills.** The connections are one root, `Agent.Connections.Overview`, with the sub-skills Mail, Calendar,
  Contacts, Documents, Chat and Files.
- **Tool renames** (not in `renames.json`; eval fixtures, skill texts and host prompts that name a tool):
  listDriveFiles → listFiles, readDriveDocument → readDocument, viewDriveDocumentPages → viewDocumentPages,
  showDriveFiles → showFiles, saveDriveFile → copyFiles, findDriveFiles → findFiles, readFile → readWorkspaceFile,
  writeFile → writeWorkspaceFile, editFile → editWorkspaceFile, searchFiles → searchWorkspaceFiles. Removed:
  searchDrive, browseDriveFolder. Stored traces with the old names stay readable.
- **Admin wire shape.** Lists on the new admin response DTOs are object sets: `{"elements": [...]}`. The `./admin`
  types follow; `./admin` needs `@mgamadeus/ddd-admin-ui` 0.9.2 and `@mgamadeus/ddd-web` 0.18.0 or newer.
- **Schema.** New tables `AgentConnectionDriveRootReleases`, `AIConversationFileChanges`, `AgentRuntimeSettings`,
  `AgentRuntimeSettingChanges`; new columns `AgentConnectionDriveRoots.rootKind`, `.restrictedToAgentSpaces`,
  `AIConversations.environment`, `.evalRun`. Regenerate the models and apply the schema diff.
- **Modules.** ddd-clouddrive 0.7.0, ddd-agent-sandbox 0.3.0 and ddd-agent-browser 0.6.0 go with this release.

## 0.11.13

- **Recall seeds of another account.** The eval harness writes and deletes the `seedConversations` of a recall case
  with the rights restrictions lifted (`AgentEvalRunnerService::seedPersistedConversation()`,
  `deleteSeededConversations()`; the previous state is restored in a `finally`), so a seed with `ownerOperatorKind`
  (another account) is stored and cleaned up under a host whose conversation writes are restricted to the own account.
  Before, the write was refused and the delete failed silently. The drive itself runs under the owner's rights as
  before. Skill reference `evaluation-fixtures.md` names `agentSpaceId`, `ownerOperatorKind` and the operator write.

## 0.11.12

- **Conversation search across every readable agent space.** `searchConversations`, `readConversation` (also with
  `aroundMessageId`) and `SemanticSearchService::searchAcrossConversations()` can answer from the conversations of
  OTHER accounts in the spaces the acting account may read:
  - New host hook `AgentConversationRecallService::findSearchableAgentSpaceIds(Account): int[]`. **Default `[]`**:
    unchanged behaviour, the acting account's own conversations only. A host whose AgentSpace read rights say who reads
    a space returns the new helper `findAgentSpaceIdsReadableUnderTheRights(Account)` (the ids of every AgentSpace row
    under the read rights of the authenticated account; `[]` when the authenticated account is not the acting one).
  - The scope is `accountId = :acting OR agentSpaceId IN (:spaces)`
    (`DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces()`, `normalizePositiveIds()`), on both
    engines. Such a search and the read of a conversation it found run with the row rights of the conversation tables
    lifted (snapshot/restore in `finally`); every filter of the search stays in the query (customer-visible, no eval
    run, no sub-agent, no left-out purpose or initiator, no truncated message).
  - A conversation of another account is read only through `DBAIConversations::findConversationInSearchScope()`; a
    message named by id outside the row rights is located by its two numbers alone
    (`DBAIConversationMessages::findPositionOfMessageIgnoringRights()` → `AIConversationMessagePosition`,
    `AgentConversationRecallService::findPositionOfMessageIgnoringRights()`) and read only when its conversation is in
    the scope.
  - Of another account's conversation only the dialogue is searched: owner and assistant text in the message legs and
    in the messages a compaction node of the scope expands to (`DBAIConversations::findIdsOfConversationsOfAccountAmong()`).
    `AIConversationMessage::isDialogueText()`; `SEARCH_HIT_LOAD_COLUMNS` now loads `messageType`.
  - New host hook `describeOwnerOfConversation(AIConversation): string` (default `account #<id>`); a row and a
    transcript of another account's conversation carry `owner` (`AgentConversationRecallRow::$owner`) and the tool
    results say `of: …`.
  - The audience rule is unchanged. A host that makes a space searchable for other accounts answers
    `isConversationReadByOthers()` true for that space's conversations.
  - Signatures: optional trailing `array $searchableAgentSpaceIds = []` on `DBAIConversations::findRecallCandidatesOfAccount()`,
    `DBAIConversationMessages::findSimilarAcrossConversationsByEmbedding()`, `findByKeywordAcrossConversations()`,
    `buildVectorSearchQueryBuilderForConversationsOfAccount()`, `buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount()`,
    `restrictToConversationsOfAccount()`, `DBConversationCompactionNodes::findSimilarAcrossConversationsByEmbedding()`,
    `buildVectorSearchQueryBuilderForConversationsOfAccount()`, `SemanticSearchService::searchAcrossConversations()` and
    its three protected legs. New protected `findActingAccount()`, `findConversationOfSearch()`,
    `findRecallCandidatesInScope()`, `findSearchableAgentSpaceIdsOfActingAccount()`, `applyOwnerOfConversation()` and
    `SemanticSearchService::searchAcrossConversationsInScope()`. Backward compatible for subclasses that override none
    of these with a narrower signature.
  - The REST chat search (`searchAcrossConversationsGrouped()`) stays on the acting account's conversations: its
    results open through the chat routes, which load under the row rights.

## 0.11.11

- Web: the preview fixtures of `ContinueInPersonalSpace`, `ExtendConnectionPermission` and `MailDraftPreview` are
  exported (`./widgets/<Folder>/<name>.preview-fixtures.json`) and shipped below `dist/files/widgets/`, like the other
  widget fixtures; a host that reads the shipped fixture files sees them. A test checks that every fixture file below
  `src/widgets` and `src/kit` has its `exports` entry.

## 0.11.10

- Web: the signal-source parity fixture (`web/src/chat/signal-source-parity.json`) carries `CONNECTION_APPROVAL`
  (a case of the PHP registry since 0.11.8); a host test that compares the fixture with the registry passes again.
- Web: preview fixtures for the connection widgets (`ContinueInPersonalSpace`, `ExtendConnectionPermission`,
  `MailDraftPreview` with DRAFT, SENT and a body with a table and an image). The preview host stands in for the app
  hooks these widgets need (`startConversationInPersonalSpace`, `openConnectionPermissions`) when the app set none,
  and logs the click (`widget-preview-app-hooks.ts`); a hook the app set stays the app's.
- Web: the docs of the three widgets name the emitter `tool` (written during a tool call, never by the model) instead
  of `backend`, a value no other widget used.

## 0.11.9

- `readConversation` takes `aroundMessageId`: the dialogue around a message named only by its id (a signal, a link,
  an owner report); its conversation and number are found from it, so `conversationId` is optional then
  (`AgentConversationRecallService::readConversationAroundMessage()`, hook `findMessageToReadAround()`).
- Account boundary of a read by id: `readConversation` of another conversation reads only one of the acting account
  (`isConversationOfActingAccount()`), also for a role whose read rights cover every account.
- `searchConversations`' `onlySpaceId` takes the number of a space label: `AgentSpacesService::findAgentSpaceIdOfLabelNumber()`,
  the inverse of `buildAgentSpaceLabelForTheModel()` (default: the number is the id). An application whose label names
  its own entity overrides both; an unknown number is refused with the next move.
- The summary search of a space's conversation list also matches the summary's `outcome`.
- Docs: the context skill's recall reference describes the package's recall tools and their hooks.

## 0.11.8

- **Conversation search for every host (`agent.conversations`).** The package now carries what applications built
  themselves:
  - New tool `searchThisConversation(query, limit?)`: searches the conversation the owner talks in (the root of a
    delegation tree) by meaning and words, its messages and the regions of its compaction nodes
    (`SemanticSearchService::searchWithinConversation()`); long excerpts, the message number of each match; a failed
    index answers with a note (issue logged), never an error. Service: `AgentConversationRecallService::findThisConversation()`,
    `searchThisConversation()`, `isOwnConversation()`.
  - `readConversation` takes `aroundIndex` (a match's message number): the dialogue around it (a third of the page
    before it, default 10 messages), the match marked. The conversation the call runs in and its tree root are read
    under the read rights alone, without the recall switch and the audience rule.
  - `searchConversations` without a query lists up to 25 conversations (a period with `fromDate`/`toDate`); the
    current conversation and its tree root are left out of every search.
  - `searchConversations` hands its matches to the `ConversationSearchResults` widget: the result carries the top-level
    `groups` (`AIConversationSearchGroup[]`, the chat search's shape) and `query`, is a `ComposedViewBindableResult`,
    and names the ready block with `groupsFromToolCallId` = the call (`conversationSearchResultsWidget`, also in the
    markdown); the platform fills the groups when the answer is stored. Outside the loop no block is named.
  - `ConversationSearchResultsConversationWidget`: `WHEN_TO_USE` names `searchConversations` and `searchThisConversation`;
    a host's same-type subclass is needed only for a search tool of its own. The widget doc
    (`web/src/widgets/ConversationSearchResultsConversationWidget/…md`) carries the class's `SUMMARY` and `WHEN_TO_USE`
    again (its "When to use" named `recallConversation`, a host tool; a host test that compares class and doc failed
    once the host's subclass was gone).
  - Skill `Agent.Conversations`: this conversation, reading around a match, listing a period, showing the matches,
    telling a match as what it is (which conversation, who said it); `providesWidgetTypes: ['ConversationSearchResults']`;
    `decisionCriteria` within 200 characters (0.11.7 had 226; a host's catalog test may cap it).
  - The default closing line of the earlier-sessions text (`AIConversations::getSentenceOnReadingASessionInFull()`)
    names `readConversation` (skill `Agent.Conversations`).
  - Extension points stay the same-path subclass of `AgentConversationRecallService` (`isConversationReadByOthers`,
    `describeAgentSpace`, `findRecallCandidates`, `findReadableConversation`, `findOwnConversation`, `buildRow`,
    `buildRecallMessage`) and of `AgentConversationsMCPPackage`.
  - Backward compatible: the tool names and arguments stay; `aroundIndex` and the `forResult()` tool call id are optional.
- Web: `package.json` exports the widget docs of `ContinueInPersonalSpace`, `ExtendConnectionPermission` and
  `MailDraftPreview` (0.11.x shipped the widgets without them; the build has to copy the three `.md` files to
  `dist/files/widgets/` like the others).
- Fix: the search of a space's conversation list by summary (`DBAIConversations::findByAgentSpaceAndSearchTerm()`)
  read `LOWER()` over the JSON column `summary`, which PostgreSQL refuses; it now reads the summary's title and text as
  text (`JSON_FIELD_TEXT`) on both engines, and a `%` or `_` in the term is a literal character.
- `AIConversationSignalSource::CONNECTION_APPROVAL`: the core source the connection approval writes
  (`AIConversationMessage::SIGNAL_SOURCE_CONNECTION_APPROVAL`) is a case of the core enum (a platform statement; it
  starts no turn). A test keeps every core `SIGNAL_SOURCE_*` constant a case of the enum.

## 0.11.7

- Voice: with a fixed call language, speech in another language is side talk in the room; the agent does not answer,
  translate or hand it on (`Prompts/AI/Voice/LanguageFixed.md`). A delegated call task reads an e-mail address, phone
  number or web address heard only in the transcript back once, spelled out, before anything is sent to it (that is
  the one confirmation); side talk aimed at others is no request (`AgentCallTasksService`).

## 0.11.6

- **Security: no image in a mail the agent sends.** `AgentConnectionMimeMessageBuilder::buildHtmlBody()` renders the body
  through `AgentConnectionMailMarkdown` (a markdown image becomes its alt text) and removes any `<img>` before
  `Datafilter::sanitizeHtml()`: a remote image is a tracking pixel an injected instruction could plant in a mail the
  agent writes. Links stay. The web `MailDraftPreview` card shows an image of the body as its alt text too.

## 0.11.5

- **Connections: an explicit send order is the yes, at most one confirmation.**
  - `SEND_BY_RULE` also covers, in an attended run outside a chat thread and in a conversation only its owner reads,
    recipients the owner wrote in their own messages of the conversation (`findAddressesNamedByOwner`); internal
    recipients as before; removals still ask. In a conversation others read an address in a message names no recipient
    for the rule (`AgentConnectionsService::isConversationSharedWithOthers()`; the host's default answer is "read by
    others").
  - A mail send that waits for the owner's yes shows the exact mail once as the tool-written `MailDraftPreview` widget
    (DRAFT, one send button) and tells the model to write one short line — no copy of the mail, no `askOwner`. After a
    shown preview a refused consent tells the model never to ask again. A sent mail is shown as a SENT preview.
  - The tool-written DRAFT preview of exactly this content (`contentHash` = the step's hash, on a TOOL_MESSAGE row with
    `emittedBy: tool:…`) is the consent step's shown-content evidence (`findShownMailPreviewIndex`); the consent
    dialogue reads it as a WIDGET line (`composeShownMailPreviewText`). A block the model typed into its text never counts.
  - The owner-consent criteria name short send orders with typos ("senden", "snde", "schick", "raus"), the preview's
    button, and a bare "ok"/"ja"/"passt" right after the question as a yes.
  - Mails go out as `multipart/alternative`: the body as written plus its markdown rendered to HTML (Parsedown, safe
    mode, then `Datafilter::sanitizeHtml()`).
  - Skills `Agent.Connections.Mail` and `Agent.Connections.Overview`: call `sendMail` at once, one confirmation at most.
  - Decision fixtures: `"shownAs": "mailPreview"` cases; the connection-send fixture covers the preview and typos.
  - Web: the package renderer `MailDraftPreview` (DRAFT with one send button, SENT chip). A host that registered its own
    renderer with `replacesPackageWidget: true` can drop it.
- Fix: two by-reference notices in `OwnerConsentsService::addShownContentLine()`.

## 0.11.4

- **New: the skill `Agent.Conversations` (package `agent.conversations`, READ, parallel safe).** `searchConversations`
  searches the owner's earlier conversations in every space they may read (titles and summaries by word, messages
  through the chat's own search: fulltext, vector, rerank); without a query it lists the most recent. `readConversation`
  reads one page by page. Visibility is the chat's list and search (read rights, customer-visible, the owner's
  dialogue); every text is an untrusted passage. Audience rule: a conversation others read receives text only from
  conversations of its own space (`AgentConversationRecallService::isConversationReadByOthers()`, host hook, default
  true = fail closed; a thread of a shared chat channel always counts as read by others). Honours
  `isCrossConversationRecallEnabled()`. Bound in the package's `skillPackages.php`; a host that replaces the file adds
  `AISkill::AGENT_CONVERSATIONS => [AgentConversationsMCPPackage::class]` and answers the hook for its spaces.
  `Agent.Memory` points to it for what was said.
- Eval recall: a seed block may name its own space (`agentSpaceId`: id or `{{ref:agentSpace:…}}`) and owner
  (`ownerOperatorKind`, hook `AgentEvalRunHooksService::resolveSeedOwnerAccountId()`); the case key
  `expectAbsentMentions` fails a case whose answer leaks the text. The result row has a new column `leakedMentions`.

## 0.11.3

- Fix (web): the default glyph of `lockOpen` (a key, ⚷) differs from `lock` (⚿).

## 0.11.2

- **Fix (web): the `ContinueInPersonalSpace` and `ExtendConnectionPermission` widgets lay out as one row.** The widget
  surface's column direction won over the widget's own row, so the notice's flex basis became a 240px height and the
  button dropped below it; the notice and the button now sit in a row of their own inside the surface (wrapping on a
  narrow pane).
- **Fix (web): every icon name has a glyph in the package default.** 35 names of `AGENTS_ICON_NAMES` (among them
  `lockOpen` and `settings`, used by the new widgets) drew the fallback dot; the default glyph map now covers the whole
  list, and a test keeps it so.
- `ExtendConnectionPermission` documents that the block's `reason` is not shown (the widget shows its own interface text).

## 0.11.1

- **Decision fixtures: the owner-consent site.** `app:agent:decision-fixtures` runs `"site": "ownerConsent"` fixtures:
  each case's rows go through the live dialogue builder (`buildOwnerConsentDialogue`, `addShownContentLine`) and the
  live `decideDialogue`, scored on consent against the expectation. The fixture
  `tests/Fixtures/Decisions/OwnerConsent.ConnectionSend.json` covers a connection send with the shown-content evidence:
  an order to send what was shown is a yes, an unrelated, deferring or holding-back message stays no.

## 0.11.0

- **Web: the `ContinueInPersonalSpace` widget.** A notice and a button "Continue in your personal space" for a request
  that only a connection of the owner alone may answer, asked in a conversation others read. The click calls the new
  environment hook `startConversationInPersonalSpace(ownerText)`, which starts a new conversation in the owner's
  personal space; nothing goes back into the shared conversation. Without the hook, or without a `request` in the
  block, the widget renders nothing. The backend that writes it arrives with the agent connections.
- **Web: the `ExtendConnectionPermission` widget.** A notice and a button "Extend the permission" for a step that needs a
  level or provider permission an agent connection does not have yet. The click calls the new environment hook
  `openConnectionPermissions({connectionId, capability, level})` (type `AgentsConnectionPermissionTarget`), which opens
  the app's connection settings with that permission preselected. Without the hook, or without a connection, capability
  and level in the block, the widget renders nothing.
- **New: AgentConnections.** The agent works through an account's or a space's external accounts (Google mail,
  calendar, contacts, drive and native documents; IMAP/SMTP mail; Slack) under per-capability levels (READ … SEND_BY_RULE)
  with a gate in front of every provider call: the level, the stage guard (outside production only allow-listed
  recipients), send limits, the audit (`AgentConnectionActions`, external addresses hashed) and a person's yes for
  every outward step that needs one (in the conversation through the owner-consent step, unattended as an
  `AgentConnectionApprovalRequest` answered on the admin screen or in a chat thread; one answer wins).
  - Tables (all new; nothing changes on an existing table): `AgentConnections`, `AgentConnectionCredentialSets`
    (encrypted secrets), `AgentConnectionPermissions`, `AgentConnectionReleases`, `AgentConnectionActions`,
    `AgentConnectionActionTargets`, `AgentConnectionApprovalRequests`, `AgentConnectionAccountLinks`,
    `AgentConnectionAddresses`, `AgentConnectionThreads`, `AgentConnectionTriggers`, `AgentConnectionInboundEvents`,
    `AgentConnectionDriveRoots`. Every read path is behind `AI.agentConnections.enabled` (off by default).
  - Sharing: a connection is the owner's ("only me") or released to an agent space with a ceiling per capability
    (`AgentConnectionCapabilityCeilings`) and boundaries (`AgentConnectionScopeBoundaries`: folders, labels,
    calendars, contact labels and sources), both typed sets stored as JSON. In a conversation only a release to the
    conversation's own space counts (`AgentConnectionReach`); the management screens see every member space.
  - Google consent is incremental: the connect asks for the read scopes of the chosen capabilities plus identity; a
    higher level asks for its additional scopes first (`startOAuthReconsent`, `include_granted_scopes`) and takes
    effect only after the provider granted them (`AgentConnectionConsentRequiredException`, HTTP 409
    `consent_required`). A tool that needs a missing scope refuses and shows the owner the new widget
    `ExtendConnectionPermission`.
  - A connection the audience of a shared conversation may not see is refused there and offers the widget
    `ContinueInPersonalSpace` (`{request, reason}`); the reason comes from the host hook
    `AgentConnectionsService::getOwnerFacingText()`.
  - Outward steps carry typed arguments (`AgentConnectionStepArguments`); the approved content hash is taken over
    their stored form. The per-recipient limit counts exact targets (`AgentConnectionActionTargets`).
  - A merge of contacts deletes its donor: it needs the delete level and always a yes, also under a rule.
  - Mail triggers start a run only for a new mail of the poll window, inside the trigger account's label boundary,
    from a sender the mailbox's own server authenticated (trusted authserv-id, DMARC with an aligned header.from).
  - Skills `Agent.Connections.Overview`, `.Mail`, `.Calendar`, `.Contacts`, `.Files`, `.Documents`, `.Chat`; admin
    endpoints `AdminAgentConnectionsTrait`; OAuth callback per provider; Slack Events API and Socket Mode.
  - Config `AI.agentConnections` (`config/app/AI/agentConnections.php`): adapters, stages, limits, internal domains,
    `unresolvedSecretReferencePrefixes`.
- **Owner consent: evidence of shown content.** `OwnerConsentRequest::$shownContentMessageIndex` names the agent's own
  text row (never a widget or tool row) that showed a step's whole content (for a mail send: every recipient, the
  subject and the body, unchanged) before the owner's message; the AgentConnections gate fills it.
  `OwnerConsentsService` then reads that row into the dialogue (widget blocks the agent wrote into its text as their
  text fields), takes the evidence as the answer to "was the step explained", and leaves "did the owner agree" to the
  decision model at its normal threshold: a clear "send it" after the shown mail needs no second question, an unrelated
  message still refuses. Without the evidence nothing changes. The consequence line of a send is "It reaches
  <recipients>." `listConnections` carries `stageRecipientNote` outside production.

## 0.10.7

- **The newest row a tool wrote.** `AIConversationMessages::getNewestIndexOfRowWrittenByTool(string $toolName)` (pure,
  over the loaded set) and `AIConversationMessagesService::findNewestIndexOfRowWrittenByTool(AIConversation, string)`
  (the persisted, not truncated rows, whatever window is loaded): the highest `indexInConversation` of a TOOL_MESSAGE
  authored by TOOL whose row label (`signalSource`) is the tool's name, as `writeWidgetRow()` writes it; null when there
  is none. A block the model wrote into its own text never counts. For a purpose that closes a plan item on the card a
  tool delivered.
- **Fix (web): the owner's own message and the name of an agent space reach the app's text components as plain text.**
  `ConversationMessageUser` hands its prose, and `ConversationWidgetAgentSpaceHeader` the tooltip's explanation, through
  the environment's `escapePlainTextForText`, so an app whose `Text` or `Tooltip` replacement reads a string as markup
  shows them as written (before: markup in a customer message or in a business name was read as markup there). The
  prose line carries the test id `conversation-message-user-text`. With the default components nothing changes.

## 0.10.6

- **A seeded plan can grow.** New purpose frontmatter key `seededTaskPlanAcceptsNewItems` (default false). With `true`,
  a conversation of the purpose is offered `update_task_plan` on its seeded plan and may add top-level items and
  subtasks (one per ticket of a support run) and tick them; the seeded items keep their text, place and order and are
  never dropped (the existing update check). The planned turn's budget counts the added leaves
  (`6 + stepsPerPlanItem × leaves`). Without the key nothing changes: a seeded plan is still refused a rewrite.

## 0.10.5

- **A turn with a task plan has no step ceiling.** It gets 6 + `stepsPerPlanItem` (default 3) × leaf items, at least 12,
  with no upper bound; the turn's cost cap is the brake (the purpose's `maxTurnCostUsd`, else 2.00 for a raised turn;
  `runSettings` still win). Before, 60 capped it. A plan-less turn keeps 12. `plannedTurnMaxStepsCeiling` is now an
  optional ceiling a purpose sets; a step floor a tool or a loaded skill declares stays capped at 60 (or that ceiling).
  Check that every purpose with long plans has the cost cap it wants.

## 0.10.4

- **A purpose sets its turn budget.** New purpose frontmatter keys, read live by `AIConversationTurnBudget` (via the
  conversation's purpose, `AIConversationAgentService::buildTurnBudget()`):
  - `stepsPerPlanItem` (1–20, default 3): the steps a planned turn gets per open plan leaf (6 + n × leaves);
  - `plannedTurnMaxStepsCeiling` (at most 120, default 60): the ceiling of a planned turn and of a tool's or skill's
    step floor.
- **`maxTurnCostUsd` of a purpose now applies.** It was read from the frontmatter but used nowhere; it is now the cost
  cap of every turn of the purpose's conversations when the run settings name none (`runSettings.maxTurnCostUsd`
  still wins). A purpose that declared it gets that cap from now on: check the value.
- `AIConversationTurnBudget::buildForConversation()` takes the purpose as a fourth, optional argument. Nothing changes
  for a purpose without these keys.
- `ConversationMessageUser`: the `isGenericChat` prop was accepted but never read; it is now marked `@deprecated` and
  no longer destructured. A customer message renders the same in every chat; existing callers keep compiling.

## 0.10.3

- **Security — the owner-consent step fails closed.** Before, every call whose provenance named no stored
  conversation ran ungated: no consent, no standing-mandate lookup, no `decideMandateCoverage()` — also an agent's call
  in a transient conversation (an eval replay of a schedule firing executed a gated write that the host's hook refuses
  in production). Now `OwnerConsentsService` ungates ONLY an eval harness step (`$isEvalHarnessCall`) and a direct call
  without an agent: the executor marks the provenance it injects for a caller that passed none
  (`AgentToolCallProvenance::$isDirectCallWithoutAgent` — the HTTP-MCP server of the authenticated owner,
  executor-direct host code; `forDirectCallWithoutAgent()` for an operator's console call, used by
  the tool call of `app:mcp:documentation`). No provenance, or one without a conversation that is not marked, is refused
  (`OwnerConsentVerdict::FAILURE_NO_CONVERSATION`, "NOT DONE").
- New hook `OwnerConsentsService::isDirectCallerTheConsentGiver()` (default yes): a host whose HTTP-MCP clients are
  other agents answers no, and their gated calls are refused.
- A conversation without an id is decided like a stored one: the standing mandate and the host's hook run first, a
  replayed schedule run finds no owner (`noLiveOwner`), a transient chat case is asked of the decision model. It
  writes no turn event and no use record (a consent there is not single-use). Eval cases with gated tools that passed
  ungated before now meet the gate as in production.
- Real runs are unaffected: a schedule run, a delegation child and a background operation always carry a stored
  conversation (a child is refused as before: only the root can ask the owner).

## 0.10.2

- **A schedule may start its runs with a purpose of its own** (a pinned model, preloaded skills, a seeded task plan)
  instead of `Schedule.Run`. `AIConversationSchedule::getRunPurposeName()` / `setRunPurposeName()`; stored in the
  schedule's `runSettings` JSON (`RunSettings::$runPurposeName`) — no new column, nothing to apply in the schema,
  never copied onto a run. Allowed: a registered purpose whose class is `ScheduleRunPurpose` or extends it
  (`AIConversationPurposesService::findScheduleRunPurposeNames()`, once per process), whose `requiredFeatureFlags` the
  space has, and which the new hook `AIConversationSchedulesService::isPurposeAllowedForSchedule()` allows (default
  yes). `applyRunPurposeToSchedule()` / `applyRunPurposeToStoredSchedule()` set it and refuse with the allowed names.
  The fire path starts the run with that purpose and its `preferredModelName` as the run's model; a purpose that no
  longer qualifies runs as `Schedule.Run` with a warning (`resolveRunPurposeNameOfSchedule()`).
- The tools `startBackgroundTask`, `scheduleOneTimeTask`, `createRecurringTaskSchedule` and `updateTaskSchedule` take
  the optional `purposeName`; `getTaskSchedules` shows `runs as <purpose>` for a schedule that does not run as
  `Schedule.Run`. A host's admin endpoint calls the two service methods above.
- The runs of such a purpose count as schedule runs in the day context and are left out of the search across
  conversations like `Schedule.Run`.
- Purpose file of a schedule's run: `purposeClass: …\ScheduleRunPurpose`, `inheritsFrom: Schedule.Run`, then
  `preferredModelName`, `seedTaskPlanItems` and so on; an eval case runs it with `scheduledRun` and `purposeName`.

## 0.10.1

- **eval-tools stops like eval-suite.** SIGINT / SIGTERM, a `STOP` file in the run folder and a passed
  `--max-duration` stop the run gracefully: the queue is dropped, cases that change no live state are ended, writes
  finish and restore; a second signal ends every running case. A run in this process starts no further case. Before,
  eval-tools read neither signals nor the file, and a run whose shell was gone kept its parent and children running.
- **A host-wide `STOP` file**: `STOP` in the results folder (`AgentEvalResultFilesService::getHostWideStopFile()`) stops
  every eval-suite and eval-tools run of the host; a run started while it exists says so at its start.
- **`--max-duration=<seconds>`** for eval-tools and eval-suite (default: no limit): past it the run stops as on a first
  signal and prints `Stopped at max duration — N case(s) not run`. Shared in `AgentEvalConsoleCommand`
  (`configureMaxDurationOption()`, `requestStopForStopFilesOrDeadline()`, `describeStopRequest()`).
- **`--case` of eval-tools takes a comma list** like eval-suite's; a list runs in child processes like a whole fixture.
- **Driver prompt: an open yes question is answered.** The simulated owner answers a shown step that asks for a yes
  from its facts and never says `[DONE]` or `[GIVE-UP]` while it is open; `[DONE]` only when every part of the goal is
  confirmed (a reply counts once it is reported sent). Before, a partial result read as the goal and the case failed as
  "reply never sent".

## 0.10.0

A standing mandate can replace the per-step owner consent of a tool that says so — the agent can take a class of
steps on its own (in unattended runs too) and leave single cases to a person.

- **`MCPToolRequiresOwnerConfirmation(coveredByMandateActionClass: '…')`.** An active TIME_WINDOW or UNLIMITED mandate
  of that class for the conversation's account and space covers the tool's consent step: `reserveOwnerConsentForStep()`
  answers `OwnerConsentReservation::OUTCOME_COVERED_BY_MANDATE` without a consent question; the write runs. The mandate
  is read live on every call: without one, after a revoke or an expiry the step asks the owner as before. A
  ONE_INSTRUCTION mandate never covers (it is granted from the same dialogue the consent step reads). The attribute
  without the argument behaves as before.
- **The host decides per call:** `OwnerConsentsService::decideMandateCoverage(AgentMandate, AgentToolCallProvenance,
  OwnerConsentRequest): OwnerConsentMandateCoverage` (same-path subclass; default covered). `notApplicable()` leaves the
  consent step (another context); `refused('<what to do instead>')` runs nothing, the model reads
  `NOT DONE — nothing was changed. <reason> Do not retry this step in this run.`, and the call is not marked as held for
  a confirmation.
- **Unattended runs** (a scheduled run, a sub-agent) are covered like an attended turn by the mandate of the
  conversation's account; a revoke stops the next covered step of a running schedule.
- **After an untrusted read** with `AI.untrustedContent.writeAfterUntrustedRead` not `off`, the executor does not hand
  the class on: the owner confirms the step themselves.
- **Record:** the `ownerConsent` turn event of a covered step has `decidedBy` `mandate` (refused by the host:
  `mandate:refused`), `coveringMandateId` and `coveringMandateActionClass`; `OwnerConsentVerdict::coveredByMandate()` /
  `refusedUnderMandate()`. `app:agent:decision-stats --site=ownerConsent` adds "Steps decided by a standing mandate".

## 0.9.0

Decision models read cut texts as cut, and the owner-consent decision gets more context where a cut kept a clear yes
from passing. The thresholds are unchanged; the normal path reads as much as before.

- **Every cut is marked.** A text a decision model reads is cut with a marker that says where and how much
  (`[… 804 characters cut at the start]`, `AgentDecisionTextCuts::keepEnd()` / `keepStart()`): owner consent, every
  turn-start site, stall recovery. An assistant text keeps its END (its question and offer), an owner message its START.
- **Fix: four turn-start sites read the start of the assistant text.** Reasoning effort, plan dynamics, direct widget
  and turn-start line cut the assistant text before the owner message to its FIRST 300 characters, so the question at
  the end of a long reply was missing and a short "ja" referred to nothing. They now read its end, like reply language
  and skill preload. Stall recovery reads the end of the stalled step's text.
- **Limits per decision in config.** `config/app/AI/decisionContext.php` (`AI.decisionContext`,
  `AgentDecisionContextSettings`): owner consent `lineCharacters` 700, `assistantLineMaxCharacters` 4000,
  `expandedLineCharacters` 12000; turn start and stall recovery 600 (owner message) and 300 (assistant text). An
  application replaces the file whole; a missing or invalid key keeps its default. The constants
  `MAX_LINE_CHARS`, `MAX_ASSISTANT_LINE_CHARS`, `MAX_OWNER_MESSAGE_CHARS`, `MAX_ASSISTANT_TEXT_CHARS` and
  `MAX_TEXT_CHARS` stay as the package defaults.
- **Owner consent: a context question and at most one second pass.** When a dialogue line was cut, the request asks a
  third question, `excerpt_shows_what_the_answer_refers_to`. When the first pass did not consent and the model says the
  excerpt does not show what the answer refers to (below `contextSufficientMinimum`, 0.5), or the owner's yes reached
  its threshold while the step-explained probability lies from `nearMissFloor` (0.5) up to its threshold, ONE second
  pass reads every line up to `expandedLineCharacters` and decides. A second pass without an answer leaves the first
  verdict (no consent). `secondPass: false` switches it off. A dialogue without a cut is asked exactly as before.
- **Visibility.** `OwnerConsentDecisionResult` and the `ownerConsent` turn event carry `dialogueWasCut`,
  `contextSufficientProbability`, `secondPassReason` (`contextInsufficient`, `nearMiss`) and the first pass's
  probabilities. `app:agent:decision-stats --site=ownerConsent` counts the passes and lists the newest refusals whose
  answer was clear while the step was not recognised.

## 0.8.7

- **Fix: a clear yes to a step with a long target was refused.** `ArgusAgentOwnerConsentDecision::buildState()` cut
  every assistant line to its last 700 characters, so an explanation that shows a long step (a reply with its exact
  text) lost its start and the step-explained probability stayed below the threshold. An assistant line now keeps its
  end up to `MAX_LINE_CHARS` plus the length of the step and the consequence, at most `MAX_ASSISTANT_LINE_CHARS`
  (4000; `getAssistantLineLimit()`). Owner and widget lines stay at 700; thresholds and questions are unchanged.

## 0.8.6

- **`rightsHeldByNobody` no longer asks a host to map the right of a switched-off feature that the rights catalogue
  lists.** A right that every declaring MCP package leaves unavailable is left out even when a rights constant class
  lists it too (`AgentAccountRights::RIGHTS`): `useAgentGoals` while the goal register is off, `useAgentMemory` while
  the memory store is off. It is reported once the feature is switched on. A right only a constant class lists is
  reported as before.

## 0.8.5

- **Fix: replacing a package widget no longer changes the module's `ComposedView` schema.** With
  `REPLACES_PACKAGE_WIDGET` the module's half was built from the application's class, so in an application the
  committed `composed-node-schema.json` (and the parity fixture's stub schema) read as stale: `widgetTypes` (and
  `embeddableWidgets` for an embeddable package widget) lost the replaced type. The module's half is now built from the
  replaced package class (`ConversationWidgetClasses::getReplacedPackageWidgetClassesByWidgetType()`,
  `ComposedViewNodeSchema::buildEmbeddableWidgetEntries()`); the application's part names the replaced types in
  `replacedPackageWidgets` (only when there are any) and carries the app's own embeddable entry; the web merge
  (`addComposedNodeSchemaApplicationPart`) drops the package's embeddable entry of each replaced type.

## 0.8.4

- **An app's widget replaces the package's widget of its wire name without extending it.**
  `ConversationWidget::REPLACES_PACKAGE_WIDGET` (PHP twin of the web field `replacesPackageWidget` of 0.8.3): of two
  classes of one wire name, the application's class with the flag stays and the package's is dropped, in either order
  of discovery; two application classes stay a build error. For an app whose widget of that name must not take the
  package class's behaviour (the package's `ImageGallery` is answerable, an app's own gallery may not be).
  `ConversationWidgetClasses::resolvePackageWidgetReplacingClassName()`, `isPackageWidgetClass()`.

## 0.8.3

- **An app keeps its own widget of a wire name the package now ships.** `ConversationWidgetEntry.replacesPackageWidget`
  (web): an app's entry with the flag takes the place of the package's entry of its name in
  `registerConversationWidgets()`; without it a name the package registers still throws, an app's own name registered
  twice always throws. The PHP side already lets a subclass of the package widget win; an app that used `ImageGallery`
  or `AttachedFiles` before 0.8.1 extends the package class there and sets the flag here.
- **Fix: `addGoal` answered a new goal as "already in the register" over a host store that does not set the id on the
  goal it gets.** `AgentGoalsService::persistGoal()` now puts the written row's id on the passed goal
  (`writeGoalCarryingItsId()`); the port docblock of `AgentGoalStoreService::writeGoal()` says so.

## 0.8.2

- **A goal of a standard node takes the node's done criterion as its success signal.** `addGoal` with a `blueprintKey`
  and no `successSignal` sets the signal to the node's `doneCriterionDescription` before the refusal hook sees the
  goal (`AgentGoalsMCPPackage::applySuccessSignalOfStandardNode()`); nothing changes without a bound provider, for an
  unknown node or a node without a criterion. New `AgentGoalBlueprintProviderService::findStandardNodeByKey()`
  (default: the node of `buildAssessedBlueprintForAgentSpace()`; an application may answer from its static tree
  without the assessment). An application that did this in `findReasonToRefuseGoal()` drops its own step.

## 0.8.1

- **New widget `ImageGallery`: pictures of any file source to look at or to pick from.** The block carries file
  references only (`media/901`, `drive/812`), never a URL: `title`, `name` (what the gallery is for, named in every
  reaction), `selection` `none` | `one` | `many`, `display` `inline` | `canvas`, `files[]` of
  `{reference, label?, caption?}` (at most 12, letters A–L by position). Tiles with the letter, a lightbox (PREVIEW,
  previous / next, Escape), the canvas body `imageGallery`. The pick posts a FRONTEND_WIDGET_CLICK signal, a stored
  contract pinned by `image-gallery-widget-contract.json`:
  `ImageGallery[ <name>]: the operator picked A (media/901)`, several
  `… picked 2 pictures: A (media/901), C (media/903)`, none `… the operator declined all pictures`.
  `ImageGalleryConversationWidget::readAnswer()` answers an `ImageGalleryPick` (letters, file references) and counts a
  letter only when the gallery shows that reference under it; `isDeclined()`, `isReactionToThisWidget()` (a named
  gallery ignores the picks of another), `addFile()`, `buildPickSentence()`, `buildDeclineSentence()`.
- **New widget `AttachedFiles`: the files an owner attached to a message, by reference.**
  `{files: [{reference, name, isImage}]}` (at most 12), sent with the owner's message (`sentInCustomerMessage`,
  shown above the bubble). `AttachedFilesConversationWidget::getFileReferences()`. Web: `AttachedFilesStrip` (chips with
  thumbnail, remove, running and failed uploads) and `buildAttachedFilesComposerWidget()` for `hostComposerWidgets`;
  the host uploads the files itself (its own store) and clears the widget in `onComposerWidgetsSent`.
- **New port `FilePreviewSource`: where file widgets read their pictures.** `registerFilePreviewSource({
  readPictureUrl(reference, variant: 'THUMBNAIL' | 'PREVIEW', signal) })` once before the first chat; typically the
  host's file route (`FileSourcesControllerTrait` `…/files/{source}/{id}/content?variant=`) fetched with the session
  and answered as an object URL. Without a source a tile says "Pictures are not connected here". `useFilePictureUrl()`
  for host widgets.
- Composed-view schema and parity fixture list the two new wire names; `public-api.json` and `i18n-keys.json`
  regenerated (12 new keys).
- No config or schema change.
- Docs: the widget table of the widgets skill lists `ImageGallery` and `AttachedFiles`.

## 0.8.0

**The goal register** (contributed against 0.7.8, released on 0.7.9). Off by default (`AI.agentGoals.enabled`); new
table `AgentGoals` only when a host switches it on and uses the package's store.

- New: the goal register. `AgentGoal` / `AgentGoals` hold what the owner wants to reach (holder `OWNER`) and what
  the agent pursues for them (holder `AGENT`), scoped like memory: an account, optionally one agent space. Horizon
  (`VISION`, `LONG_TERM`, `SHORT_TERM`), status (`PROPOSED`, `ACTIVE`, `ACHIEVED`, `DROPPED`, `PAUSED`, `BLOCKED`)
  and provenance (`USER_STATED`, `AGENT_DERIVED`, `CONFIRMED`, `PRODUCT_DEFAULT`, `LEARNED`) are typed constants
  validated with `Choice`. The goal carries its own rules: initial status from the provenance, reachable statuses
  (a `VISION` is never achieved, only an agent goal is blocked), parent rules (an owner goal never hangs under an
  agent goal, at most 3 levels), bitemporal versions (`validTo`, `invalidatedAt`, `supersededByGoalId`) and its line
  for the model, which names the space through `AgentSpacesService::buildAgentSpaceLabelForTheModel()`.
- New: `AgentGoalsService::persistGoal()` is the one write path of a goal. An exact restatement writes nothing unless
  it corrects the horizon, the target day or a dropped goal (then the old row is closed first, the new one written and
  the old one pointed at it); a near-duplicate (`areStatementsNearDuplicates()`, threshold
  `NEAR_DUPLICATE_SIMILARITY_PERCENT`) is written first and then supersedes the old row. Also
  `transitionGoalStatus()`, `findCurrentGoalsForScope()`, `findGoal()`, `invalidateCurrentGoalsOfScope()` and
  `closeGoalValidityWindow()`.
- New: `AgentGoalStoreService` is the host port of the register, like the memory store. Its default stores the goals
  in the package's table `AgentGoals` (read rights like memory); a host that keeps goals in rows of its own registers a
  subclass at the same path. A generated unique key keeps one current row per scope and statement.
- New: the switch `config/app/AI/agentGoals.php` (`AI.agentGoals.enabled`, default `false`). Code before schema: with
  the switch on and the table missing, every goal tool answers "not available" and nothing throws (a missing table
  is looked up again at most once a minute); `app:agent:check-installation` reports the missing table as a WARNING, and only
  while the switch is on and the package's own store answers.
- New: the tools of `agent.goals` (`AgentGoalsMCPPackage`, right `useAgentGoals`, an everyday right): `getGoals`
  (read, parallel-safe), `addGoal` (write; a goal the agent derives is stored as `PROPOSED` with a plain note asking the
  owner to confirm it; the marker `NOT SAVED AS THE OWNER'S GOAL` opens only a goal the application refused and the
  answer "not available") and `updateGoalStatus` (write). Each takes
  an optional `agentSpaceId` like the memory tools. The override point `findReasonToRefuseGoal()` lets an application
  refuse a goal before the write (default: accept).
- New: the standard goal tree. `AgentGoalBlueprint`, `AgentGoalBlueprintNode` (criterion, weight, assessment ✅ / ⬜ /
  ❔) and the set `AgentGoalBlueprintNodes`, keyed by the node key. The port `AgentGoalBlueprintProviderService` has one
  method, `buildAssessedBlueprintForAgentSpace()`; the package binds no tree. The tool `getGoalBlueprint` (package
  `agent.goals.blueprint`, read, parallel-safe) is offered only while an application registers a provider.
- New: the agent skill `Agent.Goals` (`config/app/AI/Skills/Agent/Goals.md`), bound in `skillPackages.php` to both
  packages; it is offered only while the switch is on. Developer reference: the context specialist's
  `references/goals.md`, the README section "Goals: the register is a host port too" and the config map.
- Adopting it in an application: (1) create the table `AgentGoals` from the package's model
  (`app:entity:show-sql` for `AgentGoal`) or register a store of your own at the path of `AgentGoalStoreService`;
  (2) set `AI.agentGoals.enabled` to `true` in the application's `config/app/AI/agentGoals.php`; (3) grant the right
  `useAgentGoals` (in the package's default `accountRights.php` every account has it; an application with its own
  `AI.accountRights` adds it); optionally register a provider at the path of `AgentGoalBlueprintProviderService` and
  override `findReasonToRefuseGoal()` or `areStatementsNearDuplicates()`.

- Changed: the skill binding lint accepts a further package of the same skill that adds one feature word to the
  skill's words (`agent.goals.blueprint` beside `agent.goals`, `agent.ui.window` beside `agent.ui`); before, such a
  package was a warning of `app:agent:check-installation`.
- npm 0.8.0 in lockstep (no web change).

## 0.7.9

- **`saveDriveFile` never asks the owner for a copy that is refused anyway.** New optional port
  `AgentDriveSavePrecheck` (tag `ai.agent_drive_save_precheck`, one per store name) with
  `findSaveRefusals(): AgentDriveSaveRefusals` (`AgentDriveSaveRefusal`: source argument and reason). On a
  `WRITE_WITH_CONSENT` mount the tool asks the target store's precheck first: the sources it refuses (not readable,
  kept out by the flow rule) become refused lines and are not put to the owner, the consent request names only the
  rest, and when nothing remains the answer is "Nothing was copied." without a question. A store without a precheck
  behaves as before. `AgentDriveStoresService::findSaveRefusals()`. ddd-clouddrive 0.5.4 ships the drive's precheck.
- Tools skill and its file-sources reference corrected: the picture goes to the model in the format of the tool picture
  store's wire profile (e.g. WebP); the mode constant is `MODE_READ_WRITE`; the tiers keep the sent bytes by their
  sha256, the conversation keeps the picture id; a decision's `requiresOwnerConsent` is met only by a consent mount
  (the agent cannot pass a consent itself).
- No config or schema change; npm 0.7.9 in lockstep.

## 0.7.8

- **Memory curation: the model of a call can be chosen.** `ArgusAgentMemoryCurationCall::useAIModel(AIModel $aiModel)`
  sets the model a curation call runs on; it wins over the model scope, the tier and the default name, and the call's
  attempt record (`AgentMemoryCurationModelCall::$aiModelName`) names it. The curation itself never calls it; an
  application that measures its curation on several models calls it in an override of
  `AgentMemoryCurationModelCallsService::loadCall()`.
- **Memory curation: the conflict provenance is built for the application.**
  `AgentMemoryCurationService::buildConflictProvenance()` builds with `AgentMemoryConflictProvenance::newInstance()`, so
  an application's subclass at the same path (its own wording of `describeStatedAgo()`) is the object the
  `MEMORY_CONFLICT` signal carries. An override that converted the package's object can drop the conversion.
- Tools skill, reference `file-sources-in-the-drive-tools.md`: why find tools live with the source and viewing in
  `agent.drive`, and a worked flow (find → `viewImages` → `saveDriveFile` → `showDriveFiles`) with requests, server
  call chains, answers, refusal and consent variants, and where each check sits.
- No config or schema change; npm 0.7.8 in lockstep.

## 0.7.7

- **New: the owner-consent thresholds are configurable** — `config/app/AI/ownerConsent.php` (`AI.ownerConsent`,
  `OwnerConsentSettings`): `minimumProbability.stepExplained` and `minimumProbability.ownerAgreed`, 0.90 each by
  default (unchanged behaviour). `OwnerConsentRequest::forAction()` copies them onto the request
  (`minimumStepExplainedProbability`, `minimumOwnerAgreedProbability`); `OwnerConsentVerdict::decided()` compares each
  probability with its own threshold. `OwnerConsentRequest::$minimumProbability` holds the higher of the two for
  display and is deprecated (no longer read). The consent turn event also records both thresholds. Host steps: none;
  an application that wants other values adds its own `config/app/AI/ownerConsent.php`.
- **Changed: the decision sites read the record of a bound conversation.**
  `AIConversation::buildStoredFactLinesForDecisions()` leads with one line `record of this conversation: <what the
  record is>`, from the description the working state stores since the conversation was bound
  (`AIConversationSubjectDescription::renderDecisionFactLine()`, constants `DECISION_FACT_PREFIX` and
  `MAX_DECISION_FACT_CHARS` = 200; without the record's name and link, which are third-party text). The skill-preload
  and reasoning-effort sites read it, so a sentence that names no record ("what is this about?") no longer leaves the
  preload decision without anything to choose by. It is the first line (the decision states are cut) and the same text
  in every call. A conversation without a record, or bound before a describer existed, reads what it read before. An
  application that overrides `buildStoredFactLinesForDecisions()` or counts the lines of
  `AgentSpacesService::buildStoredFactLines()` in a test sees one more line for bound conversations. No table change.

## 0.7.6

- **A decision answer that is unusable keeps its reason.** An answer without an `answers` object and with a
  non-transport status (400, 401, 402, 404, 422, or 200 without answers) stores
  `ArgusAgentDecisionTrait::$unusableAnswerReason` = `http <status>: <message>`. The message is the provider's error
  text: control characters and line breaks become spaces, it is cut at 160 characters, and it is never given to a
  model. `AgentDecisionCallsService::classifyDecisionBatchOutcome()` copies it into
  `AgentDecisionCallOutcome::$failureReason` (so into the sites' decision records) and logs the warning
  `[AgentDecisionModel] <site> decision answer unusable`. The skill preload, the owner-message screening and
  `app:agent:jev-probe` show it as well. Behaviour is unchanged: the site still falls back as unparsable and the breaker
  is not tripped. No config or schema change; npm 0.7.6 in lockstep.

## 0.7.5

- Tools skill: new reference `file-sources-in-the-drive-tools.md` (find per source, view/copy/show generic;
  `AI.fileSources.findTools`; how an argument becomes a source file; `viewImages`, `AgentFilePicturesService`, picture
  ids with fingerprint and the picture tiers). Documentation only; npm 0.7.5 in lockstep.

## 0.7.4

- Fix: `AgentEvalArmOptionsTrait` reflects on its own. The keys of `PREVIOUS_REASONING_CUT_COUNT_ARMS_MINIMUM_VALUES`
  read the trait's constants through `self::`, which PHP refuses when the trait itself is reflected ("Cannot access
  trait constant self::ARM_PREVIOUS_REASONING_KEPT_TOKENS_AT_CUT directly"); Symfony's debug resource tracking does that
  when the package lies outside the application's vendor directory (a path repository, a linked checkout, a worktree
  whose package directories are links), and the container build died with debug on. The keys are literals now
  (unchanged values); `TraitsReflectOnTheirOwnTest` reflects every trait of the package. npm 0.7.4 in lockstep, no
  web change.

## 0.7.3

**Memory curation: the model calls behind its results.** No table change, no web change; npm `@mgamadeus/ddd-agents` 0.7.3 in lockstep.

- **New: the model calls of a memory curation are on its results.** Every attempt of a curation model call is one
  `AgentMemoryCurationModelCall` (`DDD\Domain\AI\Entities\Conversations\Memories\Curation`): the stage
  (`STAGE_EXTRACTION`, `STAGE_RECONCILIATION`, `STAGE_CONFLICT_RESOLUTION`), the model that ran, the request body as
  sent, the model's raw answer text, the provider's whole answer decoded, the input and output tokens and the attempt
  (2 = the repetition after an answer of the wrong shape). Only the request body is kept: the request headers carry
  the egress authentication and are never copied. The set `AgentMemoryCurationModelCalls` is keyed by object (two
  attempts with identical content are both kept) and gives `getModelCallsOfStage()`, `sumInputTokens()` and
  `sumOutputTokens()`.
- **New: `AgentMemoryCurationResult::$modelCalls`** carries every attempt of `loadWithParseRetry()`, also the one whose
  answer is thrown away; `mergeResult()` appends the other result's calls, so the reconciliation's calls come before
  the conflict resolution's. **`AgentMemoryReconcileResult::$modelCalls`** (of `curateAndApply()` and
  `curateConversation()`) carries every call of the pass in call order, also when the pass ends after an extraction
  without a candidate.
- **New: `ArgusAgentMemoryCurationCall::buildModelCallOfAttempt(int $attempt)` and `getCurationStage()`** (answered by
  `ArgusAgentMemoryExtraction` and `ArgusAgentMemoryReconcile`). The record is read from what the language-model trait
  of `mgamadeus/ddd-ai` keeps of the last call (the `body` of `lastRequestPayload`, `lastRawResponse`,
  `getLastInputTokens()`, `getLastOutputTokens()`, `getAIModel()`); no second capture.
- **Unchanged:** the curation's behaviour, its operations, its prompts and its config. The calls are always recorded
  and hold the request bodies of one pass in memory until the result is dropped. Not recorded: the conflict excerpt
  call made while the conflict signal is written, and the calls of a pass that ends with
  `AgentMemoryCurationUnavailableException`.

## 0.7.2

**Free conversations about one record, the list of a record's conversations, and what the model reads about the
record of a bound conversation.** npm `@mgamadeus/ddd-agents` 0.7.2 in lockstep (`subject` on a start, the list and
the subject read on the client port).

- **A conversation without a purpose can be bound to a record.** A start names it:
  `AIConversationStartWithMessagePostRequestDto::$subject` (`subjectEntityClass`, `subjectEntityId`), in PHP
  `AIConversationAgentService::driveConversation(…, aIConversationSubject: $subject)` and
  `startOrReopenConversationAtEntryPoint(…, aIConversationSubject: $subject)`. Any number of free conversations may
  exist per record; a free conversation is never the singleton of a purposed start. The binding of a free conversation
  has `purposeName` null, one at account level `agentSpaceId` null.
  `AIConversationSubjectBindingsService::bindSubjectToConversation()` no longer refuses a conversation without a
  purpose or a space.
- **Which classes a client may name:** new hook
  `AgentConversationControllerHooksTrait::isSubjectEntityClassAllowedForConversationStart(string $subjectEntityClass)`,
  default no class. A start that names a subject answers 404 for a class that is not listed and for a record the
  caller cannot read, 400 for a malformed subject; a start without a subject is not affected. The classes of purposed
  starts stay with `isSubjectEntityClassAllowedForPurposeStart()`. New protected
  `findReadableSubjectEntityOfConversationRequest()`.
- **The conversations of a record, with their own trait `AgentConversationSubjectsTrait`** (a controller adds it on
  purpose; an update never mounts the routes): `GET …/listConversationsOfSubject?subjectEntityClass=…&subjectEntityId=…`
  (query options of the conversations list) answers the caller's visible conversations of the record, free and
  purposed, of every space (`AIConversationsService::findAllVisibleToCustomerOfSubject()`,
  `DBAIConversations::findAllVisibleToCustomerOfSubject()`,
  `AIConversationSubjectBindingsService::restrictConversationQueryToSubject()`), under the same class and read
  checks as the start, and the record itself as the describer names it now (`subject` of
  `AIConversationsOfSubjectGetResponseDto`: class, id, name, link — what a client shows before a conversation about
  the record exists; `AIConversationBoundSubject::ofSubject()`); `GET …/{aiConversationId}/subject` answers the
  record one conversation is bound to (`AIConversationBoundSubject`: conversation id, class, id, purpose, name,
  link) or null;
  `GET …/listSubjectsOfConversations` (the query options of `listAllConversations`) answers the records of a page of
  the caller's conversations as the set `AIConversationBoundSubjects` (`subjects.elements`, one element per bound
  conversation, keyed by the conversation: `findSubjectOfConversation()`), so a history can name each conversation's
  record with one request. New `AIConversationSubjectBindingsService::findBindingOfConversation()` and
  `findBoundSubjectsOfConversations()`.
- **The model reads what the record of a bound conversation is, in every call.** New port
  `AIConversationSubjectDescriber` (tag `ai.conversation_subject_describer`): `getSubjectEntityClasses()` and
  `describeSubject(AIConversationSubject, Entity): ?AIConversationSubjectDescription` (one line in the application's
  words, the record's display name, its link). The answer of the first describer that names the record's class or a
  parent class is stored once on the conversation's working state when it is bound
  (`AgentWorkingState::$subjectDescription`, `AIConversationsService::persistSubjectDescriptionSlice()`, written only
  while the key is unset) and rendered as the new system segment `CONVERSATION_SUBJECT` right after the purpose
  directive (`AgentModelInput::$conversationSubject`, `AIConversation::findConversationSubjectBlock()`). The text is
  byte-stable for the conversation's life, so a reopened conversation knows its record and the prompt cache holds; the
  record's name stands between the marks of untrusted content. Before, a purposed conversation of a record knew it only
  from what its starter put into the kickoff. Without a describer, or when it fails (a warning in the log), the
  conversation is bound without the segment. A conversation bound before a describer existed gets none.
- **Changed: a new conversation is bound inside the drive,** after the purpose stamp and before its first turn is
  dispatched. `resumeOrStartPurposedConversation()` hands its subject to `driveConversation()` instead of binding after
  the drive returned (the kickoff turn could start before the row existed).
- **Changed signatures:** `AIConversationAgentService::driveConversation()` and
  `startOrReopenConversationAtEntryPoint()` take a last optional parameter `?AIConversationSubject $aIConversationSubject`.
  A class that overrides one of them adds the parameter.
- **Schema, and what a host does on adoption:** `AIConversationSubjectBindings.purposeName` and `.agentSpaceId`
  become nullable (DROP NOT NULL), and the table gets the index `AIConversationSubjectBindings_idx_sub_sub` on
  `subjectEntityClass, subjectEntityId`; the schema diff shows both, apply it with the update. No new column: the
  description lives on the conversation's working state. On a table of 0.6.9–0.7.1 a free start with a subject fails
  on the NOT NULL column until the diff is applied, so apply it before a class is allowed; purposed starts are not
  affected. Nothing else is needed: without the trait and an allowed class a host behaves as before. To use it, a
  host adds `AgentConversationSubjectsTrait` to its conversations controller, lists its classes in
  `isSubjectEntityClassAllowedForConversationStart()`, and registers a describer (`AIConversationSubjectDescriber`).
- **Web:** `startConversation({ …, subject })`; optional `listConversationsOfSubject(subject, options)` (answers
  `ConversationsOfSubject`: `subject` and `conversations`), `listSubjectsOfConversations(agentSpaceKey, options)` and
  `getConversationSubject(conversationId)` on
  `AgentsConversationClient` (the HTTP binding and the polling wrapper have them). New contract types
  `ConversationSubject` (`PurposeSubject` is now its alias), `BoundConversationSubject` and `ConversationsOfSubject`;
  `public-api.json` declares them and the wire names of `./client`.
- Tests: the list across spaces and purposes for its account only, another record, another class and another account
  (MariaDB and PostgreSQL); a free conversation is not the purposed singleton; the binding without a purpose and
  without a space; the description stored once and rendered for the drive's object and every later load; a failing
  and a missing describer; a host without the table; the describer of a parent class; the cleaned description and
  its round trip through the working state; the segment's text, the name's marks and its place after the purpose
  directive; the start with a subject (default 404, unreadable 404, malformed 400, the subject handed to the drive
  and to the entry-point start); the list route's checks; the routes only with their trait; the drive binds between
  the purpose stamp and the dispatch; the HTTP binding's body, query and answers.

**Agent.UI: a screen filter names the values it takes.** Follow-up to the screen actions of 0.6.14, from the first host
that declares every list and ran them in a real client. Part of 0.7.2.

- **Fix: `useAgentUIClient` hands the screen actions to the runner.** Since 0.6.14 the hook's stable adapter object left
  out `actions` and the navigator's `currentTarget` / `applyFilters`, so every `actOnScreen` of a client built with the
  hook answered `ACTIONS_UNAVAILABLE` (the runner's own tests passed adapters directly). The object is now built by
  `createLatestScreenAdapters`, covered by `_useAgentUIClient.spec.ts`: an optional adapter or method is present
  exactly when the application's newest set has it.
- **`ScreenTargetFilter` gains `values`, `multiple`, `hint` and `tabs`** (all optional; a filter with a key alone
  behaves as before). `values`: the stored values of an enumeration or a sort; `multiple`: a comma list of them;
  `hint`: what a free value is (`date YYYY-MM-DD`, `id`); `tabs`: the tabs of a record screen whose list the filter
  belongs to (a filter declared for a tab replaces the one of every page with the same key).
- **`listScreens`** keeps one line per screen with the filter keys of every page and `tabs with filters …`. When the
  search is narrowed to at most `MAX_TARGETS_WITH_FILTER_VALUES` (4) screens, each line is followed by
  `filter values: status one of OPEN|SOLVED · from date YYYY-MM-DD · sort one of id|created, each with :asc or :desc`
  and one `filters of tab <tab>: …` line per tab; otherwise the header says how to get them. The screen whose key
  is the search text always names its values and comes first, however many screens match (`account` also matches
  `accounts` and every screen with a tab of that name).
- **`listScreens` leaves no screen out of a long catalogue.** A catalogue whose full lines exceed
  `MAX_TARGET_LIST_CHARS` (4500) used to end with `… N more; narrow with searchText.`: a host with 67 screens
  lost 18 of them from the whole list. Such an answer now lists every screen in a short line
  (`formatScreenTargetShortLine`: key, label, record parameter, `6 tabs`, `filters`, `views`) and says so in its
  header; tabs, filter keys and values come with the screen's key as search text. Short lines are capped as before.
- **`openScreen`** takes a filter of a tab with that tab only (`UNKNOWN_FILTER` otherwise) and opens the screen
  without a value its filter does not take: the answer's detail `filtersNotSet` names the filter and its values. The
  tool result carries it as `Filter not set: …` inside the untrusted mark (the client wrote it) and closes with the
  server's own `AgentUIMCPPackage::FILTERS_NOT_SET_NOTE`; the result of an opened screen is built by
  `AgentUIMCPPackage::buildOpenedResponse()`. The screen never opens with a list that is silently empty.
- **`actOnScreen` `setFilters`** refuses such a value with the new outcome `UNKNOWN_FILTER_VALUE` and the filter's
  values (`AgentUIMCPPackage::REFUSALS`).
- **`actOnScreen`: an undeclared row, tab or column points at `openScreen`.** The refusal `NOT_DECLARED` read "mark the
  element and let the user press it" for every action, so on a list or a tab bar an application built without the
  declaring components the model marked the row instead of opening it (measured: 0 of 3 and 1 of 3 runs opened the
  screen). `openRow`, `switchTab` and `sort` now get their own next move
  (`AgentUIActionsMCPPackage::NOT_DECLARED_NAVIGATION_REFUSALS`: `openScreen` with the record id or the tab, the
  filter `sort`); a button keeps the old sentence. `describeRefusal()` and `buildRefusedResponse()` take the action.
- **Client helpers (`./ui`)**: `screenTargetFiltersOfTab`, `describeScreenTargetFilter`,
  `describeScreenFilterValues`, `formatScreenTargetFilterValues`, `findUnknownScreenFilterValue`,
  `describeUnknownScreenFilterValue`, `isDescribedScreenTargetFilter`, `formatScreenTargetShortLine`,
  `MAX_DESCRIBED_FILTER_VALUES`.
- **Evaluations**: the fixture `catalog` takes `filterValues` (target key => what its filters take);
  `AgentScriptedUIClientService` names them in a narrowed `listScreens` answer, and for the screen whose key is the
  search text, as the real client does (`MAX_TARGETS_WITH_FILTER_VALUES`).
- **Skill `Agent.UI`**: a filter value comes from the `Filters` line or from `listScreens` narrowed to the screen.


## 0.7.1

**Voice: samples for a voice picker.** npm `@mgamadeus/ddd-agents` 0.7.1 in lockstep. No table change.

- **Added: `app:agent:voice-samples:generate` and `AgentVoiceSamplesService`.** One short sentence per voice and
  language (`AI.agentVoice.samples`), spoken by the live model of the calls in a GPT-Live server session
  (`LiveVoiceSampleSynthesizer`, below the session worker's gated folder `Services\Voice\SessionWorker\Samples\`:
  without ratchet/pawl and react/event-loop nothing loads it, `canGenerateSamplesHere()` is false and the command
  answers that the library is missing), stored as WAV under a fingerprinted key (model, voice, language, sentence,
  format) in the object store `agentVoiceSamples`. A current sample is kept, an outdated one replaced and removed. The
  seconds of each session are booked under `AI.VOICE.SAMPLE` through ddd-ai's session usage (override point
  `recordSessionSeconds()`).
- **Added: `AdminAgentVoiceSamplesTrait`** (`GET …/samples/{voiceId}/{languageCode}`, `audio/wav` as untrusted content
  through `UntrustedContentResponseDto` (the provider spoke the bytes), ETag, a private day of caching, `404
  sample_not_found`, `403 feature_not_available` while switched off; access hook
  `throwForbiddenUnlessVoiceSamplesAccessAllowed()`).
- **Added (web, `./voice/admin`): `AgentVoiceSampleButton`, `useAgentVoiceSamplePlayer`** and the framework-free player
  (`toggleAgentVoiceSample`, …): one audio element per page, the fetch injected by the application, usable inside a
  select item. 5 new text keys.
- Tests: service, session wire (start event, URL, events, quiet frames, no `Origin`, loop per sample, booking),
  generation without the library, route trait (untrusted headers), player and button specs; the command is the 48th
  visible one.

## 0.7.0

**Files of any source in the drive tools; the model looks at pictures through the package.** Requires `mgamadeus/ddd`
^3.48.0 (the `FileSource` port). No table change, no web change; npm `@mgamadeus/ddd-agents` 0.7.0 in lockstep.

- **A file argument of the `agent.drive` tools may be a reference `<source>/<id>`** of any registered `FileSource`
  (`media/901`): `showDriveFiles`, `readDriveDocument`, `viewDriveDocumentPages` and the source side of
  `saveDriveFile`. `AgentDriveStoresService::resolveDrivePath()` answers such an argument with the read-only mount of
  the new adapter store `files` (`FileSourcesAgentDriveStoreService`, an `AgentDriveStore` and
  `AgentDriveFileContentReader` over `FileSourcesService`); only the exact form of a registered source other than
  `drive` counts (`findFileSourceReference()`), so a folder of the own drive named like a source stays a path. A source
  has no folders: `listDriveFiles` on it is refused and names the source's find tool (`AI.fileSources.findTools`).
- **`saveDriveFile` copies across stores**: with a reference as source the target's drive store does the copy
  (ddd-clouddrive ≥ 0.5.0: `DriveImportsService`, under the application's flow rule); nothing is saved INTO a source.
- **New tool `viewImages`** (`agent.drive`; `files[]` of references or drive paths, `size` SMALL 512 / MEDIUM 1024 /
  LARGE 2048): shows up to four pictures to the model, one line per picture. `AgentFilePicturesService` asks the
  flow rule (`FileFlowTarget::forModel()`) before a byte is read, renders through
  `FileSourcesService::renderImagePreview()` and names the picture `<source>/<id>:<edge>:<fingerprint>` in the store
  `files`; `AgentDriveMCPPackage` is the `ToolCallImageStore` that resolves it again under the rights of the running
  account (a changed file has another fingerprint and is dropped, not shown as the old picture).
- **The tool picture store keeps source pictures by tier**: `AgentToolCallImageStoreService::writeSourcePicture()` /
  `readSourcePicture()` (process cache, shared cache with its TTL, object store under `sources/<store>/<sha256>`); a
  picture whose flow decision forbids a durable copy stops at the shared cache. The conversation row holds the
  reference only, as before.
- **`agent.drive` is available with a file source alone** (`AgentDriveStoresService::hasFileSources()`), also without
  a drive store.
- **New config `config/app/AI/fileSources.php`** (`AI.fileSources`, `AgentFileSourceSettings`): `findTools`,
  `viewImages` (`maxPerCall`, `maxSourceBytes`, `maxSourcePixels`).
- An application that showed pictures of its own store through an own `ToolCallImageStore` can drop tool and store and
  bind `agent.drive` to the skill instead.
- Tests: reference resolution (exact form, registered source, paths that only look like one), the adapter store, the
  picture tiers and the durable-copy switch, `viewImages` and the save refusals; the surface lists six drive tools.

## 0.6.15

**Memory: the model sees the application's name for a space, the memory tools load with their skill, the directives
header is an override point.** No web change; npm `@mgamadeus/ddd-agents` 0.6.15 in lockstep.

- **New: how a text for the model names a space** (`AgentSpacesService::buildAgentSpaceLabelForTheModel(int
  $agentSpaceId): string`, default `space:<id>`). The memory line (`AgentMemory::toLlmMarkdown()`, through the new
  protected `buildAgentSpaceLabel()`) asks it for a memory of a space, once per line; a memory of the account still
  reads `account` and asks nothing. The lines reach the model in the results of all five memory tools
  (`AgentMemoriesMcpResponseDto::toLlmMarkdown()`). An application that knows the space under its own term answers
  its term and the id its tools take (`shop:4711`), so the memory line shows the id the model passes to the tools. The
  base prompt's `{%AGENT_SPACE_ID%}` (`applyAgentSpacePromptParameters()`), the mandate line
  (`AgentMandate::buildCoverageText()`), the curation's scope (`AgentMemoryCurationService::buildScopeLabel()`) and the
  operator run lists keep their own override points and do not ask the new method.
- **New: the header of the standing-directives block is an override point** (protected
  `AgentMemoriesService::getDirectivesBlockHeader(): string`, default `AgentMemories::DIRECTIVES_BLOCK_HEADER`).
  The service builds the block with the new `AgentMemories::toDirectivesBlockUnderHeader(string $header)`;
  `toDirectivesBlock()` keeps its signature and the constant header. Only the header line changes, the leading
  separator and the `- <directive>` lines stay. The chat's model input and the voice
  briefing read the same block. The line is part of the cached prefix: answer the same line for every conversation.
- **Changed, cost: the memory tools load with their skill** (`#[MCPToolAlwaysLoad]` on `AgentMemoriesMCPPackage`).
  Under lazy tool loading (`loadToolsOnSkillLoad: false`, which acts only under `skillLoadingStrategy:
  systemPromptSwap`) loading `Agent.Memory` now puts all five tool schemas into the model input at once instead of
  one `load_tool` call per tool: 1,155 tokens (4,626 characters / 4, the package's estimate
  `ToolDefinition::$residentSchemaTokens`; 1,125 by the GPT-3 tokenizer of `app:agent:skill-token-map`) in every call
  while the skill is loaded and the tools are not evicted, 1,238 tokens in a conversation with a space (the schemas then
  carry the note on the space argument). Per tool (chars / 4, without / with a space): `searchMemory` 269 / 297,
  `listMemories` 212 / 239, `remember` 355 / 383, `updateMemory` 195 / 195, `forget` 124 / 124. The tools stay
  evictable. No change under eager loading (the default) or under append-only loading (`conversationAppend`, the
  package's default strategy, which always loads eagerly whatever the tool delivery), where a loaded skill brings all
  its tools anyway; none while the memory store is off (`AI.agentMemory.enabled` false): the package is then not available
  and the skill `Agent.Memory` is not offered.
- Tests: the default label `space:<id>`; an application's label in the memory line, in the set's lines and in the
  results of `listMemories` and `searchMemory`, and a memory of the account that asks nothing; every memory tool reports
  always-load, a tool of another package does not, a lazy skill load provisions the memory tools and leaves other tools
  to `load_tool`, and the memory package is the only bound package with the attribute on its class; the default
  directives block pinned byte for byte, an application's header that changes only the header line in the chat and in
  the voice briefing, and `toDirectivesBlock()` / `toDirectivesBlockUnderHeader()`.

## 0.6.14

**Agent.UI: typed actions on the user's open screen (`actOnScreen`), off by default.** npm `@mgamadeus/ddd-agents` 0.6.14 in
lockstep.

- **New tool `actOnScreen`** in a package of its own, `AgentUIActionsMCPPackage` (`agent.ui.actions`, bound to the skill
  `Agent.UI`; offered only while `AI.agentUI.screenActionRequests` is true, like the window tool). A closed list of
  actions: `setFilters` (the URL filters the open screen's target declares; the rest of the URL stays), `sort`
  (`col.<key>`, `asc` / `desc` / `none`), `openRow` (`row.<key>`), `switchTab` (`t.<key>`), `press` (`act.<key>`). The
  model names a declared filter key or a reference of the newest screen read, never a selector, and never types into
  the page. Effect READ, never reused within a turn, the client's text and the route after the action untrusted. At
  most `AI.agentUI.maxScreenActionsPerUserTurn` (default 3) actions per message of the user, counted on success.
- **Nothing of it writes.** The client acts only on an element that declares the action (`data-agent-action` =
  `sort`, `open`, `tab`, `press`; a tab list's `role="tab"` counts). A button is pressed only when it is declared with
  `data-agent-action-effect="view"`; any other effect answers `WRITE_ACTION`, and a button without a declaration (the
  reader's `b.…`) is refused on the server before anything is sent (`NOT_DECLARED`). The refusals tell the model to use
  its data tool or to mark the button and let the user press it.
- **New request type `ACT_ON_SCREEN`** (`AgentClientToolRequest::TYPE_ACT_ON_SCREEN`,
  `AgentUIClientToolRequestTypeProviderService::isScreenActionRequestsEnabled()`).
- **Client (`./ui`)**: `DomScreenActor` (`ScreenActor`; marks the element through the highlighter, waits
  `ACTION_MARK_BEAT_MS`, then one pointer activation, `activateElement`), `ScreenAdapters.actions`, the optional
  `ScreenNavigator.currentTarget()` / `applyFilters()`, the outcomes `ACTIONS_UNAVAILABLE`, `UNKNOWN_ACTION`,
  `NO_FILTERS`, `NOT_DECLARED`, `WRITE_ACTION`, `DISABLED`, `NO_EFFECT`. Unsaved changes block what leaves the
  screen, an open dialog everything outside it. `ScreenReferenceRegistry.remember()` / `findDeclared()` (`col.`,
  `t.`, `act.` by action key, `row.` by row key).
- **Reader**: only where the screen declares something, a read gains `Filters (actOnScreen, action setFilters): …`
  (option `describeFilters`), key-based tab references with `Tabs (actOnScreen, action switchTab): …`, per table
  `Sort (…): col.<key> "Label" (asc)` and `Rows open with actOnScreen …`, and `Actions (actOnScreen, action press): …`.
  A screen without declarations reads as before.
- **`AgentUIMCPPackage`**: the per-turn counter is public and shared (`countToolCallsOfUserTurn()`,
  `readCounterOfUserTurn()`, `incrementCounterOfUserTurn()`); the existing methods delegate, behaviour unchanged.
- **Evaluations**: `AgentScriptedUIClientService` answers `ACT_ON_SCREEN` from the fixture keys `filters`, `actions`
  and `screensByAction` and logs each action or refusal.
- **Host steps** (all optional; without them nothing changes): `screenActionRequests: true` in the host's
  `agentUI.php`; the binding line in a replaced `skillPackages.php`; a same-path subclass of
  `AgentUIActionsMCPPackage` where the host gates the UI tools; `actions: new DomScreenActor(…)` in the client's
  adapters (with `@mgamadeus/ddd-admin-ui`: its `actorOptions`); `'ACT_ON_SCREEN'` wherever the host lists the request
  types its agent window steps aside for.
- `public-api.json` declares the purposed-start names of 0.6.9 (`PurposeStartRequest`, `PurposeSubject`,
  `StartedPurposeConversation`, `WirePurposeStartResponse`).

## 0.6.13

**The usage record names the conversation or voice call a cost was made for.** No web change; npm
`@mgamadeus/ddd-agents` 0.6.13 in lockstep. Requires `mgamadeus/ddd-ai` ^3.9.0 (the AI cost ledger).

- **New: the subject of a model call for the usage record** (`AIModelCall::$subjectEntity` of ddd-ai 3.9.0). The
  conversation's own calls, its compactions and its summaries name the conversation
  (`getSubjectEntityForUsageRecording()` of `ArgusAIConversation`, `ArgusAIConversationCompaction`,
  `ArgusAIConversationSummary`; none before the conversation is stored); the session seconds of a voice call name the
  call (`AgentVoiceCallAdmissionService::buildSessionModelCallOfRunningCall()`). Only a cost ledger reads it
  (`AI.usageLog.enabled` of ddd-ai, default off); the gate and the budget never do. An application with a ledger of
  its own reads it in its recorder.
- Tests: the session model call of a running voice call names the call, a start check names none.

## 0.6.12

**Voice: GPT-Live 1.1 is the default voice model.** npm `@mgamadeus/ddd-agents` 0.6.12 in lockstep. Requires
`mgamadeus/ddd-ai` ^3.8.3 (the GPT-Live catalog entries).

- **Changed: the default model of the OpenAI live provider is `gpt-live-1.1`** (`provider.openAiLive.model` of
  `agentVoice.php`, `OpenAILiveVoiceProviderAdapter::LIVE_MODEL`). Same events, voices and price as `gpt-live-1`; no
  wire change. There is no fallback to `gpt-live-1`: an application that set the model in its own `agentVoice.php`
  changes that line to `gpt-live-1.1`.
- **Fixed: a session is priced when its model setting is the provider's id.** `AgentVoiceCallAdmissionService::findSessionModel()`
  takes the catalog entry of the setting's name, else the `AUDIO` entry whose `externalId` is that name
  (`AIModelsService::getAIModelByExternalId()`), so `gpt-live-1.1` finds ddd-ai's `OPENAI.GPT_LIVE_1_1`. Before, a wire
  id never matched a catalog name and the session seconds went unpriced unless the application carried its own entry
  under the wire id (it can drop that entry).
- Tests: the session model found by the provider's id, the shipped default in the configuration, payload and
  endpoint tests.

## 0.6.11

**The purposed start route is opt-in; its subject classes are listed by the application; the optional subject table
is a warning.** Corrections to 0.6.9. No web change; npm `@mgamadeus/ddd-agents` 0.6.11 in lockstep.

- **Changed: `POST …/startPurpose` comes with its own trait, `AgentConversationPurposeStartTrait`.** 0.6.9 put it into
  `AgentConversationWritesTrait`, so an update alone mounted a new client route in every application that uses the
  write routes, without the quota or envelope attributes an application puts on its redeclared routes. A controller now
  adds the trait on purpose (`use AgentConversationPurposeStartTrait;`); an application that redeclares its routes
  redeclares this one too (body `buildPurposeStartedResponse()`). An application that adopted 0.6.9 and calls the
  route adds the trait.
- **Changed: `isSubjectEntityClassAllowedForPurposeStart()` answers no class by default** (0.6.9: every entity class).
  A start that names a subject answers 404 until the application lists the classes its purposes work on; a start
  without a subject is not affected. Every entity class by default made the route a probe for which ids exist wherever
  an entity class carries no read rights.
- **Changed: `app:agent:check-installation` reports a missing `AIConversationSubjectBindings` as a WARNING,** not
  BLOCKING: the code works without it (a subject is ignored until the table exists). New protected
  `AgentInstallationCheckService::getEntityClassesWhoseMissingTableTheCodeTolerates(): string[]` lists such tables; an
  application adds its own. An application that listed the table in `acceptedMissingTables` may keep or drop the line.
- Tests: the write routes no longer carry `startPurpose`, the new trait does; a subject without a listed class answers
  404; the missing subject table is a warning while a table the code reads stays blocking.

## 0.6.10

**`app:mcp:clear-cache` rebuilds the container in a child process; the Agent.UI picture keeps the columns of a wide
table.** npm `@mgamadeus/ddd-agents` 0.6.10 in lockstep.

- **`app:mcp:clear-cache`: the container is rebuilt in a child process.** Layer 2 (`cache:clear`) no longer runs in
  the command's own process, which already holds the reflection of every bundle and skill package of layer 1: in an
  application with 14 bundles and 65 skill packages whose console script sets 512 MB, the in-process run died with
  "Allowed memory size … exhausted", exit 255, and left the half-built warm-up directory of `cache:clear` behind. The
  child is started through the process component with an argument array (no shell, no timeout): the PHP binary and
  the console script of this process, `getContainerCacheClearCommandName()`, `--env=` of the running kernel and
  `--no-debug` when the running kernel is not in debug mode, with the environment variables this process started
  with and those of `$_ENV`. Its standard and error output are passed through as they arrive. New protected
  methods, one job each: `getPhpBinaryPath()`, `getConsoleScriptPath()`, `getRunningKernelEnvironment()`,
  `isRunningKernelInDebugMode()`, `getRunningKernelBuildDirectory()`,
  `buildContainerCacheClearChildArguments(): array`,
  `startContainerCacheClearChildProcess(array $childArguments, OutputInterface $output): int`.
- **`app:mcp:clear-cache`: a failed container rebuild fails the command.** A child that ends non-zero ends the
  command with exit `1`; the last lines name layer 2, the child's exit code and that layer 1 completed (run only
  `cache:clear` again). The warm-up directory the failed child left beside the build directory is removed
  (`getContainerCacheWarmupDirectoryPath()`, named like Symfony's `CacheClearCommand` names it, and
  `removeContainerCacheWarmupDirectory()`); a directory that cannot be removed is named by its path. The real cache
  directory is never touched, and nothing is removed after a successful child. Before, the exit code of
  `cache:clear` was ignored and the command answered `0`.
- **`app:mcp:clear-cache --onlyPackageCaches`.** Clears layer 1 alone and starts no child (exit `0`); the output
  says the container was not rebuilt and that the application's own cache reset, then the worker restart, rebuild it
  (`getContainerRebuildSkippedNotice()`). For an application that serves web requests from the same cache directory
  and must not run `cache:clear` under a serving web process.
- **`rebuildCompiledContainer(OutputInterface $output): void` keeps its signature.** It now starts the child and
  records the exit code in `$containerCacheClearExitCode`; the command asks the new
  `rebuildCompiledContainerAndFindExitCode(OutputInterface $output): int`, which calls it. An application's override
  that rebuilds the container another way keeps working: it records its exit code there, or leaves it null and the
  run counts as rebuilt (as before). The test command `ContainerCacheClearRecordingCommand` is removed.
- **Fixed: the picture lost the columns at the right edge of a wide table.** The copy leaves out the columns right of
  the window but kept the table's page width (2,637 px for 13 columns on a host list, 3 of them out of view); the table
  layout spread it over the 10 copied columns, each grew by about 17 %, and a column partly in view left the picture.
  Table parts (`table`, row groups, rows) now get neither their page height nor their page width; the cells keep
  theirs, so the copied columns have the page's widths.
- Tests: the child's arguments (environment, `--no-debug`), a failed child fails the command and names layer 2, the
  warm-up directory removed or named, `--onlyPackageCaches` starts no child, an override that records nothing counts as
  rebuilt; no width or inline size on a table, a row group or a row, the cell keeps its width.

## 0.6.9

**Purposes: one conversation per record, and a purposed start route for the client.** npm `@mgamadeus/ddd-agents` 0.6.9 in
lockstep (`startPurpose` on the client port).

- **Subject of a purposed conversation.** `AIConversationSubject` (`subjectEntityClass` + `subjectEntityId`) names the
  record a purposed conversation works on. `AIConversationAgentService::startOrResumePurposedConversationOfSubject()`
  keeps the singleton per space, purpose AND subject (the same record reopens its open conversation, another record
  starts a new one) and binds the new conversation to its subject. The existing `startOrResumePurposedConversation()`,
  `getOrStartPurposedConversation()`, `resumeSingletonPurposedConversation()` and
  `findNewestPurposedConversationOfAgentSpace()` keep their signatures; the last now leaves out conversations that
  work on a subject, so a start without a subject behaves as before. New: `resumeSingletonPurposedConversationOfSubject()`,
  `findNewestPurposedConversationOfAgentSpaceForSubject()`, `AIConversationSubjectBindingsService`.
- **Schema:** one new table, `AIConversationSubjectBindings` (one row per conversation: `aiConversationId` unique with a
  cascading foreign key, `agentSpaceId`, `purposeName`, `subjectEntityClass`, `subjectEntityId`, index on the four).
  Not a column of `AIConversations`: every conversation read selects all its columns. Apply it with the schema diff;
  until then a subject is ignored (no reuse by subject) and nothing fails
  (`AIConversationSubjectBindingsService::isBindingTableAvailable()`). The eval purge leaves the rows to the foreign key.
- **Route `POST …/startPurpose`** in `AgentConversationWritesTrait` (no new controller): `purposeId`, `agentSpaceId?`,
  `subject?`, `prefill?` → `aiConversationId`, `resumedExistingConversation`, `prefillDelivered`. Scope CUSTOMER: the
  purpose must be `startableViaApi` and its `requiredFeatureFlags` available to the space, as with the PHP starter. A
  subject the caller cannot read answers 404, a malformed one 400. New hook
  `findAgentSpaceOfPurposeStartRequest()` (default: the body's `agentSpaceId` under read rights; 400 without one), a
  host with a personal space per account overrides it. Hook `isSubjectEntityClassAllowedForPurposeStart()` (default: every entity
  class) narrows the classes a client may name as a subject; a refused class answers 404 like an unknown record. An
  application whose entities carry no read rights lists its subject classes there, so the route is no probe for
  which ids exist. A host that adds the trait gets the route; one that redeclares
  routes lists it in its own route order.
- **Reopen of a purposed entry point.** `AIConversationsService::findReopenablePurposedConversationForEntryPoint()`
  (account, space, entry point key, purpose, now): the entry point's reopen window, partition and checks, for a
  conversation of that purpose. `findReopenableConversationForEntryPoint()` keeps reopening only conversations without
  a purpose, so an application that drives a purposed conversation from an entry point asks the new read before it
  starts one (before, every click started a new conversation). A purposed start that names its record uses the subject
  lookup instead.
- **Web:** `AgentsConversationClient.startPurpose?(request: PurposeStartRequest): Promise<StartedPurposeConversation>`
  (optional on the port; the HTTP binding and the polling wrapper have it). New contract types `PurposeSubject`,
  `PurposeStartRequest`, `StartedPurposeConversation`.
- Tests: the reuse by subject, another subject, no subject, a closed conversation of a subject, the binding once per
  conversation and a host without the table (MariaDB and PostgreSQL); the route refuses a request without a space, an
  unreadable subject (404), a subject class the application does not allow (404) and a malformed subject class (400), hands a readable subject to the starter with scope
  CUSTOMER, reports a reopen and the prefill cap; the HTTP binding's body and answer; the purposed and the plain reopen of an entry point (MariaDB and PostgreSQL).

## 0.6.8

**Voice: four override points — the ring window of the open-calls read, ring target reachability with the agent space
and a deferred answer, the briefing's directives through the memory port, device counts per ring target.** No web
change; npm `@mgamadeus/ddd-agents` 0.6.8 in lockstep.

- Voice: the ring window of a call row without a ring deadline, in the read of the open calls, is a protected method of
  the call repository, `DBAgentVoiceCalls::getRingSecondsWithoutDeadline(): int` (the read's half of the call's
  `AgentVoiceCall::getRingSecondsWithoutDeadline()`). Default: `limits.ringSeconds`, so the query is unchanged. It is
  one number for the whole read (the package's call table names no medium); an application with several ring lengths
  answers the longest. An application that overrode `findOpenCalls()` only to widen that window may remove the
  override.
- Voice: the reachability of a ring target gets the agent space and a third answer.
  `AgentVoiceCallStartsService::findRingTargetReachability(string $ringTargetName, Account $ownerAccount, ?AgentSpace $agentSpace, ?AIConversation $ringConversation): string`
  answers `RING_TARGET_REACHABLE_NOW`, `RING_TARGET_NOT_REACHABLE_NOW` or `RING_TARGET_DECIDED_WHEN_RUNG`. Default: the
  answer of `isRingTargetReachableNow()` mapped to the first two, so nothing changes without an override. A target that
  answers "decided when rung" counts as a target to ring (no `no_registered_devices` because of it), is rung in the
  order of `getRingTargetNames()`, and its `ringCallOnTarget()` finds out; if every target deferred and none rang, the
  call ends `FAILED` as any ring that reached nobody (the agent's tool answers `APP_RING_DELIVERED_NOWHERE`). The agent
  space is not checked by the service and is asked with the rights lifted on the agent's path: an override narrows its
  reads to the owner account and that space. The package now asks the new list `findRingTargetNamesToRing()` and
  `isAppRingableInAgentSpace()`; an existing override of `findReachableRingTargetNames()` or `isAppRingable()` is still
  asked while it exists (without the agent space and the third answer). An application that overrode
  `findReachableRingTargetNames()` wholesale to defer a target may move that decision into
  `findRingTargetReachability()` and remove the override.
- Voice: the standing directives of the call's briefing are read through the chat's memory port,
  `AgentMemoriesService::findStandingDirectivesForAgentSpace()`, instead of the memory store directly. With the
  package's binding the block is the same as before. An application whose memories sit behind its own service binds
  that port once, for chat and call, and may remove its override of
  `AgentVoiceSessionContextsService::findMemoryDirectivesBlockOfConversation()`. The briefing now reads the
  conversation's agent space relation (as the chat does) to hand it to the port: a space that is gone, or that the
  caller of `open` cannot read, gives the account-wide directives.
- Voice: the device counts of a ring target in the trace of a started ring.
  `AgentVoiceCallStartsService::findSelectedDeviceCountOfRingTarget(string $ringTargetName, AgentVoiceCall $agentVoiceCall): ?int`
  and `findRungDeviceCountOfRingTarget(string $ringTargetName, AgentVoiceCall $agentVoiceCall): ?int` are asked after
  the target was rung. Default: null (unknown), and an unknown count writes nothing, so the stored events are
  byte-identical to before. A known count is added as `devicesSelected` / `devicesRung` to the trace event of that
  target (whoever built it); the `devicesRung` / `devicesSelected` of `call.ring_started` keep counting ring targets.
  An application that wrote a parallel trace event per device to say how many devices a target rang may drop it.
- Tests: the ring window of the open-calls read, the three reachability answers (deferred targets rung in order, all
  deferred and none rung ends FAILED, an older override still asked), the directives through a bound memory port
  (space gone → account-wide), the device counts merged into the target's trace event (unknown writes nothing).

## 0.6.7

**Voice: who pays for a call start and which account "call me" rings are override points.** No web change; npm
`@mgamadeus/ddd-agents` 0.6.7 in lockstep.

- **Voice: who pays for a call start is one override point.** `AgentVoiceCallAdmissionService::findBilledAccountOfCallStart(Account $account, ?AgentSpace $agentSpace, ?AIConversation $conversation): Account` (protected) names the account the model-call gate is asked for, and the usage envelope of the question is opened for, when `open` or a ring starts a call. Default, unchanged in its results: with a conversation the conversation's account (`findBilledAccountOfConversation()`), falling back to the call's account when that answers null; without a conversation the call's account. An application in which the owner of the agent space pays although someone else starts the call overrides this one method, also for a start without a conversation. An application that worked around the missing point by overriding `findRefusalOfCallStart()` to re-ask the gate for another account can remove that override (or keep only its own extra conditions in it). Who pays for a running call stays `buildSessionModelCallOfRunningCall()`.
- **Voice: the account a ring of "call me" is started for is one override point of the routes.** `AgentVoiceSessionsTrait::findRingAccountOfCallRequest(RequestDto $requestDto, ?AgentSpace $agentSpace): Account` (protected). Default: the signed-in account, so behaviour without an override is unchanged. The account it names is the one `ring` hands to `AgentVoiceCallStartsService::startRing()`, the one the one-call check (`call_already_running`) reads, and the one `open` of the rung call asks the admission for again. The routes that name a call (`answer`, `decline`, `hangUp`, `deviceStatus`, `GET /{callId}`, and `open` with a `callId`) now accept a call of the signed-in account OR of the account this hook names for the request and the space of the call's conversation (read with the entity rights lifted). Any other call stays `404 call_not_found`, the same status and message as before. An application in which an agency user or a sub-user presses "call me" for the owner of the agent space overrides this ONE method and gets both effects. An application that worked around it by redeclaring the `ring` route with its own copy of `buildVoiceCallRingingResponse()`, or by widening `findOwnCall()` for its agency or sub-user roles, can remove that copy or override.
- **Voice: the new protected helpers of the routes trait.** `findCallOfVoiceRequest(int $callId, RequestDto $requestDto): AgentVoiceCall` is what the routes that name a call now read their call through: `findOwnCall()` first (its signature and its override point are unchanged), then the hook's account. `isCallOfRingAccountOfVoiceRequest(AgentVoiceCall $agentVoiceCall, RequestDto $requestDto): bool` makes the decision. A call without an account, whose conversation cannot be read, or whose conversation names a space that is gone, is refused.
- **Voice: an override of the ring account checks the signed-in user itself.** At a route that names a call the hook gets the space of the call's conversation, read with the entity rights lifted: it says which space the call works for, not that the signed-in user may act for it. An override names another account only after it has checked that the signed-in user acts for that space, and the signed-in account in every other case (the hook's docblock and the voice skill's route reference say so).
- **Docs:** `AgentVoiceRingService::expireOverdueRingOfCall()` says when the ring message is removed (an overdue ring,
  whichever look wrote the end), no behaviour change.
- Tests: the billed account of a start (default with and without a conversation, an override naming the space owner),
  the ring account (default, an override ringing the owner, the routes that name a call accept the owner's call and
  refuse an outside account with `404 call_not_found`).

## 0.6.6

**Agent.UI: the agent reads the whole screen and sees its own window.** Measured on a host list of 200 tickets: the
read was cut at 6,000 characters inside 201 checkbox lines before the table, the main menu was never read, and a
picture copied 8,000 elements with all computed styles (about 150 MB of SVG) and drew a blank table body. npm
`@mgamadeus/ddd-agents` in lockstep.

- **Screen read (`DomScreenReader`).** A row's selection checkbox is no field line (the row says `(selected)`, also on
  cards); tables and cards come before the fields; at most 15 rows (`MAX_TABLE_ROWS`), cells cut at 60
  (`MAX_CELL_CHARS`), columns empty in all shown rows left out; a `Text:` line per section with the plain text no other
  line carries (`MAX_SECTION_TEXT_CHARS` 1,200); the main menu as `nav.<key>` references (`findNavigation`,
  `data-nav-key`, `data-nav-group`; a closed group shows only itself), written after the page and never cut away; a
  line with the agent window (`describeAgentWindow`) and the browser size after `Unsaved changes`.
- **Budget.** `MAX_SCREEN_CHARS` is half the answer cap (12,000) and equals the server's cut
  `AgentUIToolResponseDto::MAX_CONTENT_CHARS` (was 6,000 on the client, 8,000 on the server); a spec compares them.
- **Picture (`createDomScreenPictureCapturer`).** Only elements in the browser window (clipped by their scroll
  containers) are copied; a declaration is inlined only where it differs from the tag's browser default (an empty
  frame, cached per tag: `createFrameDefaultStyleSource`) or from the parent; table parts never get their page height
  (17,769 px for 200 rows stretched the copied rows: header and one row). `prepareScreenCloneForPicture(root, options)`
  takes `visibleBox` (`null` = the whole page with scroll containers expanded) and `defaultStyles`; `false` as before.
  `PICTURE_LIMITATIONS` (client and server): the last sentence now says only the browser window is shown.
- **UI state.** `AgentUIState` carries `agentWindow` (a token), `viewportWidth`, `viewportHeight` (1 to 20,000);
  `AgentUIClient` fills them from `AgentWindowAdapter.getMode()` (new, optional; `createAgentWindowAdapter` has it)
  and the window. The `[SIGNAL:ui]` note adds `agent window <mode> · browser window narrow|medium|wide`
  (`AgentUIState::describeWindows()`); the pixels stay out of the note.
- Tests: `_DomScreenReader.spec.ts` (list, text, menu, window line), `_screen-picture.spec.ts` (window part, scroll
  clip, table heights, size within elements × bytes, frame defaults), `_AgentUIClient.spec.ts` (window mode, size),
  the budget contract; `AgentUIStateTest` (normalize, width classes, stored JSON).
- **An application** that calls `prepareScreenCloneForPicture()` with a second argument passes the options object
  (`{ visibleBox, defaultStyles }`) or `false` as before; a host wrapper that cut rows, budgeted the read or skipped
  off-screen elements before a capture can go.

## 0.6.5

**Voice: the seconds since the last booking are booked when the worker ends a call; eval-tools survives a retry.** Bug
fixes. No web change; npm `@mgamadeus/ddd-agents` 0.6.5 in lockstep.

- **Fixed: a call the worker ended lost the seconds since its last booking.** Seconds are booked once
  `usageBookingMinimumSeconds` built up or on the provider's final report (`session.closed`); a goodbye hang-up, a
  refusal, the silence stop and the SIGTERM end hang up without waiting for that report, so up to 29 s per call (all of
  a short call) were never booked. The teardown now books what is left (`bookSecondsNotYetBookedAtTheTeardown()`): the
  last reported cumulative seconds plus the seconds since that report, minus what is booked, also under the minimum.
  After a final report nothing is left; before the first report the initialisation charge applies as before.
- **Fixed: `app:ai-agent:eval-tools` died on the retry after an infrastructure error** ("Only variables should be
  passed by reference": a call result handed to `ObjectSet::add()`). The same pattern is fixed in the surface comparer
  and the working state's cold capability drops.
- Tests: the rest booked at the teardown (reported seconds under the minimum plus the time since the report), nothing
  more after a final report, the reported seconds of a short call booked.

## 0.6.4

**An application's subclasses are reached: the spoken answer of a voice call and the gates of a subclassed tools
package.** No web change; npm `@mgamadeus/ddd-agents` 0.6.4 in lockstep.

- **Fixed: the voice session worker built the spoken answer of a finished task with the package's class,** so an
  application's same-path subclass of `AgentVoiceSpokenAnswer` (its `getShownOnlyInTheChatPromptName()` per channel
  type) was never used. The worker now builds it through `buildSpokenAnswer()` (protected, overridable), which resolves
  the application's class.
- **Changed: the class-level gates of a tools package are read through its parent packages**
  (`MCPPackage::findClassAttributesOfPackageHierarchy()`, used by `findRequiredAccountRightNamesOfClass()` and
  `MCPToolEntitlement`): `MCPRequiresAccountRights`, `MCPRequiresFeatureFlags`, `MCPRequiresAnyFeatureFlag` declared on a
  package also gate the tools of an application's subclass. Before, a subclass that did not repeat them lost every
  gate silently. An application that relied on dropping a gate by subclassing lifts it with a tool overlay
  (`AI.toolOverlays`, `accountRights: []`).
- Tests: the application's spoken-answer class is built; a subclass of the voice tools package keeps `useVoice`.

## 0.6.3

**Voice: a SIGTERM ends a running call within seconds instead of holding the worker up to the longest call.** Bug fix.
No web change; npm `@mgamadeus/ddd-agents` 0.6.3 in lockstep.

- **Fixed: the session worker held its process until the call ended on its own** (up to `limits.maximumCallSeconds`,
  3600 s), so every rollout or node drain during a call waited up to an hour per busy worker. Now the next watcher tick
  after a SIGTERM (at most 2 s) tells the voice model ONE short goodbye without a reason
  (`buildWorkerStoppingGoodbyeInstruction()`, new prompt `AI.Voice.WorkerStoppingGoodbye`), hangs up after the
  farewell's six seconds and runs the normal teardown (`finishCall()`: transcript flushed, one end marker, seconds
  booked, provider session hung up) with the end reason `COMPLETED`. The signal is then passed on as before. The owner
  can call again at once and reaches another worker.
- **New config `AI.agentVoice.endCallOnTerminationSignal`** (default `true`, `AgentVoiceConfiguration::$endCallOnTerminationSignal`;
  override point `isCallEndedOnTerminationSignal()`): `false` keeps the drain of 0.6.0 (the call runs to its end before
  the worker stops; the stop grace must then exceed `limits.maximumCallSeconds`).
- **Behaviour change for an application with voice on:** a deploy now ends running calls after the goodbye. A stop grace
  of about a minute is enough for the voice consumers; a grace sized for the longest call can be lowered.
- Tests: the goodbye once, the hang-up and the teardown after SIGTERM; no goodbye without a signal; the switch off
  keeps the drain; the config entry and its malformed form; the prompt file.

## 0.6.2

**Web only: hooks for an application around the voice components.** Additive; every default is unchanged. No PHP
change. npm `@mgamadeus/ddd-agents` 0.6.2 in lockstep.

- **`AgentVoiceCallBand` takes `actions?: ReactNode`**: the application's own controls (a button that opens the chat in a window), placed in the band's row of buttons before the band's own and rendered only while the band shows something (a call, a ring, a refused answer, an outcome). `AgentVoiceCallBandView` takes the same prop. Default: none, the band renders as before. An application that laid its own controls over or next to the band can put them into it.
- **`AgentVoiceChatStartButton` takes `onStart?: () => void`**, called in the click, synchronously, before the microphone prompt and `open`: the place for what needs the user's gesture, such as opening a window for the chat. Default: nothing. An application that wrapped the button or started the call itself to keep the gesture can use the button as it is.
- **A start that fails before `open` answers is the store's state**, as it already was: a refused microphone and a refusal of `open` (`no_ai_budget`, `daily_limit_reached`, …) set the call to `failed` with its `failureTextKey`, so every mounted `AgentVoiceCallBand` of that agent space shows it, inside a chat or not. Now pinned by specs; no behaviour change. An application that copied the failure into a band of its own can read the band instead.
- **Test ids are configurable**: `testId?: string` on `AgentVoiceCallBand` (and its view), `AgentVoiceCallCaptions`, `AgentVoiceIncomingCall` and `AgentVoiceInputGlow`, as the start button already had. The component takes it on its root and `${testId}-<part>` on its inner elements (the band's `-status`, `-mute`, `-end`, `-incoming-decline`, `-incoming-accept`, `-incoming-refusal`, `-ended-status`, `-failure`, `-start-again`, `-close`, `-actions`; the captions' `-caption-agent`, `-caption-owner`; the incoming call's `-detail`, `-decline`, `-accept` and `-refusal` for the card of a refused answer; the glow has no inner test id). Default: the fixed `agent-voice-…` ids, unchanged. An application that mapped or re-tagged those ids for its own test suite can set its ids directly.
- **`AgentVoiceIncomingCall` takes `zIndex?: number`** for its stacking order over the page, on the ring card and the card of a refused answer. Default: the custom property `--agents-voice-incoming-call-z-index` (itself defaulting to 2147483000), as before. An application that overrode the custom property only to fit its layers can pass the number.
- **`useFollowAgentVoiceCallConversation(handler)` is exported from `./voice`**: the hook the provider uses for `onConversationOfCallChanged`, for a component of the application's own that follows the call's conversation (called once per call and conversation with `conversationId` and `agentSpaceId`). An application that copied the hook can import it.
- **The start button's label shows through the environment's tooltip**: when the application replaces the package's `Tooltip` (`AgentsEnvironment.components.Tooltip`, app-wide or per subtree), the button renders inside it with the text key `Talk to %agentName%` and drops its `title`; otherwise the label stays the button's `title`. The accessible name is unchanged. No new dependency. An application that wrapped the button in its own tooltip can drop the wrapper.
- **`createAgentVoiceApi` takes `buildOpenPath?: (agentSpaceId: number | undefined) => string`** (type `AgentVoiceOpenPathBuilder`, exported from `./voice`): the whole path of `open` for an application whose route names the agent space in its path; the body still carries `agentSpaceId`, the other five routes stay below `apiPrefix`. `buildAgentVoiceRequests(apiPrefix, buildOpenPath?)` takes it as an optional second argument. Default: `${apiPrefix}/open`, as before. An application that wrote the six adapter functions itself only because of that path can use `createAgentVoiceApi`.

## 0.6.1

**The voice channel's lists become object sets, and an application's own voice channel provider wins.** Changes only
the voice signatures released with 0.6.0 one release ago (an application binding voice adapts its overrides); nothing
changes for an application with voice off. npm `@mgamadeus/ddd-agents` 0.6.1 in lockstep.

- **Changed: a list of objects on a public or protected signature or on a DTO of the voice channel is an object set,**
  no longer `X[]`, and each element class has a deliberate `uniqueKey()`. New sets: `AgentVoiceSeedInputMessages` (the
  seed rows of a session), `LiveTranscriptSentences` (the completed sentences of a call),
  `AgentVoiceCallTraceSpokenSentences` and `AgentVoiceCallTraceBacklogPushes` (the call header of the trace view):
  every element is held under its own object, so two equal rows are two rows, in the order they were added.
  `AdminAgentVoiceCallsDerivedValues` (the admin list) holds one entry per call under the call's id. The first trace
  event of each type is the value object `AgentVoiceCallTraceFirstEvents`, where a keyed array was handed on. An array
  stays only as state of a service that is never serialised and never returned (the buffers of the session worker, two
  memos), and its comment says so; scalar lists and wire, storage and config documents stay arrays. What the provider
  and a ringing client receive is unchanged.
- **Changed signatures** (`array` in 0.6.0):
  - the seed rows: `AgentVoiceSessionContext::buildLiveCreationSeedInputMessages()`, `buildLiveSeedInputMessages()` and
    the override point `buildApplicationSeedInputMessages()` return `AgentVoiceSeedInputMessages`;
    `RealtimeVoiceProviderAdapter::buildSessionCreationPayload()` (and `OpenAILiveVoiceProviderAdapter`) takes
    `?AgentVoiceSeedInputMessages $seedInputMessages = null`;
  - the sentences: `LiveTranscriptAssembler::appendFragment()`, `closeIdleSentences()`, `closeAllSentences()`,
    `closeOpenCallerSentence()` and `closeOpenSentenceForRole()` return `LiveTranscriptSentences`;
    `AgentLiveVoiceSessionsService::persistCompletedSentences()` takes it;
  - the calls: `AgentVoiceCalls::getOpenCallsAt()` and `getRunningCalls()` return a set of the same class;
    `AgentVoiceCallsService::closeStaleRunningCalls()` returns `AgentVoiceCalls`; `AgentVoiceCallEndsService`:
    `findOpenCalls()` returns it, `findOpenCallOfConversation()` and `collectCallIds()` take it;
    `AgentVoiceCalls::buildLlmMarkdownSummaryLine()` has no list parameter any more (`bool $onlyOpenCalls` alone);
  - the trace: `AgentVoiceCallTraceSummary::fromTraceEvents()` takes `AIConversationTraceEvents` and
    `?AIConversationTurnEvents` (null = none); its protected readers take `AgentVoiceCallTraceFirstEvents` and the
    sets; `AgentVoiceCallStartsService::recordRingTraceEvents()` takes `AIConversationTraceEvents`;
    `AgentVoiceTaskProgressSchedule::passLinesOn()` takes `AgentActivityLines`.
- **Changed: the answer of the admin list of calls.** `agentVoiceCallDerivedValues` is an object set
  (`AdminAgentVoiceCallsDerivedValues`): on the wire an object with `elements`, like `agentVoiceCalls`, where 0.6.0
  answered a plain list. The entries (`callId`, `callState`, `bookedCosts`) and the answer of one call are unchanged.
- **Changed: an application's own voice channel provider wins without a warning.** `AgentVoiceChannelService` asks an
  application's providers first, in container order, and the package's own provider
  (`AgentVoiceChannelProviderService`) last: it is the fallback. The package's provider is recognised by its class (an
  object of exactly that class; a subclass is an application's provider) and is not counted: the `voiceChannel`
  WARNING "several providers" of `app:agent:check-installation` and the log line per process come only with two or
  more providers of the application's own (`getRegisteredApplicationVoiceChannelProviderClassNames()`). In 0.6.0 one
  provider of the application's own beside the package's already warned, and the first available one in container
  order answered.
- **New: the voice transports in the copy sources,** as a commented block headed "only when voice is enabled": the
  transports `voice_live_session` and `voice_ring_deadline` with their routing in the Messenger template of the
  installation skill (`templates/messenger.yaml`), and their two consumers in `examples/workers.yaml`. As shipped, both
  files still hold the six agent transports only.
- **Changed (web): the ring source takes the poll.** `createAgentVoiceRingSource(accountRealtimePoll)` subscribes to
  the application's running poll and never stops it; the application creates and stops the poll. The form of 0.6.0
  that took a function starting a poll of its own is gone.
- **An application that overrides `buildApplicationSeedInputMessages()`** returns `AgentVoiceSeedInputMessages`
  (`AgentVoiceSeedInputMessages::fromMessages()`, an empty set for none); an override that still declares the return
  type `array` no longer loads.
- **An application with a provider adapter of its own** declares
  `?AgentVoiceSeedInputMessages $seedInputMessages = null` in `buildSessionCreationPayload()` and reads the rows from
  the set (`getElements()`).
- **An application that calls or overrides** `closeStaleRunningCalls()`, `getOpenCallsAt()`, `getRunningCalls()`, the
  assembler's methods, `persistCompletedSentences()`, `AgentVoiceCallTraceSummary::fromTraceEvents()`, the protected
  methods of `AgentVoiceCallEndsService` named above, `recordRingTraceEvents()` or `passLinesOn()` hands on and
  receives the sets; an override of `buildLlmMarkdownSummaryLine()` drops the list parameter.
- **An application whose client reads the admin list** reads `agentVoiceCallDerivedValues.elements`.
- **An application with a voice channel provider of its own** needs no change: its provider is asked first, and the
  warning it read in 0.6.0 is gone. An application that overrides the protected
  `getRegisteredVoiceChannelProviderClassNames()` of `AgentVoiceChannelInstallationCheckService` renames the override
  to `getRegisteredApplicationVoiceChannelProviderClassNames()`.

**Found after the 0.6.0 release (also applies to 0.6.0):**

- **New protected methods on `AgentReapStuckConversationsCommand`** (the voice sweep, among them
  `getAgentVoiceCallsService()`): an application command that extends it and already has a method of the same name with
  another return type no longer loads, and every console command dies at boot (`cache:clear` of `post-update-cmd`
  first). Rename the application's method before updating.
- **`app:entity:show-sql`** is ambiguous for the short name `AgentVoiceCall` while the application still has a call
  class of its own: pass the full class name of the application's class to check its table.
- **Web specs:** the specs type-check (`_AgentChatActivityStack.spec.tsx`, `_widget-preview-requests.spec.ts`,
  `_custom-visualization-sandbox-aliases.spec.tsx`, `_createAgentsHttpConversationClient.spec.ts`); no shipped code
  changes.

## 0.6.0

**The voice channel: the owner talks to the agent in the application's window, and the agent rings the owner's open
clients, a client that only polls included. Optional and switched off by default (`AI.agentVoice.enabled`): an
application that does not switch it on gets no tool, no skill, no required table and no new dependency.** Additive. npm
`@mgamadeus/ddd-agents` 0.6.0 in lockstep (new entries `./voice` and `./voice/admin`).

**New (PHP):**

- **A folder `Voice/` in every layer** (`DDD\Domain\AI\{Entities,Services,Repo\DB,MessageHandlers,Exceptions}\Voice\`,
  `DDD\Presentation\{Api\Agents,Api\Admin,Mcp\Client}\Voice\`): the call (`AgentVoiceCall`, state derived, read under
  the rights of its conversation) and its store port (`AgentVoiceCallStoreService`, contract `AgentVoiceCallStore`,
  shipped store `entity`); call life with the one end path (`AgentVoiceCallsService`); admission of a call start and of
  a running call (`AgentVoiceCallAdmissionService`: the right `useVoice`, the daily cap, the model-call gate, the
  longest a call may last); call start and ring (`AgentVoiceCallStartsService`, `AgentVoiceRingService`, the realtime
  message type `agent.voice.ring`, `AgentVoiceRingDeadlineMessage`); the provider seam `RealtimeVoiceProviderAdapter`
  with `OpenAILiveVoiceProviderAdapter`; the briefing (`AgentVoiceSessionContextsService`, the prompt files under
  `config/app/AI/Prompts/AI/Voice/`); the session worker (`AgentLiveVoiceSessionsService`,
  `VoiceLiveSessionAttachMessage`); the routes (`AgentVoiceSessionsTrait`) and the admin list of calls
  (`AdminAgentVoiceCallsTrait`) as controller traits; three tools (`AgentVoiceCallsMCPPackage`, package id
  `agent.voice`: `startVoiceCall`, `endVoiceCall`, `getVoiceCalls`).
- **The agent skill `Agent.Voice`** (`AISkill::AGENT_VOICE`) is bound to the tool package in the shipped
  `skillPackages.php` and offered only while voice can run; an application that replaced that file adds the line when it
  switches voice on. **The right `useVoice`** (`AgentVoiceAccountRights::USE_VOICE`) is not mapped by the shipped
  `accountRights.php`, so nobody holds it until the application says who.
- **Typed value objects where voice hands rows on,** no keyed arrays (`DDD\Domain\AI\Entities\Voice\Calls\`): the
  provider seam takes the seed rows of a session as `AgentVoiceSeedInputMessage[]`
  (`RealtimeVoiceProviderAdapter::buildSessionCreationPayload()`; an application adds its own in
  `AgentVoiceSessionContext::buildApplicationSeedInputMessages()`); the ring is an `AgentVoiceRingPayload`
  (`AgentVoiceRingService::buildRingPayload()`, rendered in one place, `toPayloadJson()`) with the caller context
  `AgentVoiceRingCallerContext` (empty in the package; an application's same-path subclass names its fields in
  `toPayloadArray()` and is filled in `buildCallerContext()`); a completed sentence of a call is a
  `LiveTranscriptSentence` (handed to the worker's hook `keepCompletedSentenceOutOfTheConversation()`), a sentence that
  waits to be written a `LiveTranscriptBacklogSentence`; the call task service answers `AgentCallTaskStart` and
  `AgentCallTaskOutcome`, the progress schedule `AgentVoiceTaskProgressUpdate`. A collection of them is a typed list.
- **The call's signal sources stay where they are:** the enum `PhoneConversationSignalSource`
  (`DDD\Domain\AI\Entities\Conversations\SignalSources\`) with its stored values. The voice services of the package
  write `PHONE_CALL_STARTED`, `PHONE_CALL_ENDED`, `PHONE_DELEGATION` and `PHONE_CALL_UNANSWERED_FOLLOW_UP`; the case no
  class of the package writes (`PHONE_VOICEMAIL`) stays for an application that stores it.
- **Config** `config/app/AI/agentVoice.php` (`AI.agentVoice`, read through `AgentVoiceConfiguration::current()`):
  `enabled` (false), `callStore`, the provider adapters and their settings, `language`, `limits`.
- **Two transports of their own,** `voice_live_session` and `voice_ring_deadline` (`AgentVoiceMessengerTransports`, with
  the routing of the two message classes). Only an application that switches voice on copies them;
  `AgentMessengerTransports` is unchanged.
- **One more table,** the call table of `AgentVoiceCall` (17 package tables). It is in use only while `enabled` is true
  and `callStore` is `entity` (`AgentVoiceConfiguration::isCallTableInUse()`): `missingTables` requires it only then
  (`AgentVoiceFeatureTableConditionProviderService`), and `app:agent:eval-conversations-purge` touches it only then
  (`AIConversationEvalPurgeService`: the calls of a purged conversation are deleted, the pointer of a call the agent
  started from it is emptied; override point `isVoiceCallTableInUse()`). Otherwise the two pointers are listed in
  `getColumnsNotPurged()` and no statement names the table.
- **`config/untrusted-sinks-allowlist.php`:** one entry, the HTTP client of `OpenAILiveVoiceProviderAdapter` (the two
  REST calls of a session go to the provider host of the committed config on fixed paths).
- **`AgentsModule`:** `OWNED_NAMESPACES` gains `DDD\Domain\AI\{Entities,Exceptions,Repo\DB,Services}\Voice\` and
  `DDD\Presentation\Api\Admin\Voice\`; `getPublicServiceNamespaces()` gains `DDD\Domain\AI\Services\Voice\`.
- **The session worker's WebSocket library is suggested, not required:** `ratchet/pawl` and `react/event-loop` are in
  `suggest` (and in `require-dev`). New `AgentsModule::getNamespacesRequiringClasses()` with
  `VOICE_SESSION_WORKER_NAMESPACES` (`…\Services\Voice\SessionWorker\`, `…\MessageHandlers\Voice\SessionWorker\`) and
  `VOICE_SESSION_WORKER_LIBRARY_CLASS`: without the library the session worker and the handler of its message are no
  services and are never loaded; the container compiles and everything else in voice loads (the call, the store, the
  ring, the admin list, the adapter's session creation).
- **One place answers whether voice can run in an installation:** `AgentVoiceCallAdmissionService::canVoiceRunHere()` =
  `enabled` AND the library installed (override point: the `protected` `isSessionWorkerLibraryInstalled()`). The
  admission of a call start, `AgentVoiceChannelProviderService`, the tool package (`isAvailable()`) with its skill, the
  routes and the installation check ask it.
- **`app:agent:check-installation`:** the check `voiceChannel` has a second finding, a WARNING when voice is switched on
  without the library (subject `AI.agentVoice.enabled`; the hint names the two packages). The channel then reads as
  switched off; nothing fails.
- **`app:agent:reap`** closes voice calls a dead worker left running: the default of `closeStaleChannelSessions()` runs
  the new `closeStaleVoiceCalls()` (one line per closed call through `buildClosedStaleVoiceCallLine()`, one count line,
  a lock of its own, `STALE_VOICE_CALLS_LOCK_NAME`). No command, cron line or option of its own. While voice is switched
  off it reads and prints nothing.

**New: a client that only polls is rung (PHP and web):**

- **The account-level realtime read states the reading client's presence.** `GET …/realtimeMessages` with the query
  parameter `clientId` (as on the run-state read; a value that is no client id is ignored, never a 400) records that a
  client of the account is there: `stampUIClientOfAccount()` → new
  `AgentClientPresenceService::recordClientStatementWithoutConversation()`. One entry per account in the channel's
  shared cache, no table, under a key of its own (`ACCOUNT_WITHOUT_CONVERSATION_KEY_PREFIX`), so it never replaces what
  a client that shows a conversation stated; written when the account has none or its newest one is
  `STATEMENT_THROTTLE_SECONDS` (10 s) old, whichever client reads; fresh for `AgentClientPresence::FRESH_FOR_SECONDS`
  (25 s). `findNewestPresenceOfAccount()` answers the fresh statement of a client that shows a conversation first, else
  this one, so `isClientListening()` of the account audience is true while only a polling client is open and a call's
  ring is no longer refused with `no_registered_devices`. A read without `clientId` answers as before and states
  nothing. New hooks of the chat controller traits: `stampUIClientOfAccount()`, `getAgentClientPresenceService()`.
- **A bound transport still answers first** (`askTransportWhetherClientIsListening()`); only without its answer the
  statements decide. A client with a bound transport stops polling and its statement runs out, so an application that
  binds a transport answers that hook for the account audience too.
- **The account read always states a client id** (`GET …/realtimeMessages?clientId=…`), so the server knows a client
  that only polls, with or without `Agent.UI`: the `clientId` option of `createAccountRealtimePoll` when the host gives
  one, else the id of the bound `uiClient`, else an id the HTTP conversation client creates once
  (`createAgentUIClientId()`) and keeps while it lives. `getAccountRealtimeMessages` takes the optional argument
  `clientId`; the conversation reads still state a client id only with a `uiClient`.
- **The account realtime poll reports a cleared message and takes subscribers after its creation** (`./ui`): new
  `AccountRealtimePollSubscriber` (`onMessage`, `onMessageCleared`, both optional) and
  `AccountRealtimePoll.subscribe(subscriber)`, which answers the function that removes the subscriber. A message is
  cleared when a read that started after the message became known holds none of its type and key. A subscriber that
  comes late gets the messages open now before `subscribe` returns, then every arrival; it is told the clear only of a
  message it was handed. The creation-time `onMessage` is optional now. With a bound transport the poll does not read by
  itself: a clear comes with `readNow()` or `readAfterPing()`.
- **The ring source takes the poll or a starter:** `createAgentVoiceRingSource(accountRealtimePollOrStarter)` subscribes
  to the application's running poll (and never stops it) or starts and stops a poll of its own. A ring another client
  answered or declined, or that was withdrawn, stops in a polling client with the read that finds it gone instead of at
  its deadline (`acceptClearedRealtimeMessage()`; `onRingCleared(callId)` only for a ring the subscriber was handed).

**New (web):**

- **Entries `./voice` and `./voice/admin`** (`dist/voice.js`, `dist/voice-admin.js`; the names in `public-api.json`).
  `./voice`: the api of the routes (`createAgentVoiceApi`, `createAgentVoiceFetchBaseApi`), the call store with its
  hooks, `AgentVoiceCallProvider`, the components of a chat (`AgentVoiceChatStartButton`, `AgentVoiceCallBand`,
  `AgentVoiceCallCaptions`, `AgentVoiceInputGlow`), `AgentVoiceIncomingCall` and the ring source. `./voice/admin`: the
  api of the admin routes (`createAgentVoiceAdminApi`, `createStaticAgentVoiceAdminApi`) and the screens
  `AgentVoiceCallsScreen` and `AgentVoiceCallDetailScreen`. Neither entry is in `sideEffects`.
- **Texts and styles as in the rest of the package:** `AgentVoiceCallProvider` takes no `translate` prop, the texts are
  keys of `i18n-keys.json` and go through `AgentsEnvironment.texts` (`useAgentVoiceTranslateText()` for an application's
  own voice component). The voice styles are part of `styles.css`, no stylesheet of their own; every colour and size is
  a custom property `--agents-voice-*` read with its default; class names are module-scoped.
- **Three optional peers, loaded by `./voice/admin` alone:** `@mgamadeus/ddd-admin-ui`, `@mgamadeus/ddd-web` and
  `lucide-react`. `boundary.json` (now in `files`) names per code subpath the optional peers it may import
  (`optionalPeerImports`), and the new check 10 of `scripts/check-package.mjs` fails when another subpath loads one. An
  application without the admin screens installs none of them.
- **`scripts/i18n-keys.mjs`** also reads the texts of the admin screens (their `t` and `m` calls with their contexts)
  into `i18n-keys.json`.
- **Fixed, the default translate** (`provider/environment.ts`): a placeholder is filled only from a replacement the
  caller gave (`Object.hasOwn`), so `%toString%` is no longer filled from the prototype.

**Skills, docs and tests:**

- **Developer skill** `ddd-module-agents-voice-specialist` (the tenth skill, manifest id `voice`; it also owns
  `PhoneConversationSignalSource`); the entry skill routes to it. README section "Voice", `AGENTS.md` section "Voice
  channel".
- **Tests:** the voice suite in `tests/Voice/` (under the package kernel, voice switched off by default; base classes in
  `tests/Voice/Support/`); the kernel without the WebSocket library
  (`tests/Kernel/VoiceWithoutSessionWorkerLibraryTest.php`: the gate map, the imports, the compiled container, the
  answers of the one place, the handler list, the installation finding); the sweep of the reap command
  (`AgentReapStaleVoiceCallsSweepTest`, `AgentReapStaleVoiceCallsSweepRightsTest`); the evaluation purge and the call
  table (`AIConversationEvalPurgeVoiceCallTableTest`); the installation check (a right of a switched-off feature); the
  polling client's presence (`AgentClientPresenceWithoutConversationTest`, `AgentAccountRealtimeReadPresenceTest`, and
  for the ring `AgentVoiceCallStartsServiceStartRingOfAPollingClientTest`). Web specs: the voice specs below
  `src/voice/`, `_account-realtime.spec.ts`, `_agent-voice-ring-source.spec.ts`,
  `_createAgentsHttpConversationClient.spec.ts`.

**Behaviour changes for an existing application.** None of them needs voice switched on to apply.

- **An application command that overrides `AgentReapStuckConversationsCommand::closeStaleChannelSessions()`** calls the
  parent, or the package's sweep of stale voice calls never runs. The default did nothing before.
- **The account-level read writes a cache entry** for a client that states `clientId`, and the web client now always
  states one: one small entry per account, at most every 10 s, and one cache read more per read. The write is the
  realtime port's and does not ask whether voice is switched on. An application that wants none overrides
  `stampUIClientOfAccount()` with an empty body.
- **A conversation client binding of the application's own** is called with the poll's `clientId` option
  (`getAccountRealtimeMessages(clientId)`, the argument is optional) and states an id itself; without one its polling
  clients are not counted as listening.
- **The creation-time `onMessage` of `createAccountRealtimePoll`,** two edges: an answer that comes back after the
  answer of a later-started read is left out (`readNow()` resolves 0, no credential is handed over); the known messages
  are updated before the hooks run, so a hook that throws is not handed the same message again.
- **A text placeholder named like a member of `Object.prototype`** (`%toString%`) stays as written unless the caller's
  replacements hold it (the fix above).
- **`rightsHeldByNobody`** leaves out a right that only tool packages of a switched-off feature require (every class
  that declares it is an MCP package whose `isAvailable()` answers false); it is reported once the feature is switched
  on. `useVoice` is such a right.
- **An application with a voice channel provider of its own** now has two registered providers (the package's is
  registered in every installation and unavailable while voice cannot run): it reads the `voiceChannel` WARNING "several
  providers" and one log line per process. The application's provider still answers, as the first available one.
- **Lists an application's suite may pin:** the declared rights (`AgentDeclaredAccountRightsService`) contain
  `useVoice`; the package's database entities are 17; the realtime message types contain `agent.voice.ring`; the owned
  and the public service namespaces of the module are longer; the types of `./ui` contain
  `AccountRealtimePollSubscriber`. The package's surface snapshot (`agent-package-surface.json`) is unchanged:
  `Agent.Voice` is offered only while voice can run.

**The call table** is `AgentVoiceCalls`, shipped without a table prefix like every package model: an application
regenerates the models with its own `DATABASE_TABLE_PREFIX` (`post-update-cmd`), so its table is
`<prefix>AgentVoiceCalls`. No table is required while voice is off. Database tests of the three atomic writes of the call
store (the answer claim, the end claim of a call nobody answered, the relative booking of seconds) run on MariaDB and
PostgreSQL (`tests/Integration/Voice/`).

**Announced for 0.6.1:** the lists of objects on the voice signatures (`AgentVoiceSeedInputMessage[]`,
`LiveTranscriptSentence[]`, `AgentVoiceCall[]`, the trace rows, the admin's derived values) become sets; a provider of
the application's own wins over the package's without the "several providers" warning; `createAgentVoiceRingSource()`
keeps only the poll form. An application binding voice on 0.6.0 adapts its overrides with 0.6.1.

**An application that already has voice classes of its own** (a voice channel below its root namespace, at the paths of
these classes) keeps what it adds as same-path subclasses and deletes what the package now ships. Where a path or a name
differs:

- **The session worker** is `DDD\Domain\AI\Services\Voice\SessionWorker\AgentLiveVoiceSessionsService`: a subclass in a
  folder `Services\Voice\Live\` moves to `Services\Voice\SessionWorker\`. **The attach message and its handler**
  (`VoiceLiveSessionAttachMessage`, `VoiceLiveSessionAttachHandler`) are in
  `DDD\Domain\AI\MessageHandlers\Voice\SessionWorker\`, not directly in `MessageHandlers\Voice\`. Only classes of these
  two folders import the WebSocket library.
- **The attach message's class name is a routed and queued name.** The application's Messenger routing names the new
  class (take `AgentVoiceMessengerTransports::ROUTING_BY_MESSAGE_CLASS`), and the queue of `voice_live_session` is
  drained before the deploy: a message queued under another class name finds no handler.
- **No module class and no command of its own.** `AgentsModule` owns the voice namespaces, so a module class the
  application registered for them goes. Stale calls are closed inside `app:agent:reap`: a command of the application's
  own that closed them goes with its cron line (the sweep prints lines and has no JSON output), and an override of
  `closeStaleChannelSessions()` calls the parent.
- **The skill** is `AISkill::AGENT_VOICE`: an enum of the application's own for `Agent.Voice` goes, and a
  `skillPackages.php` of its own binds `AISkill::AGENT_VOICE => [AgentVoiceCallsMCPPackage::class]`.
- **Typed answers and override points.** `AgentCallTasksService::startAgentTaskOnTranscript()` answers
  `AgentCallTaskStart` (`started`, where an array held `ok`), `findAgentTaskOutcome()` answers `AgentCallTaskOutcome`,
  `AgentVoiceTaskProgressSchedule::decideUpdateAt()` answers `AgentVoiceTaskProgressUpdate`. An override of
  `buildApplicationSeedInputMessages()` returns `AgentVoiceSeedInputMessage[]`, one of `buildCallerContext()` returns an
  `AgentVoiceRingCallerContext`, one of `keepCompletedSentenceOutOfTheConversation()` takes a `LiveTranscriptSentence`,
  and a provider adapter of the application's own takes the seed rows typed. What the provider and a ringing client
  receive is unchanged.
- **A worker of the application's own** that carries the calls without the package's session worker: answer
  `isSessionWorkerLibraryInstalled()` for it and override `openProviderSessionForCall()` of the routes trait, which
  attaches the package's worker.
- **Web:** the components and the admin screens come from the two entries; texts through `AgentsEnvironment.texts`,
  custom properties `--agents-voice-*`, the styles with `styles.css`.

## 0.5.17

**The web package no longer needs axios: the request stand-ins of the widget preview and the widget-image capture
replace `XMLHttpRequest` (the transport of axios's browser adapter) instead of `axios.defaults.adapter`; new opt-in
`interceptFetch` for the frozen capture.** Additive and non-breaking: with the default options a host on axios gets the
answers it got before; a host on `fetch` opts in. npm `@mgamadeus/ddd-agents` 0.5.17 in lockstep (no PHP change).
Contributed through a pull request.

- **axios** left `peerDependencies` (it was optional), `peerDependenciesMeta`, `devDependencies` and the lockfile; no
  module of the package imports it. A host may keep axios: its browser adapter sends through `XMLHttpRequest`, which
  the stand-ins answer.
- New internal module `src/request-interception/browser-request-interception.ts` (not an entry):
  `interceptXMLHttpRequests(handler)` and `interceptFetchRequests(handler)` replace `XMLHttpRequest` or `fetch` (on the
  window and the global object) until the returned function is called. The handler answers with a `Response` or
  throws; a thrown error fails an `XMLHttpRequest` like a network error (status 0, no header, no body) and rejects a
  `fetch`. The `XMLHttpRequest` stand-in supports `open`, `setRequestHeader`, `send`, `abort`, `timeout`,
  `withCredentials`, `responseType` `""`, `text`, `json`, `blob`, `arraybuffer`, `response`/`responseText`,
  `status`/`statusText`/`readyState`/`responseURL`, `getAllResponseHeaders`/`getResponseHeader`, `upload` with progress
  events, the `on…` handlers and listeners for `loadstart`, `progress`, `load`, `error`, `abort`, `timeout`, `loadend`
  and `readystatechange`. A `fetch` input may be a string, a `URL` or a `Request` of any realm (recognised by its brand,
  `Object.prototype.toString`, never `instanceof`).
- `installFrozenWidgetRequests(responses, fail, options?)`: `XMLHttpRequest` answers as the former axios adapter (a
  supplied GET by its key `METHOD /path?sortedQuery`, a copy per read, no response header; anything else
  `MISSING_FROZEN_RESPONSE`); `fetch` stays untouched by default, as before. **New:** `options.interceptFetch` (default
  false) answers `fetch` the same way; only a static bundle image of the page's origin and a request of the Google Maps
  SDK (`maps.googleapis.com` `/maps/`, `/$rpc/`, `maps.gstatic.com` `/mapfiles/`, https) still go to the network
  unchanged, any other origin fails with `MISSING_FROZEN_RESPONSE`.
- `installLiveWidgetRequests`: unchanged signature. The `fetch` stand-in keeps its rules; `XMLHttpRequest` follows the
  former axios adapter's rules (the scoped capture read only, answered with its JSON and no header; anything else
  `WIDGET_HYDRATION_FAILED`, failing without URL, headers, token or remote body). In a map capture a Google Maps SDK
  request sent through `XMLHttpRequest` goes through the `fetch` stand-in and its map rules (no credentials, no
  referrer, the allowed headers, `MAP_ASSET_FAILED` on failure), so a map is drawn whichever transport the SDK uses.
- `installWidgetPreviewRequests`: unchanged signature. `XMLHttpRequest` as the former axios adapter (a missing response
  fails without response and is reported, a `__status` entry answers with its status and `__body`, `__pending` never
  answers); the `fetch` stand-in keeps its answers.
- Fixed: a `Request` of another realm passed to the live or the preview `fetch` stand-in is read by its URL, method,
  headers and body (before, `instanceof Request` failed and the stand-in read `[object Request]` as the URL).
- Specs: `_browser-request-interception.spec.ts` (the stand-ins), `_live-widget-requests.spec.ts`,
  `_widget-image-render.spec.ts` (frozen, default and `interceptFetch`) and the new `_widget-preview-requests.spec.ts`,
  with plain `fetch` and `XMLHttpRequest`, the security cases (no token, credentials, URL or remote body leak; fail
  closed) included. README: the peer set without axios and the request stand-ins.
- `isGoogleMapsSdkRequestUrl(url)` (`widget-image-google-map.ts`): the one Maps SDK predicate of the live and the frozen
  capture. The upload side of the `XMLHttpRequest` stand-in is its own module
  (`src/request-interception/intercepted-xml-http-request-upload.ts`).

**Behaviour changes for a host on axios** (axios now builds its result from the `XMLHttpRequest` stand-in instead of
receiving the adapter's object; checked with axios 0.28 and 1.7):

- A failed request (a missing preview fixture, a refused frozen or live request) rejects with axios's own
  `Network Error` (`code` `ERR_NETWORK`, no `response`) instead of the adapter's error object. The failure and readiness
  codes are the same; no token, request header, URL or backend response reaches the error.
- Preview `__status`: axios's `validateStatus` decides. A 2xx `__status` now resolves with `__body` (before: every
  `__status` entry rejected); 3xx, 4xx and 5xx reject with `response.status` and `response.data` as before; only a
  status of 400 or more is reported as a failed request, as before.
- A 204, 205 or 304 `__status` has no body: axios gives `data` `""` instead of `null`.
- A `__status` outside 200–599 cannot be a response: it fails as a network error.
- Every `XMLHttpRequest` of the page is answered now, not only the requests of axios's default instance: a raw
  `XMLHttpRequest` and an axios instance created before the install get the same answers and failures (before, they
  went to the network). An axios instance with an adapter of its own (not `xhr`) is not answered.
- **Specs:** a spec setup that gives axios an adapter of its own (a fallback for unmocked requests) no longer reaches the
  stand-ins; such a spec gives axios its browser adapter (`xhr`) back. A stubbed `fetch` answer for the live capture
  carries `text()`: the scoped read parses the text.

## 0.5.16

**A blocked or not-applicable container prunes its whole subtree in every count, walk and marker of the task plan; one
leaf definition; the reasoning-effort floor reports what the call sends; a stalled model's turn says it got no answer
instead of naming the step limit.** Package tests of the turn head, of "already decided this turn", of the
reasoning-effort matrix, of the tool-result screen, of the release of a worker turn, of the loop's exits, of the origin
predicates, of the run-state sets and of the task-plan tables, contributed by an application team. npm
`@mgamadeus/ddd-agents` 0.5.16 in lockstep (no web change).

- **Task plan, pruned subtrees:** the rule of `hasOpenItems()` now holds everywhere. `countItemsByStatus()` (the "Plan
  now" counts) counts a not_applicable container done and its subtree nothing (before: "1 done, 2 open" on a plan with
  nothing open). The owed walks (`hasOwedOpenItems()`, `getOwedOpenLeafTextsByNumberPath()`, the skill lookahead, the
  tickable list after a call, `hasOwedOpenItemsForProgressStepKey()`) and both platform closings never reach a leaf
  under a blocked or not_applicable container: a completed call no longer closes such a leaf, as the turn end never
  did. The `← next` marker never lands inside such a container. The progress-step members, the purposed run's open
  items and the criteria review count such a node as the container's verdict; the outcome summary lists the container
  in place of its subtree. New `TaskPlanItemAddresses::getLeavesOutsideTerminalContainers()`,
  `TaskPlanItemAddress::getStatusOfCoveringTerminalAncestor()`.
- **One leaf definition:** `TaskPlanItem::isLeaf()` (no subtask level or an empty one) is read by the address walk, the
  leaf count, the tick gate and the two step-key checks, which tested `subtasks === null` and never judged an item
  with an empty level.
- **Reasoning effort:** `AgentReasoningEffortLimits::buildFloor()` reports the effort the call is sent with. Its source
  says `purpose` for the purpose's base effort, as the control panel's baseline does (before: `configured`). Under site
  `off` (and the kill switch) the floor is the catalog's effort, because the call sends nothing of this layer — the
  purpose's base and minimum, the plan item's minimum and the row pin belong to the site and apply under `shadow` and
  `on` only (unchanged; the decisions and purposes skills say so now). A fixed effort reports as `fixed`.
  `resolveFloorEffort()` takes an optional source of its base.
- **Stalled model:** `AgentLoopStopReason::EMPTY_FINAL_TEXT` has its own terminal texts: the ERROR row "Turn ended
  without an answer: the model returned no text, also after the nudges." and the run report's stop reason
  `AgentRunReport::STOP_REASON_MODEL_GAVE_NO_ANSWER` ("the AI model gave me no answer, even after I asked it again.").
  Before, both named the step budget after four of forty steps. The report text is a new English translation key
  (`AgentOwnerFacingTextTranslationService`); a host with its own translations adds it, else English is shown.
- **TurnHeadTest stays off the database:** each case starts with no entity manager in the process and asserts that
  none was created, so a run with a database writes nothing and a swallowed connection error cannot pass it.
- New package tests below `tests/Domain/AI/Services/Decisions/SiteOutcomes/`, `…/Conversations/RunRelease/`,
  `…/Conversations/LoopExits/`, `…/Conversations/Agent/TaskPlanRecord/`, `tests/Domain/AI/Entities/Conversations/`
  and `…/TaskPlan/Characterization/`; the rows of the findings flipped to the fixed behaviour.
- Loop, decisions and purposes skills.

## 0.5.15

**A completed `wait_for_sub_agents` is no longer an action of the turn: the final answer is not asked to report it,
the judge's write ledger leaves it out and it starts no plan re-sweep; the dispatch's always-false `awaitingDelegates`
is deprecated.** Package tests of the dispatch table of a tool call and of the loop's tool-name lists, contributed by an
application team. npm `@mgamadeus/ddd-agents` 0.5.15 in lockstep (no web change).

- **Control tools that change nothing:** new `AgentMetaTools::CONTROL_TOOLS_CHANGING_NOTHING_NAMES`
  (`wait_for_sub_agents`) and `isControlToolChangingNothing()`, read by
  `AgentModelInput::completedWritesAnswerContractHint()` (no "Completed so far in this turn: wait_for_sub_agents"),
  `AIConversationAuditRenderService::renderWriteLedger()` and `ToolCall::canHaveChangedTheRecordWhenCompleted()` (false:
  no re-sweep of the seeded plan's leaves after a wait). A wait still ends the reuse of the turn's reads: the
  sub-agents may change the data while the turn waits. `message_sub_agent` stays an action, like `delegate`: the
  answer may report the instruction, and on a sync drive the sub-agent's run it starts writes within the call.
- **`AgentToolCallAnswer::$awaitingDelegates` deprecated:** `dispatchToolCall()` never raised it; a turn parks for
  awaited delegations through `AgentToolCallFollowUpsOutcome::$awaitingDelegates`
  (`AgentCompletedToolCallFollowUpsService`). The field and `withFlags()` stay; the loop still ORs the field in, so a
  host's dispatch override that raises it keeps working. The comment over the dispatch's flags is corrected. No loop
  change.
- New package tests below `tests/Domain/AI/Services/Conversations/Agent/DispatchTable/` (repeat guard, meta-tool
  branches, earlier calls, execution and catch arms) and `AgentMetaToolNameListsMembershipTest`, with the wait cases
  adjusted to the fix.
- Tools skill: the meta-tool contract names the new list and where a turn parks.

## 0.5.14

**A failing decision site no longer takes the later sites and the request rows with it; the display summary names only
finished actions; the compaction breakdown knows a purpose's budget by its stamp.** Package tests of the decision sites'
outcomes, the compaction threshold, the consistency report and the compaction telemetry, contributed by an application
team. npm `@mgamadeus/ddd-agents` 0.5.14 in lockstep (no web change).

- **Turn start:** `applyTurnStartDecisions()` isolates every site's application. A throw is logged as a warning (trace
  `turn.decisions.applicationFailed`) and leaves that site as without the decision; before, one catch around all of them
  skipped the later sites and the request events of requests that were sent and billed. The order is the new
  `AgentTurnStartDecisionBatchService::SITES_IN_APPLICATION_ORDER`, the application `applySiteAnswer()`. A lost run claim
  leaves the method as before (no slice, no collected event).
- **Sub-skill passes:** a sub-skill child, the follow-up pass and the pass after the chat model loaded a skill keep their
  request event when the application of the answer throws; after a chat-model load the other skills' passes go on and
  a failed one is not announced as loaded.
- **Display summary:** an ACTION line is written only for a COMPLETED or FAILED call; PENDING, RUNNING, cancelled and
  status-less calls got one too, while the summary prompt reads an ACTION line as executed. An action still unfinished
  in the newest turn holds the summary's coverage marker before it (`AIConversation::getDisplaySummaryCoverageIndex()`), so the
  next incremental refresh carries its line.
- **Compaction breakdown:** the purposed start records its trigger on the settings
  (`CompactionSettings::$triggerTokensStampedByPurpose`, in the stored JSON, hidden on the API), so a budget stamped under
  another model's window is reported as `purposeContextBudget`, not as an override nobody set. Settings without the stamp
  are matched by value as before. The applied threshold and the wire fields are unchanged.
- Docblocks: `modelEffectiveContextTokens` is the model's own value, not the applied one; the fallback is 100000; the
  telemetry's list of meta tools.
- New package tests below `tests/Domain/AI/Services/Decisions/SiteOutcomes/` and three in `CompactionCharacterization/`,
  with cases for each fix.
- Decision and observability skills.

## 0.5.13

**Agent.UI requests reach a real client again; the state sweep lets the application's answer decide; the resume text
"closed by the platform" only for a schedule the platform cancelled; the eval fire checks the status before it writes;
the narrow split view keeps a way back to a closed canvas; package tests of the service methods that move a schedule
outside its tools.** The schedule service tests were contributed by an application team. npm `@mgamadeus/ddd-agents`
0.5.13 in lockstep.

- **Agent.UI (critical):** Core's `Cache::get()` answers a miss with `false`, not null.
  `AgentClientToolRequestsService::hasAnswer()` compared with null, so every unanswered request counted as answered and
  `findDeliveryForClient()` delivered none to a real client (the scripted evaluation client does not go through it).
  `hasAnswer()` and the fallback of `claimAnswer()` (a cache without an atomic counter) treat `false` and null as a miss
  (new `AgentClientToolRequestsService::isCacheMiss()`); `AgentClientPresenceService::readSharedCacheValue()` answers a
  miss as null. Every other cache read of the package already checks the type of the value. The package's cache double
  (`InMemoryCacheGroupDouble`) now answers a miss with `false` like Core; new cases: an unanswered request is delivered
  through `findDeliveryForClient()` and an answered one is not, and the first answer wins on a cache without a counter.
- **State sweep:** `applyAutomationStateSweepToSchedule()` asked `refusesAutomation()` under
  `scheduleStateSweep:<status>` and dropped the answer: a scope the application lets run (its guard off, a support
  override) had its schedules paused or cancelled all the same, while the fire and the resume ran. A pause or a close
  is now applied only when the application refuses (`AIConversationSchedulesService::STATE_SWEEP_REFUSAL_OPERATION_PREFIX`
  followed by the target status); without a refusal the row stays as it is and no run is cancelled. A re-arming asks
  nothing. **Hosts** that override only the find methods of `AgentAutomationEligibilityService` and rely on the sweep to
  pause: override `refusesAutomation()` as well (the package's default refuses nothing).
- **Dry run of the sweep:** it asks the application nothing any more (a host that logs refusals logged one for a row the
  dry run left alone). It answers the transition the state leads to; a pause or a close carries the new
  `AIConversationScheduleTransition::$appliesOnlyWhenTheApplicationRefuses`, and the command's dry-run line adds
  "— would ask the application (scheduleStateSweep:PAUSED), applied only if it refuses". The port is unchanged.
- **Resume text:** the RESUME rule names the platform state (`REFUSAL_CLOSED_BY_PLATFORM_STATE`) only for a PAUSED or
  CANCELLED row with a `stateReason`; an ARCHIVED, ACTIVE, EXPIRED or DONE row with a reason left in it gets "Schedule 42
  cannot be resumed in status ARCHIVED." (before: "was closed by the platform (account suspended) and is archived — …").
  `transitionStatus()` (the owner's pause, resume, cancel, archive and the platform's expire, done) clears a reason left
  in the row in the same write (`status,stateReason`, `status,nextRunAt,stateReason`); a row without a reason is
  written as before.
- **Eval fire:** `fireEvalScheduleNow()` moved `nextRunAt` to now before the claim, also for a PAUSED, CANCELLED or
  expired eval schedule whose claim is then lost. It now checks the run-now rule first (the manual fire interval is the
  only rule it skips) and throws the run-now refusal (`assertScheduleMayRunNow()`) without a write.
- **Split view (web):** in a narrow split with the canvas closed, the split view's "Re-open canvas" toggle now floats over
  the chat whenever a canvas exists to reopen; before, only the chat's own button could reopen it and a host did not
  show that button in that state. New optional `sideToggle.mainPaneShowsReopen` (`AgentsSplitViewProps`): the chat sets
  it while its own reopen button is shown, so there is no second toggle. Cases in `_default-split-view.spec.tsx`.
- New package tests: `AIConversationSchedulesServiceManualFireTest` (run-now guard, fire now, eval fire, start now),
  `AIConversationSchedulesServiceRunTerminalTest` (failure streak, close of a one-time task, done criteria, the turn
  path), `AIConversationSchedulesServiceStateSweepTest` (pause, close, re-arming, rows left alone, scope, dry run) with
  their doubles; cases for the four fixes added. `AIConversationScheduleTransitionTest`: RESUME rows of a row with a
  platform reason per status.
- Autonomy skill (eligibility, schedules), entry skill trap on cache misses.

## 0.5.12

**The schedule tools tell the model what happens: a cancelled schedule is not "resumed by itself", a paused schedule
has no next firing, a resume of a schedule whose lifetime is over closes it; a package test of the four tools that
change a schedule.** The tools test was contributed by an application team. npm `@mgamadeus/ddd-agents` 0.5.12 in
lockstep (no web change).

- `resumeTaskSchedule` on a schedule the state sweep CANCELLED for an ended or erased scope: before, "Schedule 42 was
  paused by the platform (agent space ended) and resumes by itself once the <billing entity> or account is active
  again" — the sweep never re-arms a final status. Now (`assertScheduleMayBeResumed()`): "Schedule 42 was closed by the
  platform (agent space ended) and is cancelled — it does not resume and never fires again. Once the <billing entity>
  or account is active again, a new schedule is needed." A PAUSED schedule the platform paused keeps its text.
- `updateTaskSchedule` on a PAUSED schedule: before, "Next firing: …" from the anchor the pause leaves in the row (for
  a paused one-time task whose moment moved: the old moment). Now `nextRunAt` is null and the note says "It is PAUSED
  and does not fire until resumed (resumeTaskSchedule); once resumed, it fires at <the one-time moment> (<weekday>)" or
  "… at the next slot of its cron after the resume". The stored state is unchanged.
- RESUME of an owner-PAUSED schedule past its `ttlAt` or its `maxIterations`: `AIConversationScheduleTransition` now
  answers "allowed → EXPIRED" (decided after the passed one-time moment, before the scope's eligibility; no re-arm).
  Before, the resume re-armed it, answered "Schedule resumed. Next firing: …" and the first fire scan expired it
  without a run. New `AIConversationSchedulesService::resumeSchedule()` runs the guard and writes the status the
  transition leads to (ACTIVE with the anchor from now, or EXPIRED, one `status` write), and returns the transition.
  `resumeTaskSchedule` answers the EXPIRED outcome with `nextRunAt` null and "Schedule 42 was not resumed: it has
  ended — its lifetime (ttl) has passed | its runs are used up (3 of 3) — and is now EXPIRED; it never fires again. …
  a new schedule is needed (scheduleOneTimeTask or createRecurringTaskSchedule)." **Hosts** whose own resume
  endpoints call `assertScheduleMayBeResumed()` and then `transitionStatus(…, ACTIVE)` keep the old behaviour; switch
  them to `resumeSchedule()`. `canBeResumed()` is true for such a row (the resume closes it).
- The tool description of `resumeTaskSchedule` names the EXPIRED outcome; `agent-package-surface.json` regenerated
  (host surface snapshots change once for that description).
- New test `AgentTaskSchedulesMCPPackageTransitionToolsTest` (131 cases) with `TaskScheduleRecordingWritesDouble`
  and `ResumeRecordingEligibilityServiceDouble`: pause, resume, delete and update called as the loop calls them on a
  schedule in each status — refusal texts, written columns, answers; cases added on ingest for the three answers above.
  `AIConversationScheduleTransitionTest`: RESUME rows for a schedule past its ttl and one whose runs are used up, and
  the end of the lifetime told before the scope.

## 0.5.11

**Core floor `mgamadeus/ddd ^3.47.1`; a schedule expires only while ACTIVE; a package test of the transition table of
a schedule.** The transition table test was contributed by an application team. npm `@mgamadeus/ddd-agents` 0.5.11 in
lockstep (no web change).

- Core 3.47.1: the attribute-instance cache of a property keyed on the lookup flags, and `FiltersDefinitions` reads
  the framework's `Choice` with `IS_INSTANCEOF`. Before, the filter description of a property with a `Choice` listed
  its allowed values only when no exact-name read of the attribute had run first in the process, so the shipped
  surface (`src/Testing/Agents/Surface/agent-package-surface.json`) depended on the order of the tests. The filter
  descriptions now always list the allowed values ("one of [...]") and the value check always applies.
  A second order dependence of the surface test was in the package's own suite: `AgentInstallationCheckServiceTest`
  resolved `AISkill`'s process-wide skill binding from a test binding and left it behind, so the surface test after
  it saw no skills; the test now restores the binding. The surface test passes with and without the installation
  check tests before it, in either order, and two regenerations are byte-identical.
  **Host surface snapshots change once:** the filter descriptions of e.g. `getTaskSchedules` gain the allowed values
  of `status` and `reportChannel`; accept the difference once (`REGENERATE_AGENT_SURFACE_SNAPSHOT=1`).
- `AIConversationScheduleTransition::OPERATION_EXPIRE` has a status rule: only an ACTIVE schedule expires. A PAUSED
  or final (EXPIRED, DONE, CANCELLED, ARCHIVED) schedule past its ttl or its runs is refused with `REFUSAL_STATUS`
  (before: "allowed → EXPIRED" for every status). The fire command asks only for ACTIVE rows, so nothing it writes
  changes; a second caller can no longer move a final status. A paused row past its ttl expires at the first fire
  scan after a resume; a platform-paused one-time row whose moment passed is still closed by the state sweep.
- `REFUSAL_ALREADY_FIRED` (start-now) stays: `createSchedule()` caps every one-time schedule at one run, and such a
  schedule that fired is told `EXPIRED` first; the reason is reached by a one-time schedule without a cap (a host's
  writer that bypasses `createSchedule()`, rows written without one). The precedence is unchanged; the package's only
  start-now caller starts a schedule it has just created.
- New test `AIConversationScheduleTransitionTest`: every operation on every status per kind of schedule, the resume
  with the eligibility of the scope, the manual fire interval, expiry, the state sweep table, an unknown operation,
  and a guard that every `OPERATION_*` and `REFUSAL_*` constant has a case (311 cases; the EXPIRE row added on
  ingest).

## 0.5.10

**Schedules: the frequency floor counts per wall-clock day, a skip for a running previous run gives its iteration
back, a dry run says "would expire"; the installation check probes the database with a short connect timeout; package
tests for the creation rules of the task tools and the occurrence of a schedule.** The creation-rules and occurrence
tests were contributed by an application team. npm `@mgamadeus/ddd-agents` 0.5.10 in lockstep (no web change).

- Frequency floor (DST): `AIConversationScheduleCreationLimits::countCronFiringsPerDay()` counted the firings within 24
  ELAPSED hours. On the eve of the change to summer time those span 25 wall-clock hours, so a cron with four fixed times
  of day counted five in the hour before its evening firing and `createRecurringTaskSchedule` / `updateTaskSchedule`
  refused it (`0 6,10,14,18 * * *`, Europe/Berlin, 2027-03-27 17:30: 5; 16:30 and 18:30: 4); on the eve of the change
  back an hour counted three. The window is now 24 wall-clock hours in the schedule's zone (from now to the same local
  time the next day, `AIConversationSchedule::computeWallClockWindowEnd()`), so N fixed times of day count N at every
  hour of the year. The rule stays "at most 4 firings per day". `countCronFiringsWithinDays()` and
  `computeCronOccurrencesWithinDays()` use the same wall-clock window (monthly cost estimate, agenda: N calendar days
  instead of N × 24 h).
- Occurrence skip for a previous run in progress: the claim had already counted the iteration and moved the anchor; the
  not-eligible and pot skips gave the iteration back, this one did not, so a recurring schedule with `maxRuns` lost
  one real run per such skip. It now refunds through `refundClaimedOccurrence($schedule, reArmNow: false)` like the
  other skips: the anchor stays on the next slot (no immediate retry); a one-time schedule is left as it is.
- `app:agent:fire-due-schedules --dry-run`: an expired schedule printed "transitioned to EXPIRED" and was counted as
  expired although nothing was written. It now prints `Expired (dry-run): schedule N passed its ttl/maxIterations —
  would expire` and counts nothing, as a due schedule's "would fire".
- `app:agent:check-installation`, check `missingTables`: the tables are read over a probe connection of its own — the
  default connection's parameters (read without opening it) plus a connect timeout as a driver option of the probe
  only (`PDO::ATTR_TIMEOUT` for `pdo_mysql` / `pdo_pgsql`, `MYSQLI_OPT_CONNECT_TIMEOUT` for `mysqli`), connected once
  (no second attempt of the platform detection), closed afterwards. New key `databaseConnectTimeoutSeconds` (default
  5, at least 1) in `config/app/AI/installationCheck.php`. A host that does not answer is the existing WARNING, now
  naming the timeout. The command probes before it reads its default account and skips that read when the probe gets
  no answer (the second wait). With an unreachable host the command took about 181 s; now about the timeout.
  New value object `AgentInstallationDatabaseProbe`; `AgentInstallationCheckService::findDatabaseProbe()`,
  `getDatabaseConnectTimeoutSeconds()`, override points `buildProbeConnectionParams()`, `findDefaultConnectionParams()`.
- Tests: `AgentTaskSchedulesMCPPackageCreationRulesTest` (52 cases: active cap, frequency floor incl. a zone with
  summer time, daily creation cap, `maxRuns`, title, report channel, zone, one-time moment, scheduled-run guard,
  background start), `AIConversationSchedulesServiceOccurrenceSpawnTest` (the run a claimed occurrence starts and the
  order and writes of the guards), `AgentFireDueSchedulesCommandPathsTest` (rows gone or inactive, expiry, dry run,
  lost claim, throwing spawn, late one-time), `AIConversationScheduleExpiryBoundariesTest`,
  `AIConversationScheduleCronFiringsPerDayTest` (both summer-time changes in Europe/Berlin and America/New_York, a
  normal day), `AgentInstallationDatabaseProbeTimeoutTest` (an unreachable TEST-NET host with a timeout of 1 s on
  MariaDB and PostgreSQL drivers, the probe's parameters).

## 0.5.9

**Host guards: the installation check sees which class runs under a command's names, two rights checks, a test case
that makes the check a CI gate, and the tools' declarations in the surface document.** Contributed by an application
team. npm `@mgamadeus/ddd-agents` 0.5.9 in lockstep (no web change).

- `app:agent:check-installation`, check `consoleCommands` (only with a console application): it now builds every
  name and alias of a package command once and reports, beside a name the console does not resolve (WARNING, as
  before):
  - a name the console lists and cannot build — **BLOCKING** (every run of it throws; the finding carries the first
    line of the reason);
  - a name that runs a class which is no subclass of the package command — WARNING (the framework lets a command
    replace another by name, so it may be meant);
  - an application subclass without `#[AsCommand]` (it takes the package command's names) while a name runs another
    class — WARNING (its overrides never run; usually it is not registered);
  - two such application subclasses of one package command — WARNING;
  - the names of one package command running different classes — WARNING.
- New check `skillOnlyRights` (WARNING): a skill names a right in `requiredAccountRights` that no tool of its bound
  packages requires (tool attribute, class attribute or the tool's overlay) — the right hides the offer while the
  tools still execute over the HTTP MCP route and the console; a misspelled right name shows here too. Accepted per
  skill in the new key `acceptedSkillOnlyRights` of `config/app/AI/installationCheck.php`.
- New check `rightsDeclaredOutsidePackages` (WARNING): `#[MCPRequiresAccountRights]` on a class below
  `Presentation/Mcp` that is no MCP package (a bundle, a controller), where it gates nothing.
- `DDD\Testing\Agents\Installation\AgentInstallationCheckTestCase` (abstract, extends PHPUnit's `TestCase`): runs the
  installation check in the application's suite. Hooks `createConsoleApplication()` (null skips `consoleCommands`),
  `getFailingSeverities()` (default BLOCKING), `getCheckNamesNotFailingTheTest()`. Accepted findings are read from
  the same config as the command. Below `DDD\Testing\Agents\`, excluded from the container like the surface hooks.
- Surface document (`AgentSurfaceDocumentBuilder`): per tool two new parts — `declarations` (every attribute of the
  tool method but `#[MCPTool]`, short class name => its declared arguments, nothing instantiated) and `overlay`
  (`sets`: the keys of the tool's `AI.toolOverlays` entry the overlay reads, plus `ownerFacingSubject`). The shipped
  `agent-package-surface.json` is regenerated (about 68 KB → 85 KB).
- **Host surface snapshots:** after the update, `testThePackagesSurfaceDiffersOnlyWhereTheApplicationAcceptedIt()`
  shows new differences wherever the application adds an overlay to a package tool or redeclares a package tool's
  attributes in a same-path subclass, and `testTheOfferedSurfaceIsThePinnedOne()` shows the new parts of the
  application's own tools. Regenerate both files (`REGENERATE_AGENT_SURFACE_SNAPSHOT=1`), review, commit.
- Tests: command-name owners, the unbuildable-name BLOCKING finding, skill-only rights (11); declarations and overlay
  of the surface (5). Entry skill reference "installation-check", observability reference "characterization-tests",
  README, source ownership.

## 0.5.8

**A characterization test hook for applications: the agent surface snapshot.** Contributed by an application team.
npm `@mgamadeus/ddd-agents` 0.5.8 in lockstep (no web change).

- `DDD\Testing\Agents\Surface\AgentSurfaceSnapshotTestCase` (abstract, extends PHPUnit's `TestCase`): an application
  pins what its agent is offered — skills, tool packages, tools, parameters (documented and wire schema), purposes,
  HTTP MCP bundles — under its own container, config and bindings. A failure names each changed value by its path
  (`~ packages → X → tools → y → description: … => …`), not a file hash. Hooks `getPinnedSurfaceFile()` (abstract),
  `getAcceptedDifferencesFile()`, `getPackageSurfaceFile()`, `findPurposeNames()` (`findPurposeNamesInDirectory()`),
  `findBundleClasses()`, `createSurfaceDocumentBuilder()`, `buildSurfaceDocumentToPin()`. `REGENERATE_AGENT_SURFACE_SNAPSHOT=1`
  writes the files instead of comparing.
- The package ships its own surface, `src/Testing/Agents/Surface/agent-package-surface.json` (9 skills, 9 packages,
  3 purposes, about 67 KB), pinned by the package's `AgentPackageSurfaceTest`. With an accepted-differences file an
  application keeps only where it differs from the package's entries (path => its value, `(absent)` for a package
  skill it does not offer), and its pinned file holds its own entries only.
- `AgentSurfaceDocumentBuilder` (values up to `MAXIMUM_PLAIN_TEXT_CHARACTERS` = 120 / `MAXIMUM_PLAIN_MAP_CHARACTERS` =
  240 characters stay readable, longer ones become `#<12 hex> (<n> characters)`), `AgentSurfaceDocument` (the five
  parts), `AgentSurfaceDocumentComparer` (value-by-value tree comparison, entry-wise helpers, no container),
  `AgentSurfaceDifference` / `AgentSurfaceDifferences`.
- Module: `DDD\Testing\Agents\` is an owned namespace and excluded from the container (`getExcludePatterns()` adds
  `Testing`, as the framework excludes its own `src/Testing`): a production install without PHPUnit never loads the
  hooks.
- Tests: the comparer (12), the builder's value rules (6), the package surface. Observability skill reference
  "characterization-tests", package-suite reference, README.

## 0.5.7

**Two generic enablers for packages beside ddd-agents: a voice channel provider port and the account-level realtime
read.** npm `@mgamadeus/ddd-agents` 0.5.7 in lockstep.

- `AgentVoiceChannelProvider` (`DDD\Domain\AI\Services\Conversations\Channels`, `#[AutoconfigureTag]`, tag
  `ai.agent_voice_channel_provider`): `isVoiceChannelAvailable()`, `findLiveAnsweredCallChannelType()`,
  `putCallReachVariantsInto()`, `findCallTaskTextsOfConversation()`. `AgentVoiceChannelService` keeps its methods and
  asks exactly one provider — the first available in container order; without one it gives today's answers ("no voice
  channel"); a provider that throws is logged and the question gets the default. A same-path subclass of the service
  keeps working.
- `app:agent:check-installation`: new check `voiceChannel` — a WARNING when more than one voice channel provider is
  registered (only the first available one is asked).
- Chat controller traits: `GET …/realtimeMessages` (`getAccountRealtimeMessages()`, body
  `buildAccountRealtimeMessagesResponse()`; `AgentAccountRealtimeMessagesGetRequestDto` with `clientId`,
  `AgentAccountRealtimeMessagesGetResponseDto` with `realtimeMessages` and `realtimeListenerCredential`): the open
  messages addressed to the signed-in account (`AgentRealtimeAudience::forAccount()`), optionally to one client,
  expired ones left out, and the listener credential without a conversation. Same gate and delivery rules as the
  run-state read; 403 without a signed-in account. Hooks `findRealtimeMessageDeliveriesOfAccountClient()`,
  `findRealtimeListenerCredentialOfAccount()`, `getAgentRealtimeChannelService()`. A host that lists its routes gets
  one more GET route.
- Web: `AgentsConversationClient.getAccountRealtimeMessages?()` (HTTP binding and polling wrapper);
  `@mgamadeus/ddd-agents/ui`: `createAccountRealtimePoll()` (a read at once, a poll every
  `ACCOUNT_REALTIME_POLL_INTERVAL_MS` while no transport is bound, the arrival hook `onMessage` once per message,
  `acceptArrivedMessage()` for a transport that carries the message, `readAfterPing()` with one re-read after
  `ACCOUNT_REALTIME_PING_REREAD_DELAY_MS`), `AccountRealtimeRead`; wire type `WireAccountRealtimeMessagesResponse`.
- Tests: provider absent, registered, unavailable, failing, several (one asked, installation warning); the account read
  (the account's messages only, not a conversation's or another account's, expiry, target client, credential without
  a conversation, 403 without an account); web: the account poll, the arrival hook, the ping re-read, the HTTP read.

## 0.5.6

**Recurring vs one-time in `getTaskSchedules`.** Requires `mgamadeus/ddd` ^3.46.3; npm `@mgamadeus/ddd-agents` 0.5.6
in lockstep, no web change.

- `getTaskSchedules` (`agent.tasks`) tells the model the filter idiom in its description, its summary, an example and
  the `Agent.Tasks` skill file: `oneTimeAt eq null` = recurring tasks, `oneTimeAt ne null` = one-time tasks (there is
  no kind or type property).
- Floor `mgamadeus/ddd` ^3.46.3: `oneTimeAt eq 'NULL'` was refused as not a date-time under the model-facing time zone
  (the zone conversion of MOMENT literals); 3.46.3 leaves an `eq` / `ne` null comparison alone.
- Test: the null comparisons on `oneTimeAt` (quoted and unquoted, `eq` and `ne`, in a group) pass validation and the
  zone conversion against the filter definitions of `TaskSchedulesGetRequestDto`.

## 0.5.5

**The model's reasoning carry-over per wire API.** Requires `mgamadeus/ddd-ai` ^3.8.0; npm `@mgamadeus/ddd-agents`
0.5.5 in lockstep, no web change.

- `AgentWireConfiguration::resolveFor()` reads the catalog's carry-over (`AIModel::getAgenticPreviousReasoningCarryOver()`)
  for the wire the run resolved — the run settings' row, else the catalog's wire after any fallback — so a value under
  `agenticUseCase.previousReasoningByWireApi.<wire API>` applies to the mode and to the numbers of the cut on that wire,
  and a run that falls back to another wire gets that wire's value (before: always the model-wide value).

## 0.5.4

**Fix: a client tool request no longer times out behind a transport that only pings.** npm `@mgamadeus/ddd-agents`
0.5.4 in lockstep.

- `AgentRealtimeChannelService::sendMessage()` writes the shared-cache mailbox first and rings the transport
  (`publishMessageToTransport()`) after it; `clearMessage()` clears the mailbox before it tells the transport
  (`clearMessageOnTransport()`). Before, a transport that only pings woke the client before the write: its run-state
  read found an empty mailbox and the request waited for the next regular read, past its time limit. A host override
  that reordered the two calls can be removed.
- npm `@mgamadeus/ddd-agents/ui`: `readRunStateAfterClientToolRequestPing(conversationId, readRunState, uiClient,
  rereadDelayMs?)` for a transport that only pings — reads the run state and, when that read delivered no client tool
  request, reads once more after `CLIENT_TOOL_REQUEST_PING_REREAD_DELAY_MS` (400 ms). `AgentUIClient` counts the
  requests delivered to it (`countAcceptedClientToolRequests()`).

## 0.5.3

**The payer of the schedule budget pot at run time** (`AIConversationSchedulesService`), the counterpart of 0.5.2's
tool hook. npm `@mgamadeus/ddd-agents` 0.5.3 in lockstep; no web change.

- New protected `findBudgetPayerOfSchedule(AIConversationSchedule $schedule): ?Account` — the account whose pot a
  stored schedule spends. Default: the schedule's account (unchanged behaviour); null = no account, no pot read.
- Read at the pot check of a firing run (`spawnRunConversationForClaimedSchedule()`) and for the budget and display
  policy of the monthly cost estimate (new protected `applyBudgetOfPayerToMonthlyCostEstimate()`). The run still runs
  as the schedule's account; only the pot moves.
- A host that overrides `AgentTaskSchedulesMCPPackage::findBudgetPayerOfCall()` overrides this one with the same rule
  (the schedule's space through `findAgentSpaceOfSchedule()`, read only when the rule needs it), so the tools and the
  fire step read the same pot. The spend still counts by the run conversations' account; pool it into the payer's pot
  with `ScheduleBudgetPotsService::findAccountIdsPoolingBudgetWithAccount()`.

## 0.5.2

**A host hook for the payer of the schedule budget pot in the task tools** (`agent.tasks`,
`AgentTaskSchedulesMCPPackage`). npm `@mgamadeus/ddd-agents` 0.5.2 in lockstep; no web change.

- New protected `findBudgetPayerOfCall(?AgentSpace $agentSpace, Account $actingAccount, AgentToolCallProvenance
  $callProvenance): Account` — the account whose schedule budget pot the tools read. Default: the acting account
  (unchanged behaviour). A host whose payer is another account (e.g. the owner of the space when an account outside the
  owner's account family works in it) overrides this one method.
- Every pot read of the tools goes through it: the start-time check of `startBackgroundTask` (refused on a used-up pot)
  and the budget line of `startBackgroundTask`, `scheduleOneTimeTask`, `createRecurringTaskSchedule` and
  `getTaskSchedules`.
- New protected `composeScheduleBudgetPotNoteOfCall($aIConversationSchedulesService, ?AgentSpace, Account
  $actingAccount, AgentToolCallProvenance)`: the budget line with the space and the call; the tools call it. It hands
  the payer to `composeScheduleBudgetPotNote()`, whose signature is unchanged, so an override of it keeps working; its
  account argument (renamed `$budgetPayerAccount`) is now the payer.
- Not changed: the run-time pot check of a scheduled run reads the pot of the account the schedule is stored for (the
  signed-in creator), and the spend counts by the run conversations' account. A host that moves the payer in the tools
  moves it at run time through `ScheduleBudgetPotsService` (e.g. `findAccountIdsPoolingBudgetWithAccount()`).

## 0.5.1

**The default split view works while the canvas covers the chat** (a split narrower than `coversBelowWidth`), so a host
no longer needs its own `SplitView` for it. npm `@mgamadeus/ddd-agents` 0.5.1 in lockstep; no PHP change.

- **Named toggle:** the divider toggle carries a translated name (`Close canvas` / `Re-open canvas`, keys already in
  `i18n-keys.json`) and an icon (`closeCanvas` / `maximize`). While the canvas covers the chat it floats over the
  canvas's top end (`agents-split-view__toggle--floating`) instead of disappearing. Side by side it stays the strip on
  the divider.
- **Covered chat is inert:** the covered main pane gets `inert` and `aria-hidden`, so Tab no longer reaches it. The
  focus moves into the canvas when it covers the chat, and back to the element last focused in the chat when the
  canvas closes or the split widens.
- **Full width:** the covering pane takes the full width of the split (`inset: 0`, `box-sizing: border-box`, no
  divider border, no horizontal overflow), sits in its own stacking context (`isolation: isolate`, z-index 20) with an
  opaque background, and the split clips while covered.
- The side-by-side layout is unchanged.

## 0.5.0

Agent.UI without tables, screen pictures, the realtime port, and host adaptability. A minor with removals. Requires
`mgamadeus/ddd` ^3.46.1 and `mgamadeus/ddd-ai` ^3.7.0; npm `@mgamadeus/ddd-agents` 0.5.0 in lockstep.

**Removed (read before updating):**

- **The Agent.UI tables.** Client tool requests, their answers and the client presence live in the shared cache for
  the seconds they matter; nothing is persisted. Removed: the entities `AgentClientToolRequests`,
  `AgentClientAttachment(s)`, `AgentClientToolsPurgeResult`, the repositories `DBAgentClientToolRequest(s)`,
  `DBAgentClientAttachment(s)` with their models, `AgentClientToolRowRights`, `AgentClientAttachmentsService`, the
  namespace `DDD\Domain\AI\Repo\DB\ClientTools\` from the owned namespaces, and the command
  `app:agent:purge-client-tool-requests` (alias `app:ai-agent:client-tools:purge`) with its cron line.
  `AgentClientToolRequest` is a ValueObject now (no repository).
- `AgentClientToolRequestsService`: `blankAnswerText()` and `purge()` are gone; `findDeliveryForClient()` takes the
  account id (`$conversationId, $accountId, $clientId`); `findRequest()` reads the shared cache.

**Host steps:**

1. Give the agent a shared cache (`config/app/AI/agentRealtimeChannel.php` `sharedCacheGroup`; null tries `redis`,
   then Core's default group). APCu alone is no shared cache: the UI tools then answer "no client" and
   `app:agent:check-installation` warns (`realtimeChannel`).
2. Remove the cron line of `app:agent:purge-client-tool-requests` and any screen or fixture that names it.
3. Drop the tables `AgentClientToolRequests` and `AgentClientAttachments` (with the host's table prefix or
   `tableNames`) when convenient; the package no longer reads them. Regenerate the Doctrine models.
4. Optional push transport: a same-path subclass of `AgentRealtimeChannelService` overriding
   `publishMessageToTransport()`, `clearMessageOnTransport()`, `issueListenerCredential()`,
   `askTransportWhetherClientIsListening()`. An existing override of
   `AIConversationRealtimeSignalService::publishClientToolRequestSignal()` keeps working (deprecated, still rung).
5. npm: update `@mgamadeus/ddd-agents` to 0.5.0; the answer now carries `uiStateJson` (and `pictureBase64`).

**Changed defaults:**

- `openScreen` opens at most one screen per user message (`AI.agentUI.maxOpenScreenPerUserTurn`, default 1; counted
  over the stored calls and a shared-cache counter); a further call answers `OPEN_SCREEN_CAP`.
- The window tool `setAgentWindowMode` (package `agent.ui.window`, request type `SET_WINDOW_MODE`) is off unless
  `AI.agentUI.windowModeRequests` is true; a switched-off or unknown request type answers `NOT_ENABLED`.

**New:**

- **The realtime port** `AgentRealtimeChannelService`: typed messages (tagged `AgentRealtimeMessageTypeProvider`) to an
  account's or a conversation's clients — `sendMessage()`, `clearMessage()` (same type and key replaces),
  `findListenerCredential()`, `isClientListening()` — with a mailbox in the shared cache that the run-state read
  delivers (`realtimeMessages`, `realtimeListenerCredential`), so a host without a transport works as is. Client
  presence from what the clients already send (`AgentClientPresenceService`). Request types are open (tagged
  `AgentClientToolRequestTypeProvider`).
- **Screen pictures:** `getCurrentScreen(format: picture, pictureSize: small|medium|large, renderMode:
  colour|greyscale|machine)`; the client's picture is checked as untrusted bytes (`RasterImageDecoder`, size and type
  caps) and reaches the model as an image part (`MCPToolResponseImageProvider`), with the fixed list of what a picture
  cannot show (`AgentUIMCPPackage::PICTURE_LIMITATIONS`). The answer also carries the UI state after the request.
- **npm `/ui`:** `createDomScreenTargetSource()` (`data-agent-anchor` marks, optional `groupKey`),
  `createDomScreenPictureCapturer()` (three presets with pixel and byte budgets, three render modes, retries from the
  source size, passwords as dots, `data-agent-secret` / `data-agent-skip`, scroll containers expanded),
  `createDomScreenPathGuide()` (Esc or a click cancels, skipped under reduced motion, on the target or without a path
  element, never delays the answer; `createGuideCounter()` guides a target twice, localStorage in try/catch),
  `createAgentWindowAdapter()` (steps aside before opening, marking and a picture), `acceptArrivedRealtimeMessage()`
  for a host transport, `runClientToolRequestForDevelopment()`; the runner takes `SET_WINDOW_MODE`, pictures and
  `requestHandlers` for further request types; the HTTP client hands other realtime message types to
  `onRealtimeMessage` and the credential to `onRealtimeListenerCredential`.
- **Tool overlays** (`config/app/AI/toolOverlays.php`): a parameter set to `false` is hidden — gone from the schema,
  a sent value ignored; for the space argument the conversation's space applies (also for the rights gates).
  `examples` replaces the `@example` lines the model sees.
- **Installation check:** a feature's table is required only while its feature is on or its skill is bound (tagged
  `AgentFeatureTableConditionProvider`; organ packages declare theirs); the database error message is redacted (the
  driver's text is not shown); the renames state file is found by `AI.installationCheck.renamesStateFile` or in the
  parent folders up to the repository root.
- **Tool picture store:** the object store holds the raw bytes with their content type (older base64 objects are
  still read), any Core object store driver serves (`BasicObjectStorage`), and the eval purge erases the pictures of
  the trees it deletes (`toolPicturesErased`).
- **Schedules:** the hard delete of the archive policy runs without entity rights once the scope rule allowed it
  (`hardDeleteScheduleWithoutEntityRights()`, protected), like the status changes; the note of a one-time task whose
  result already exists is a protected hook, `composeScheduleAlreadyProducedNote()`.

## 0.4.2

**Bug fix: a schedule stored without a zone no longer changes when it fires on an unrelated edit.** In 0.4.0 and 0.4.1
`updateTaskSchedule` gave a schedule stored without a zone (an older row, on UTC) the zone of its space on EVERY edit —
a title, a task text, a report channel — and the edit then re-armed `nextRunAt`: the old UTC cron digits were read as
local digits and the schedule moved by the zone's offset.

- **Fixed:** the zone is stored only together with a new cron (the model writes the new cron in local digits). A new
  one-time moment (`runAtLocalTime`) of such a schedule is read in the zone of its space without storing it. Any other
  edit leaves the zone and the next firing untouched. The timing edits are one protected method,
  `applyTimingEditsToSchedule()`; the hooks see the update request: `applyTimezoneOnCronEditToScheduleWithoutZone()`
  (by default `applyTimezoneForNewScheduleToScheduleWithoutZone()`, which a host override keeps serving, now for cron
  edits only), `findTimezoneIdentifierForMomentEdit()` and `findTimezoneOfScopeForScheduleWithoutZone()`.
- **Host check:** a zoneless schedule edited with 0.4.0 or 0.4.1 (title, task, channel, done criteria) may carry the
  zone of its space and fire at the local reading of its old UTC digits; compare `timezone` and `schedule` of schedules
  updated since the 0.4.0 deployment.

**Consistency: a schedule the lists show is found by its id.** The task lists read the scope without entity rights (a
space the acting account may use, or the account's own rows), but pausing, resuming, updating, deleting a schedule or
reading its run report looked it up under the entity read rights: a sub-account saw a schedule in `getTaskSchedules`
and got "No such task schedule" for it. The lookup now reads by id without the entity rights and the scope rule of the
lists decides (`findScheduleByIdForScopeCheck()`, `isScheduleInScopeOfAccount()`, both protected). A hard delete still
runs under the delete rights of the repository.

## 0.4.1

**Security fix for 0.4.0 adopters: composed rights no longer open a fail-closed host.** In 0.4.0 a host that answers
rights with its own rights object (it overrides `findAccountRightsOfConversation()` / `findAccountRightsOfCurrentAccount()`
of `AIConversationEntitlementsService`) and ships no `config/app/AI/accountRights.php` of its own got, for every package
right its object did not hold, the grant of the PACKAGE's default mapping: `scheduleAgentTasks`, `useAgentMemory`,
`useWeb`, `useUI` and `useDrive` for every account, the operator rights (`operatePlatform`, `manageTexts`, `useSandbox`,
`useBrowser`) for superadmins — without any change on the host's side.

- **Fixed:** the package composes a host's rights object only with a mapping the host ships (its own
  `config/app/AI/accountRights.php`, in an application config root;
  `AIConversationEntitlementsService::isAccountRightsMappingShippedByTheApplication()`). Without one the host object is
  checked as it is: a package right it does not hold is not held, as before 0.4.0. Hosts on the package's role-mapped
  rights (no own rights object) keep the default mapping unchanged.
- **New check** `accountRightsMapping` of `app:agent:check-installation` (WARNING): the host answers with its own
  rights object and ships no mapping — it names the package rights held by nobody therefore. `rightsHeldByNobody` stays
  silent in that case (the default mapping it would read grants nothing then).
- **Host steps:** a host with its own rights object that relied on 0.4.0 granting package rights through the package's
  default mapping copies `config/app/AI/accountRights.php` into its own config and keeps the rights it means to grant,
  or holds them in its rights object. Check the access 0.4.0 gave meanwhile (schedules created, memories written, UI
  and drive tool calls of accounts that should not have had them).
- The comment of the package's `config/app/AI/accountRights.php` said a host with its own rights model does not read
  the file; it now states the rule above.

## 0.4.0

Host adaptability: a host adapts the package through config and small overrides, never by copying package code or
changing tables. Requires `mgamadeus/ddd` ^3.44.3.

**Changed defaults (read before updating):**

- **Rights are composed.** A host that answers rights with its own `AgentAccountRightsInterface` object no longer
  loses every package right it does not know: per right, the host object's "held" counts, else the mapping
  `AI.accountRights` decides (roles, `'*'`, or the new delegation `['right' => '<host right>']`). Before, every right
  the host object did not hold was missing. A host object that implements the new
  `AgentAccountRightsAnsweringInterface` decides the names it answers alone (also "not held").
- **Task tools gated per tool.** `AgentTaskSchedulesMCPPackage` carries no class-wide right any more. The tools that
  create or change a schedule — `startBackgroundTask` (spends budget at once), `scheduleOneTimeTask`,
  `createRecurringTaskSchedule`, `updateTaskSchedule`, `pauseTaskSchedule`, `resumeTaskSchedule`,
  `deleteTaskSchedule` — require `scheduleAgentTasks`; `getTaskSchedules`, `getTaskRuns`, `getTaskRunReport` require
  none. The skill file `Agent/Tasks.md` names no right: an account without `scheduleAgentTasks` now gets the skill and
  its reads.
- **Task reads of a space.** An account that may use a space reads that space's schedules and runs, also those that
  run as another account (the reads run without entity read rights, bounded by the scope filter).
- **Memory.** `AI.agentMemory.enabled` means memory on; every memory read and write goes through
  `AgentMemoryStoreService`.

**New:**

- **Composed rights** (`AgentComposedAccountRights`, `AIConversationEntitlementsService::findComposedAccountRightsOfConversation()`,
  `findComposedAccountRightsOfCurrentAccount()`) at every check (tool offer and executor refusal, conversation rights,
  client tool rows). **Declared rights:** `AgentDeclaredAccountRightsService::getDeclaredAccountRightNames()` lists
  every right the installed packages declare (their `*AccountRights::RIGHTS` lists and the rights on their packages
  and tools) — for a host guard test "every package right is answered or mapped".
- **Tool overlays by name** (`config/app/AI/toolOverlays.php`, `AI.toolOverlays`; `MCPToolOverlays`): per tool name
  `accountRights` (replaces the attributes, `[]` = none), `description`, `summary`, `parameters` (parameter
  descriptions), `ownerFacingSubject`. Read where the schema, the entitlement, the mandate summary and the run report
  are built; the documentation caches follow the overlay's fingerprint. Unknown keys and unknown tool names are reported
  by `app:agent:check-installation`.
- **The space argument by the host's name** (`config/app/AI/agentSpaceToolArgument.php`, `AgentSpaceToolArgument`):
  `name` and `description` of `agentSpaceId` on the wire. Schemas carry the name, the resolver reads it first,
  `findAgentSpaceOfToolCall()` receives the whole tool arguments (`AgentToolCallProvenance::$toolArguments`).
- **Task tools:** the task list widget from config (`config/app/AI/agentTasks.php`, `taskListWidgetType`; else
  `TASK_LIST_WIDGET_TYPE`), its field the host's self-hydration key field (`WidgetBlockFieldNames::getWidgetSelfHydrationKeyFieldName()`,
  `AgentSpace::getWidgetSelfHydrationKey()`) instead of a fixed `agentSpaceId`; on a phone line a note to read at most
  three tasks aloud (`composeTaskListPhoneNote()`); `updateTaskSchedule` of a schedule stored without a zone stores the
  zone `AgentSpacesService::findTimezoneForNewSchedule()` answers (UTC only when null); `findScheduleAlreadyProducedByCall()`
  (protected, default null) lets a host answer a retried `scheduleOneTimeTask` with the schedule it already produced;
  protected reads of a scope (`isScopeReadWithoutEntityRights()`, `findSchedulesOfScope()`, `findRunConversationsOfScope()`,
  their counts). The payer of scheduled runs is decided only in `ScheduleBudgetPotsService` (documented; the class
  docblock said otherwise). Texts: `updateTaskSchedule` never rewrites a task the owner did not mention; a moved
  moment asks the model again to verify it against the request.
- **Memory is a host port:** `AgentMemoryStoreService` answers every memory read and write, plus
  `getEmbeddingRepairTargets()` and `getColumnsNotPurgedByEvalPurge()` (new); the evaluation purge and the embedding
  repair ask it. A host with memories in its own rows needs no package table (README, "Memory: the store is the host port").
- **Console commands inherit their names.** `AgentConsoleCommand` gives a subclass without its own `#[AsCommand]` the
  name, aliases and description of its nearest attributed ancestor (with Core 3.44.3 a host subclass replaces the
  package command under all its names).
- **`subSkillOf`** in skill frontmatter: a skill names the root skill(s) it is a sub-skill of; the root lists it
  without editing the root file. Linted (`AISkillFilesLintService::findSubSkillOfProblems()`).
- **Evaluation:** a case whose skill the host does not register is skipped (`SKIP <case> skill not registered (<skill>)`)
  instead of failing.
- **`app:agent:check-installation`** — see below.
- **Renames as data:** `renames.json` at the package root lists the renames of 0.3.0 (skill names, `AISkill`
  constants, the two MCP namespaces, package ids, the `app:ai-*` console names; the recorded chat harness name stays)
  for Core's `vendor/bin/ddd-renames`. 0.4.0 renames nothing.

**`app:agent:check-installation`** (read-only; `--format=json` prints `{ok, blocking, warnings, findings: [{checkName,
severity, subject, message, hint}]}`; exit 1 on a BLOCKING finding, 2 on an unknown format, else 0). Checks:
`skillBindings` (a binding names a missing class: BLOCKING), `unboundPackageSkills`, `rightsHeldByNobody` (a declared
package right the mapping gives no account), `skillRights` (a bound package's class-wide right its effective skill file
does not name), `toolOverlays` (unknown keys and tool names), `missingTables` (BLOCKING; the memory table only while
the package store is on; one WARNING when the database does not answer), `renamedConfigKeys` (old keys of
`renames.json` still set), `consoleCommands` (package command names the host does not resolve), `skillLint` (the
naming and file lint; BLOCKING for an application skill file that fails it), `pendingRenames` (renames newer than
`.ddd-renames.json`; points at `vendor/bin/ddd-renames`), and the feature checks `toolImageStore` (picture store
without its object store) and `documentTools` (document tools without their binaries on PATH). A package adds a check
by implementing `AgentInstallationCheckInterface` (service tag `ai.agent_installation_check`). Accepted findings and
skipped checks: `config/app/AI/installationCheck.php`. A finding of an unreachable database carries the driver's
message (it may name the database user and host).

**What a host does:**

1. Composer: `mgamadeus/ddd-agents` ^0.4.0 (`mgamadeus/ddd` ^3.44.3; ^3.45.0 for `vendor/bin/ddd-renames`).
2. Run `vendor/bin/ddd-renames` (dry run), then `--apply`, and commit `.ddd-renames.json` — a host still on 0.2.x names
   gets the 0.3.0 renames applied.
3. Run `php bin/console app:agent:check-installation` and fix every blocking finding.
4. Rights: delete wrappers that re-answered package rights in your own rights object — the mapping answers them now.
   To withhold a package right, leave it out of your `config/app/AI/accountRights.php`, map it to a role, delegate it
   (`['right' => '<your right>']`) or implement `AgentAccountRightsAnsweringInterface`.
5. Task tools: an account without `scheduleAgentTasks` now reads tasks. To gate the reads too, set
   `'getTaskSchedules' => ['accountRights' => ['scheduleAgentTasks']]` (and the two other reads) in
   `config/app/AI/toolOverlays.php`. A host subclass that redeclared `MCPRequiresAccountRights` on the class may drop
   it; one that chooses the task widget by subclass constant may move it to `agentTasks.php`.
6. A host that renamed or redescribed package tools by subclass may move that to `toolOverlays.php`; a host whose space
   is called otherwise on the wire sets `agentSpaceToolArgument.php`.
7. Memory: hosts on the package table need nothing; a host with its own memory rows replaces the store
   (`AgentMemoryStoreService`, same path) and switches `AI.agentMemory.enabled` on.

## 0.3.14

Drive files open in the canvas. Web package only; no PHP change.

**Added (web):**

- **`registerCanvasKind({ canvasId, behaviour, body, openedByWidgets?, featureFlag? })`** (root entry, with
  `unregisterCanvasKind` and the type `CanvasKind`): a further package brings a whole canvas — behaviour, body, opener
  widgets, gate — in one call; the app declares nothing for it. `canvasBehaviourOf`, `isCanvasId`,
  `getDeclaredCanvasIds`, the stored pointer and the restore after a reload read registered kinds like the app's
  canvases. An id of the package's own canvases is refused; the app's `furtherCanvasBehaviours` entry for an id wins
  over a kind's behaviour. `AgentsEnvironment.furtherCanvasBehaviours` + `registerCanvasBodies` work unchanged.
- **`registerDriveFileCanvasOpener(store, opener)`** (root entry; `/widgets`: `readDriveFileCanvasOpener`,
  `unregisterDriveFileCanvasOpener`, `driveFileCanvasTargetOf`): the opener of a drive store says which canvas shows
  one of its files or folders. A row of the `DriveFiles` widget with a canvas opens it (anchored on the block's
  message, origin `widgetClick`) and marks its button while that canvas is open; a row without one, a host without a
  canvas surface and a store without an opener keep open-in-a-tab and download.
- **Reference instance ids** (`/renderer`): `canvasInstanceIdForReference(canvasId, reference)`,
  `referenceOfCanvasInstanceId(instanceId)`, `isCanvasReference(value)` — a viewer per object of a store
  (`driveFile:reference:drive/812`); only a store reference passes (no path with `..`, no URL, no markup).
  `isPackageCanvasId`, `canvasKindOpenerWidgetNamesOf`.
- **Default icons:** `visibility` (the open-in-the-canvas button of a `DriveFiles` row) and `details` draw a glyph
  (`◎`, `⋯`) instead of the fallback dot.
- **`CanvasLauncherWidget`: `leading`** (optional node): the caller's own drawing in the leading badge in place of the
  `icon` glyph, for a subject without a package icon name (the folder of ddd-clouddrive's `DriveFolder` block).

## 0.3.13

The files release: documents of a drive reach the model as text by default, page images only when asked for.

**Added:**

- **`readDriveDocument`** (package `agent.drive`): the text of a drive document page by page — PDF (poppler
  `pdftotext`; a PDF without a text layer by `tesseract`, at most 20 pages), Word, Excel (one page per sheet, rows with
  their row number, cells tab-separated in their columns), PowerPoint (one page per slide, in the presentation's
  order), OpenDocument text, spreadsheet and presentation, plain text. One read returns as many pages as fit into
  `maxCharactersPerRead` and names the next page (`fromPage`); the text is one untrusted passage
  (`MCPToolReturnsUntrustedContent`); parallel-safe.
- **`viewDriveDocumentPages`**: PDF pages as PNG (`pdftoppm`), at most `pageImages.maxPerCall` per call (default 4,
  cap 12); the images go through the tool picture store of 0.3.12 like every tool picture.
- **`AgentDriveFileContentReader`** (`DDD\Domain\AI\Services\Drives`): implemented by a drive store whose files the
  agent may read. The store reads the released version's bytes through its own backend or service layer under the
  call's rights — never a presigned or client URL — and refuses what the caller may not read. A store without it keeps
  its files unread; the tools say so. `AgentDriveFileContent` carries the bytes (never serialized).
- **`AgentDocumentTextExtractionService`** (`DDD\Domain\AI\Services\Documents`, `AgentDocumentText`,
  `AgentDocumentPagesRead`): the kind comes from the bytes, never from the name or a claimed type; poppler and
  tesseract run as Core's `IsolatedProcess`; Office and OpenDocument files are checked by `ArchiveInspector` and their
  XML parsed by `SafeXml` (macros are never read); legacy `.doc`/`.xls`/`.ppt`, other ZIPs and binary files answer
  with a reason. The text is cached by the document's sha256 (`cacheGroup`, `cacheTtlSeconds`).
- **Config `AI.documents`** (`config/app/AI/documents.php`, `AgentDocumentSettings`): `enabled`, `maxDocumentBytes`
  (25 MB), `maxExtractedPages` (500), `maxCharactersPerRead` (40000), `ocr`, `cacheGroup` (null = Core's default),
  `cacheTtlSeconds` (86400), `pageImages` (`enabled`, `maxPerCall`, `resolutionDpi` 110).

**Host steps:**

1. `composer update mgamadeus/ddd-agents mgamadeus/ddd-clouddrive -W` (clouddrive 0.3.3 implements the reader; it
   conflicts with older agents).
2. Install `poppler-utils` (pdftotext, pdftoppm, pdfinfo) and, for scanned PDFs, `tesseract-ocr` with the needed
   languages in the image that runs the agent workers. Without poppler a PDF answers "the document reader is not
   available on this host"; Office files need no binary.
3. Optional: `config/app/AI/documents.php` with `'cacheGroup' => 'redis'` so every worker reuses an extraction.
4. Restart the agent workers.

## 0.3.12

The image release. It was planned as 0.3.10; 0.3.10 went to the evaluation scope fix and 0.3.11 to the `DriveFiles`
schema fix. Files (PDF, Office: text extraction, an artifact, page images on demand) follow in a later version.

**Added:**

- **The tool picture store** (`AgentToolCallImageStoreService`, settings `AI.toolCallImageStore`,
  `config/app/AI/toolCallImageStore.php`, `AgentToolCallImageStoreSettings`) replaces the spool of 0.3.7. Conversation
  rows hold references only. Three optional tiers, all configured in one place:
  - L1 `processCache`: APCu by default, 64 MB written per 600 s window.
  - L2 `sharedCache`: a shared group of Core's Cache API (Redis, Valkey). One batch read per model call, writes in one
    pipeline, TTL 1800 s, extended on a read.
  - L3 `objectStore`: a Core object store `agentToolImages`, key `agent-tool-images/<agent space id>/<sha256>`. Read in
    parallel; the lifecycle is the host's.
  - A read goes L1 → one L2 batch → L3 in parallel, then fills the faster tiers again; a resume reads only the
    pictures still in context.
  - A picture is durable (`ToolCallImageReference::$isDurable`) once L3 acknowledged it. A failed L3 write is logged
    and the picture stays in the caches.
  - L1 + L2 without an object store is the 0.3.7 spool; with nothing reachable the picture stays inline.
  - A process-local L2 and a missing L3 are reported once per process. Nothing throws.
- **Wire profile**: a captured picture is normalized once: long edge 2048, at most 3.75 MP, WebP at quality 85 (or
  JPEG), through Core's pinned `RasterImageDecoder`. The sha256 is taken over the wire form. The full check runs at
  capture; a read checks the sha256 and the header only.
- **Retention**: at a turn change the picture results of earlier turns beyond the newest four leave the context. Each
  picture becomes a placeholder line with its image id; the current turn keeps all its pictures (at most 20 per call).
  The call that moves the cut marks the prompt cache right before the first retired result, on the Messages and the
  Responses API.
- **Re-view tool** `viewEarlierToolImage` (package `agent.images`, `AgentImagesMCPPackage`, skill `Agent.Images`,
  `AISkill::AGENT_IMAGES`): attaches a retired picture again from the store, with the same reference and the trust of
  the call that produced it.
- **Measurement**: request snapshots record the pictures sent and the store's L1/L2/L3 hits, misses and read time
  (`RequestSnapshot::recordToolCallImages()`). `app:agent:cache-diff` prints the wire build p50/p95 with and without
  pictures.
- `MCPToolResponse::addImageContent()` takes `$isDurable`; `ToolResultImage::decodeMcpImageContentPart()` reads it.

**Changed:**

- Requires `mgamadeus/ddd` `^3.44.0`, for `Cache::getMultiple()` / `setMultiple()` / `extendTtlOfKeys()` and
  `ParallelReadableObjectStorage`.
- Removed `AgentToolCallImageSpoolService` and `config/app/AI/toolCallImageSpool.php`. A host's own
  `AI.toolCallImageSpool` is still read (`cacheGroup` → `sharedCache.cacheGroup`, `cacheTtlSeconds` →
  `sharedCache.ttlSeconds`, `objectStorage`, `objectKeyPrefix`) and reported once per process.

**Host steps:**

- Shared cache: set `sharedCache.cacheGroup` to a shared group (`'redis'`). `maxmemory-policy`: a shared instance that also
  holds keys without a TTL → `volatile-lru`/`volatile-ttl`; a dedicated cache instance → `allkeys-lru`; never
  `noeviction` for L2.
- Durable pictures:
  - configure the object store `agentToolImages` (`OBJECT_STORAGE_AGENTTOOLIMAGES_*`, `async-aws/s3`);
  - give its key prefix an expiry rule in the bucket;
  - or set `objectStore.enabled` false.
- A host with its own `config/app/AI/skillPackages.php` adds `AISkill::AGENT_IMAGES => [AgentImagesMCPPackage::class]`.
- A host with its own `toolCallImageSpool.php` moves it to `toolCallImageStore.php`.
- Setup and two examples: `ddd-module-agents-context-specialist` › references/tool-picture-store.md.

## 0.3.11

**Fixed:**

- **The shipped ComposedView node schema lacked the widget `DriveFiles`.** `web/src/renderer/widget-tree/composed-node-schema.json`
  (Composer package and npm `dist/files/renderer/widget-tree/`) is regenerated from `ComposedViewNodeSchemaParts::buildModuleSchemaJson()`,
  which has listed `DriveFiles` since 0.1.26; the parity fixture `composed-view-parity.json` (`stubSchema`, read by
  hosts' parity tests) carries it too. `ComposedViewNodeSchemaExportCommandTest` is green again.
- New checks: `ComposedViewParityFixtureSchemaTest` (PHP: the shipped schema equals the export; the fixture carries
  every widget, embeddable widget and data source of the module) and `_composed-view-parity-fixture.spec.ts` (web CI:
  the fixture carries every widget, embeddable widget and data source of the shipped schema).

**Host steps:** none (a host's own parity expectations regenerated against the package fixture now include `DriveFiles`).

## 0.3.10

**Fixed:**

- **Evaluation runs with `--accountId` skipped the host's scope hook.** `AgentEvalRunHooksService::resolveEvalScopeWithFallbackAccount()`
  now asks `resolveEvalScope()` first, as every run without the option does, so a host's own scope keys in a case (a
  record that carries the agent space) decide also under `--accountId`. Before, such a case ran at account level and
  missed the space's drive ("no drive mounted"). The named account steps in only where the hook finds no space or a
  space without an owner (`AgentEvalScopeWithoutOwnedAgentSpaceException`, thrown by the module's default); any other
  failure of the hook fails the case.

**Host steps:**

- A host override of `resolveEvalScope()` that throws for "no space" itself throws
  `DDD\Domain\AI\Exceptions\Evals\AgentEvalScopeWithoutOwnedAgentSpaceException` there (or calls the parent), so
  `--accountId` runs such cases at account level.

## 0.3.9

**Changed:**

- **The write gate after an untrusted read is configurable and off by default.** `AI.untrustedContent.writeAfterUntrustedRead`
  takes `off` (the new package default), `ownerConsent` or `refuse`. Under `off` a WRITE or DELETE after an untrusted
  read of the turn runs as before 0.1.30: no consent is reserved, and a scheduled run or a delegated sub-task is not
  refused. `ownerConsent` and `refuse` behave as before. An unknown value reads as `off` (before: `ownerConsent`) and
  is reported once per process in the issues log (`MCPToolContentTrust::normalizeWriteAfterUntrustedReadMode()`).
- The unseen-URL refusal (`MCPToolFetchesModelChosenUrl`) has its own key `AI.untrustedContent.unseenUrlAfterUntrustedRead`:
  `refuse` (default, unchanged behaviour) or `off`.
- Unchanged: a READ or WORKSPACE tool is untrusted unless it declares trust.

**Host steps:**

- A host that wants the write gate sets `'writeAfterUntrustedRead' => 'ownerConsent'` (and the decision site
  `ownerConsent` `on`) or `'refuse'` in its own `config/app/AI/untrustedContent.php`. A host with its own copy of that
  file adds `'unseenUrlAfterUntrustedRead' => 'refuse'` only to be explicit (a missing key is `refuse`).

## 0.3.8

**Fixed:**

- **A picture left the wire at the turn change.** Root cause of the thinking drop in the first call of a new turn: the
  changed message was the tool result of the picture (a user message on the Messages API), not an owner message. The
  first call of the new turn runs in a new process; the picture had no transient carry there, and the spool wrote it
  into Core's default cache group, APCu, which no other process reads. The result then carried the "no longer on the
  wire" marker, and the provider dropped the thinking of the steps after it (`prefix_binding_mismatch`). With a shared
  spool cache the result is byte-identical across the turn change on both wire APIs (new request-prefix test).
- `app:agent:cache-diff` names that change `pictureLeftWire` (a tool result that sent pictures on the previous call
  sends fewer) and any other changed tool result `toolResultRewrite`. Before, a changed tool result on the Messages API
  was counted as `ownerMessageRewrite`.

**Added:**

- `AI.toolCallImageSpool` `cacheGroup`: the cache group of the spool (`Cache::instance($cacheGroup)`), null = Core's
  default group. When the spool writes into a process-local cache (APCu), it reports this once per process in the
  issues log (warning).

**Host steps:**

- Without the object store, set `'cacheGroup' => 'redis'` (or another group all workers share) in an own
  `config/app/AI/toolCallImageSpool.php`, or configure `OBJECT_STORAGE_AGENTTOOLIMAGES_*`. No table, no DDL.

## 0.3.7

**Added:**

- **Durable tool pictures.** A picture a tool returns without a store of its own (a browser viewport, a workspace
  image) is written to the package's spool when the call completes (`AgentToolCallImageSpoolService`), and its
  reference names it (`ToolCallImageReference::SOURCE_STORE_SPOOL`, id `<conversation id>/<sha256>`). Every later model
  call re-reads the same base64 text (`MCPToolExecutorService::resolveToolCallImage()`), so the frozen tool result is
  byte-identical across worker invocations and turns. Before, such a picture left at the end of its worker invocation:
  the next invocation sent the "no longer on the wire" marker in its place, the prompt cache was written again from that
  result on, and on the Messages API the thinking after it was dropped (one drop per picture that left). A picture now
  leaves only on purpose: its result is stubbed or cleared, the picture cap pushes it off, or a compaction removes it.
- Where the bytes go: `config/app/AI/toolCallImageSpool.php` (`AI.toolCallImageSpool`). The Core object store
  `agentToolImages` when it is configured (`OBJECT_STORAGE_AGENTTOOLIMAGES_*`, key prefix `agent-tool-images/`), else
  the application cache for 24 h (at most 2 MB per picture). Every read checks the bytes again: the hash against the
  reference, the type from the magic bytes against the allow-list.
- It degrades without errors: a failed or impossible write leaves the picture inline (the behaviour before), a failed
  read is a dropped picture, `enabled => false` switches the spool off. A per-process cache (APCu under the CLI) is not
  shared by the workers, so there the picture leaves as before.
- Cost: pictures ride on more calls (while their result is in full and the cap allows them); on a cached prefix they
  are read from the cache.

**Host steps:**

- None required. For the effect, the workers need a shared cache (Redis) or the object store: configure
  `OBJECT_STORAGE_AGENTTOOLIMAGES_*` (or name another store in an own `toolCallImageSpool.php`) and give the key prefix a
  lifecycle rule (e.g. 30 days). No table, no DDL.

## 0.3.6

**Fixed:**

- **Responses API: one fixed system marker, on the base prompt.** The markers inside the multi-part system item are part
  of the provider's cache key there; markers on separate items are not. 0.3.5 marked the system end instead of the base
  prompt on every call; the system item now carries one marker on the base prompt on every call and never one on its
  end (`ArgusAIAgentConversation::buildSystemContentPartsWithPromptCacheBreakpoints(…, $marksEnd)`). A normal call marks
  the base prompt, the newest stable message and the previous call's message; a call that moves the reasoning cut marks
  the base prompt, the entries before the earlier and the new cut and the newest stable message. Under the
  system-prompt swap the cut markers now fit as well. Cost: a change right behind the system content (a compaction
  summary, a changed variant) reads only the base prompt (about 12k tokens) instead of the whole system content. The
  first call after the update writes the system entry again. The Messages API is unchanged (`cache_control` is not part
  of the cache key there).

**Host steps:** none.

## 0.3.5

**Fixed:**

- **Responses API: the call after a cut reads the cache again.** On the explicit-breakpoint wire a breakpoint is part
  of the prefix, so the entries a cut call wrote without the base-prompt marker were never found by the next call (it
  read only the system prefix and wrote the history again). The system item now carries the same markers on every
  call: one at its end under append-only loading, the base prompt and the end under the system-prompt swap. The other
  slots of the four go to the stable message and either the previous call's message or the two cut markers; a cut call
  with one free slot marks no cut (`ArgusAIAgentConversation::addSystemMessageAndPromptCacheMarkers()`). On the
  Messages API nothing changes. Under append-only loading a Responses call no longer marks the base prompt on its own:
  after a compaction the base prompt is not read separately. The first call after the update writes the system entry
  once again.

**Host steps:** none.

## 0.3.4

**Fixed:**

- **A cut call keeps the split of the system parts.** A call that moved the reasoning cut (0.3.3) sent the system content
  as one text part instead of the parts every other call sends. The call after a cut then read only the system prefix
  from the cache and rewrote the history, and on the Messages API every kept thinking block was dropped
  (`prefix_binding_mismatch`), the cut call's own one on the next call as well. The parts now split at the same
  boundaries on every call; a cut call leaves out only the markers of the inner parts
  (`ArgusAIAgentConversation::buildSystemContentPartsWithPromptCacheBreakpoints(…, $marksInnerParts)`).
- The markers of a model call are set in one public method, `ArgusAIAgentConversation::addSystemMessageAndPromptCacheMarkers()`
  (`PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS`, `PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL`), which
  `buildModelContext()` calls. A test composes three calls around a cut on both wires and checks that the request
  bodies, without markers, repeat byte for byte up to the earlier cut and up to the cut call's last marker.

**Host steps:** none.

## 0.3.3

**New:**

- **The reasoning carry-over per model.** The model's catalog block `agenticUseCase.previousReasoning`
  (mgamadeus/ddd-ai 3.6.0, `AIModelPreviousReasoningCarryOver`) decides the carry-over and the numbers of its cut. Each
  value is resolved on its own: the conversation's run settings row, else the model's catalog value, else
  `AI.contextRetention.<key>ByAgentWireApi[<wire API>]`, else `AI.contextRetention.<key>`, else the built-in default
  (`AgentWireConfiguration::resolveFor()`). The catalog sets GPT-6 Luna and GPT-6.2 Sol to `capped` at 1,000 and
  Claude Opus 5.5 to `all`; Kimi K3.1 Pro keeps `currentTurn`.
- **Min, steps and headroom of the cut** (`AgentPreviousReasoningCut::decideFor()`): the cut fires above
  `max(cap, kept at the last cut + headroom)`; at a cut, whole steps are kept walking back from the newest one until at
  least `keptTokensAtCut` reasoning tokens and `keptStepsAtCut` steps. New run settings rows (with `SetBy` / `SetAt`),
  console options of `app:agent:chat`, eval arms and purpose `runSettings:` keys: `previousReasoningKeptTokensAtCut`,
  `previousReasoningKeptStepsAtCut`, `previousReasoningHeadroomTokensAfterCut` (`--previous-reasoning-kept-tokens-at-cut`,
  `--previous-reasoning-kept-steps-at-cut`, `--previous-reasoning-headroom-tokens-after-cut`); config keys of the same
  names in `contextRetention.php`, each with a `…ByAgentWireApi` map. Defaults keep the rule before: min 0, 2 steps,
  headroom 0. Delegation children inherit the rows.

**Fixed:**

- **A cut call reads the cache up to the earlier cut.** A call that moves the cut marks the entry before the earlier
  cut (written by the cut call before) and the entry before the new cut (read by the next cut call), on the Responses
  and the Messages API; the previous-call marker and the system markers after the base prompt and before the loaded
  skills give up their slots (`ArgusAIAgentConversation::addPromptCacheBreakpointsAtPreviousReasoningCut()`). Before,
  every cut call read only the system prefix from the cache.

**Host steps:** update `mgamadeus/ddd-ai` to 3.6.0 together with this release (required). A host catalog that sets
`previousReasoningCarryOver` on a model moves it to `'agenticUseCase' => ['previousReasoning' => ['carryOver' => …]]`
— the old key is no longer read. A host that replaces `contextRetention.php` needs nothing (missing keys take the
defaults). Optional: the new cut settings per model, per wire API or per conversation.

## 0.3.2

**New:**

- **A step floor per skill.** A skill file may declare `turnMinimumSteps: <n>`: while the skill is loaded, every owner
  turn gets at least that many steps (the highest floor of the loaded skills counts, beside a tool-declared floor;
  `AISkill::$turnMinimumSteps`, `AISkills::findHighestTurnMinimumSteps()`,
  `AIConversationTurnBudget::buildForConversation(…, $loadedSkillsTurnMinimumSteps)`). Capped by
  `PLANNED_TURN_MAX_STEPS_CEILING` (60); a raised turn carries the planned turn's default cost cap
  (`PLANNED_TURN_DEFAULT_COST_CAP_USD`) unless the run settings name one; explicit `runSettings.maxStepsPerTurn`
  wins. For skills whose work is long (build a document, render, check, hand over), so a turn no longer stops before
  the hand-over. The skill-file lint rejects a value that is no positive whole number. No skill of this package
  declares one; the default budget is unchanged.
- **`./ui`: marks beside the agent window.** `DomScreenHighlighter` takes `getOccludingRect` (the region the
  application's agent window covers) and scrolls a marked element into the band that region leaves free (the
  region's height as scroll margin, `planHighlightScroll()`); a side panel over the element, or an element taller than
  the free band, is answered as out of view. The note stays out of a window below the element. `onHighlight`
  receives every mark (`ScreenHighlightEvent`: references, elements, region, `coveredAfterScroll`) so the application
  can make its window smaller or move it. Without the new options nothing changes. `@mgamadeus/ddd-admin-ui` 0.7.1
  fills both from its shell (`highlighterOptions`).

**Host steps:** none. Optional: `turnMinimumSteps` in an own long-running skill; pass the highlighter options.

## 0.3.1

**Fixed:**

- `Agent.UI`: a run-state read that carries `uiStateJson` and the UI state note of a client whose state is stored no
  longer fail with "could not be passed by reference" (`AIConversationRunStateGetRequestDto::findUIState()`,
  `AgentClientAttachment::getUIState()`). With 0.3.0 every client that reported its UI state got an error on the read.

**New:**

- **A carry-over cap per wire API.** `AI.contextRetention.previousReasoningCapTokensByAgentWireApi` (keyed by the wire
  API: `responses`, `messages`) gives one wire API its own cap of the carry-over `capped`; a wire API without an entry
  takes `previousReasoningCapTokens`, a conversation's run settings win over both
  (`AgentWireConfiguration::resolveDefaultPreviousReasoningCapTokens($wireApi)`). The package ships no entry: every
  wire API stays at 4,000. A host that replaces `contextRetention.php` needs nothing; to give the Messages API its own
  cap it adds the key.
- **`WebPageTextSource`**, the port for a page reader of another package or the host
  (`DDD\Domain\AI\Services\WebSearch\WebPageTextSource`, a tagged service). While one is available,
  `getWebPageAsMarkdown()` / `getWebPagesAsMarkdown()` read through it after the refusals (results page, unresolvable
  host, private address) and `urlToMarkdown` counts as available without an endpoint; without one, or when it throws,
  the endpoint reads as before. `WebPageMarkdown::$fetchedVia` names how a reader read a page (null = the endpoint).
  The tool `getWebPageAsMarkdown` stays in this package.
- `RunSettings::$agentWireApi` documents `messages` among its values (the value has been accepted since 0.2.0): a host
  whose generated client types lack it regenerates them from the OpenAPI document.

**Docs:** the naming and rights rules in the agent skills (skill file names, package ids, rights constants and their
mapping, platform skills, what a host does not build), linked to the framework's rulebook
(`ddd-module-orchestrator` › package-cuts-and-names). Database tests for the client tool tables on MariaDB and
PostgreSQL.

## 0.3.0

One release for the module cut: what moved to its own package leaves, the agent's skills get their final names, and
three framework features arrive (`Agent.UI`, the `System.*` tools, rights by package). Requires `mgamadeus/ddd` ^3.41.0.

**Removed (no alias):**

- The sandbox administration (`Sandboxes/*`: entities, `AgentSandboxAdministration`, `AgentSandboxesAdminService`,
  `AgentSandboxesControllerTrait`, the audit table `AgentSandboxActionLogEntries`). Its home is `mgamadeus/ddd-agent-sandbox`.
  Kept: `MCPToolEffect::WORKSPACE`, `AgentEvalWorkspaceParticipant`, `AgentDriveStore`, `showDriveFiles`, the
  `DriveFiles` widget, and the conversation queries of an admin screen: `AIConversationsService::countRootConversationsPerAgentSpaceId()`,
  `findAgentSpaceIdsWithALiveTurn()` and `findNewestRootConversationsOfAgentSpaceId()` (returns
  `AgentSpaceRootConversations`; the former `findNewestRootConversationsOfAgentSpaceIdForSandbox()` delegates to it,
  deprecated).
- The page tools: skill `Web.PageView`, `WebPageScreenshotMCPPackage` (`getWebPageAsScreenshot`), `PageScreenshots/*`,
  `ArgusPageScreenshot`, `AIWebSearchService::capturePagePartForModel()` / `capturePageScreenshot()`, the `screenshot`
  capability of `AI.webSearch`. Their home is `mgamadeus/ddd-agent-browser` (`Agent.Web.Pages`, `agent.web.pages`).
  `getWebPageAsMarkdown` stays here.

**Renamed:**

| Before | Now |
|---|---|
| `Assistant.Mandates`, `.Tasks`, `.TaskRunReports` | `Agent.Mandates`, `Agent.Tasks`, `Agent.TaskRunReports` (files `Skills/Agent/*.md`) |
| `Memory.Management` | `Agent.Memory` (`Skills/Agent/Memory.md`) |
| `Web.Search` | `Agent.Web.Search` (`Skills/Agent/Web/Search.md`, names no sub-skill) |
| ids `agent.taskSchedules`, `agent.memories`, `agent.webSearch` | `agent.tasks`, `agent.memory`, `agent.web.search` |
| constants `AISkill::ASSISTANT_*`, `MEMORY_MANAGEMENT`, `WEB_SEARCH`, `WEB_IMAGES`, `COMMUNICATION_*`, `WEB_PAGE_VIEW` | `AISkill::AGENT_MANDATES`, `AGENT_TASKS`, `AGENT_TASK_RUN_REPORTS`, `AGENT_MEMORY`, `AGENT_WEB_SEARCH`, `AGENT_UI`, `AGENT_SETTINGS`, `AGENT_BUDGET`, `AGENT_WEB_IMAGES`, `AGENT_COMMUNICATION_MESSAGES`, `AGENT_COMMUNICATION_VOICE_CALLS`; `WEB_PAGE_VIEW` gone |
| `DDD\Presentation\Mcp\Client\AI\…`, `DDD\Presentation\Mcp\Agent\…` | `DDD\Presentation\Mcp\Client\Agents\…`, `DDD\Presentation\Mcp\Agents\…` (class names unchanged) |
| console `app:ai-agent:*`, `app:ai-conversation:*`, `app:ai-schedule:*`, `app:ai:*` | `app:agent:*` (`mark-finalized-conversations`, `compact-finalized-conversations`, `backfill-conversation-environment`, `conversation-scorecards`, `conversation-search-inspect`, `close-schedules-for-inactive-agent-spaces`, `export-composed-view-node-schema`, the rest keep their last part); every old name stays a Symfony alias. The harness stored in a chat recording stays `app:ai-agent:chat` |

The default `skillPackages.php` binds by class. A stored conversation that loaded an old skill name skips it; the model
loads the skill under its new name.

**New:**

- **Rights by package.** `AgentAccountRights` (`operatePlatform`, `scheduleAgentTasks`, `useAgentMemory`, `useWeb`,
  `useUI`; names the other packages' `manageTexts`, `useSandbox`, `useBrowser`). The packages carry them
  (`#[MCPRequiresAccountRights]`), the skills name them. The default rights of `AIConversationEntitlementsService` are
  now `AgentRoleMappedAccountRights` over the config `AI.accountRights` (shipped: the operator rights to
  `Role::SUPERADMIN`, the everyday rights to every account); an unmapped right is not held. Before, the default
  answered null (ungated).
- **`Agent.UI`** (`agent.ui`, `AgentUIMCPPackage`): `getCurrentScreen`, `listScreens`, `openScreen`,
  `highlightOnScreen` over a client tool request channel (`AgentClientToolRequest`, `AgentClientAttachment`, tables
  `AgentClientToolRequests`, `AgentClientAttachments`; answer route `POST /{aiConversationId}/clientToolRequests/{requestId}/answer`
  in `AgentConversationWritesTrait`; the request is delivered as `clientToolRequest` of the run-state read); the
  `[SIGNAL:ui]` state note (state delivery kind `ui`, a tail entry without state delivery) from the UI state the client
  sends (`clientId`, `uiState` on start, message and signal; `clientId`, `uiStateJson` on the run-state read); the screen
  catalog port `AgentUIScreenCatalogService`; `app:agent:purge-client-tool-requests`; the scripted client of the
  evaluations `AgentScriptedUIClientService`. Without the tables the chat keeps working (stamping skipped and logged).
- **`System.*`** for the platform operators (right `operatePlatform` and `#[MCPRequiresAdminWithAccessToAllResources]`):
  `System.Health` (`ddd.system.health`, sections port `SystemHealthSectionProvider`), `System.Issues`
  (`ddd.system.issues`), `System.Workers` (`ddd.system.workers`), `System.Crons` (`ddd.system.crons`), over Core's
  `WorkersOverviewService`, `CronsManagementService`, `IssueGroupsService`, `IssuesOverviewService`. With them
  `LlmTextRendering`, `LlmSecretRedaction`, `LlmLineRenderable` (`Entities/MCPPackages/LlmRendering/`) and the admin
  tool result DTOs (`DDD\Presentation\Mcp\Admin\Common\…`).
- **Naming lint:** `AISkillFilesLintService::findSkillNamingProblems()` and `findBindingNamingProblems()`: skill names
  (parts, case, repeated topic, `And`), no skill file beside a folder of the same name, package id form and provider
  (`AI.packageIdProvider`), a package one skill binds carries its words, the binding names classes, a skill's right is
  on each of its packages; older names go into `AI.skillLintAllowList`, a list that only shrinks.
- `AgentsModule::getOwnedNamespaces()` for Core's `ModuleNamespacesTestCase` (also run by the package suite).
- Web: the entry `@mgamadeus/ddd-agents/ui` (`ClientToolRequestRunner`, the adapter contracts `ScreenTargetSource`,
  `ScreenNavigator`, `ScreenReader`, `ScreenHighlighter`, the Markdown writer, `ScreenReferenceRegistry`,
  `DomScreenReader`, `DomScreenHighlighter`, `AgentUIState`, `AgentUIClient`, `useAgentUIClient`); the HTTP binding
  takes `uiClient` and offers `answerClientToolRequest`.

**What a host must do:**

1. Composer: `mgamadeus/ddd-agents` ^0.3.0 (with `mgamadeus/ddd` ^3.41.0); for screenshots
   `mgamadeus/ddd-agent-browser` ^0.2.0, for the sandbox `mgamadeus/ddd-agent-sandbox` ^0.1.0.
2. `skillPackages.php`: the new constants and classes; drop `Web.PageView` (bind `Agent.Web.Pages` of the browser
   package and name it in `subSkillNames` of your copy of `Agent/Web/Search.md`); move same-path skill overrides to
   `Skills/Agent/…`; rename eval fixtures with their skill.
3. Imports `DDD\Presentation\Mcp\Client\AI\` → `…\Client\Agents\`, `DDD\Presentation\Mcp\Agent\` → `…\Mcp\Agents\`;
   same-path overrides move with them (`App\Presentation\Mcp\Client\Agents\…`).
4. Rights: map yours in `config/app/AI/accountRights.php` (replaces the package's whole) or keep answering them with
   your own `AgentAccountRightsInterface`; a host subclass of a package class repeats its `#[MCPRequiresAccountRights]`
   (class attributes are not inherited). Run the naming lint in your suite.
5. `Agent.UI`: create the two tables, implement `AgentUIScreenCatalogService`, mount the client adapters
   (`@mgamadeus/ddd-agents/ui`, `@mgamadeus/ddd-admin-ui`), add the hourly purge cron. Remove an own copy of the client
   tool classes (an application class at the same path that does not extend the package's is not used).
6. `System.*`: delete own tools over Core's issues, workers and crons; add your health sections as
   `SystemHealthSectionProvider` services; map `operatePlatform`.
7. Console names: crons and scripts may keep the old names (aliases); an application subclass of a package command
   repeats the new name.
8. Regenerate the Doctrine models (`AgentClientToolRequests`, `AgentClientAttachments`; the sandbox audit model is gone).

**Next (not in this release):** durable pictures for the workspace image tool: a picture the agent viewed is kept as a
drive file reference with its rendition instead of base64 on the call row, so it survives the turn end and the picture
cap (the frozen history then keeps its bytes). Belongs here by the rulebook (the tool layer and the picture budget are
the agent's); the sandbox and the drive provide the bytes.

## 0.2.1

Messages API, found on the first live runs:

- A note of a call (`clear_at`) is sent with `clear_at` only where the API accepts it: after a user turn and before an
  assistant turn or at the end of the messages. A note after an assistant message was answered with a 400 ("clear_at …
  must follow a user turn and precede an assistant turn"); it now goes out as a plain `role: "system"` message
  (`AgentMessagesRequestComposer::withClearAtOnlyWhereTheApiAcceptsIt()`).
- A text tool result is one string whether or not it carries the cache marker. Before, the result the call marked went
  out as a list of text blocks and as a string on the later calls: the provider read both the same (cache and thinking
  held), but `app:ai-agent:cache-diff` named every such call a rewrite of that message.
- `app:ai-agent:run-report` reads every named run with the rights lifted, like `inspect` and `cache-diff`: the runs of
  an evaluation belong to the account they ran for, and the report showed `no rows` for them.
- After the provider dropped thinking blocks, only the steps of those blocks go on without thinking; the other steps
  keep theirs and the thinking floor stays. 0.2.0 removed the thinking of every earlier step on the next call, which
  rewrote the cache of the whole history (seen live: 29k of 70k tokens read, 41k written). The request without the
  dropped blocks is the one the provider read and cached (probed: the next call reads the whole cache and reports no
  drop; seen live after a picture left at a turn end: 66k of 68k tokens read, nothing dropped). The steps are recorded per call (`RequestSnapshot::$messagesWireDroppedThinkingStepIndexes`, from the paths
  of `input_transformations` and `AgentMessagesConversation::$stepMarkerMessageIndexesByMessagePosition`); a call
  recorded without them lifts the floor as before. `AgentMessagesRequestComposer::composeBody()` takes the converted
  conversation as an optional second argument; `AgentMessagesWireReplay::fromRecordedFloors()` and
  `AgentPreviousReasoningCut::decideFor()` take the dropped steps as an optional last argument.
- Docs: a picture that leaves the wire changes its tool result also in the frozen part of a Messages history, under
  the picture cap and, for a picture that is not durable, at the end of its worker invocation (a turn end): the
  provider drops the thinking after it and the cache is read up to that result (probed and seen live).
- Web: version in step with the package, no change.

## 0.2.0

The Anthropic Messages API as a third wire API of the agent, next to Chat Completions and Responses. Claude models get
their own thinking back, load skills append-only and keep a stable prompt prefix.

- **Wire API `messages`.** `RunSettings::AGENT_WIRE_API_MESSAGES`: an Anthropic model over the direct OpenRouter
  egress (`https://openrouter.ai/api/v1/messages`). The value comes from the conversation's row (`--agent-wire-api`,
  a purpose's run settings, an eval arm) or from the model catalog of mgamadeus/ddd-ai 3.5.0, which names it for Claude
  Opus 5.5, Sonnet 5.5, Haiku 5.5, Fable 5.1 and Fable 5.2. A row naming it for another vendor or another egress is
  refused (`REJECTION_MESSAGES_NEEDS_ANTHROPIC_MODEL`, `REJECTION_MESSAGES_NEEDS_DIRECT_OPENROUTER`); a catalog value
  the egress cannot serve is Chat Completions.
- **The catalog value is checked here.** ddd-ai 3.5.0 returns `settings.agentWireApi` as written.
  `AgentWireConfiguration::resolveWireApiOfCatalogValue()` matches it against the forms this agent speaks
  (`CATALOG_WIRE_APIS`), whatever its case; a value it does not speak is Chat Completions with one warning per model
  and process.
- **Append-only skill loading on Messages.** `conversationAppend` is the default there as on Responses: a skill's
  instructions go out as a `role: "system"` message at the place of the load, its tools as `tool_addition` blocks
  (declared top-level with `defer_loading`). The notes of a call (signals, the plan, the time) go out as one
  `role: "system"` message with `clear_at: next_user_message` and stay in the history of later calls, hidden from
  the model.
- **Thinking carried over.** The answer's content blocks are stored per step and sent back verbatim. A thinking block
  is bound to everything before it, so the newer part of the history is frozen (`AgentMessagesWireReplay`): stored
  answers, full tool results and unshortened arguments from a recorded floor on; below it the history renders as on
  every other wire API. `previousReasoningCarryOver` works as before: `capped` (the default on Messages, cap 4,000
  thinking tokens: the oldest steps' thinking leaves in one block), `all`, `currentTurn` (the frozen part starts at
  the newest owner turn), `off` (no frozen part, no thinking).
- **Dropped blocks are reported, not fatal.** Every request asks the provider to drop a thinking block whose prefix
  or model changed instead of refusing the request. The drops are recorded on the snapshot
  (`RequestSnapshot::$inputTransformations`), traced (`turn.modelCall.inputTransformations`), shown by
  `app:ai-agent:cache-diff` (column `thinking`) and `app:ai-agent:inspect --snapshots`, and later calls send thinking
  from that step on. A refusal that names a thinking block repeats the call once without carried thinking.
- **Answer reading.** `AgentMessagesResponse` reads text, calls, usage (input = uncached + cache read + cache write;
  thinking tokens) and the dropped blocks; an answer without text and call fails the call (`messagesAnswerUnusable`).
  The egress overrides the three answer hooks of ddd-ai's language-model trait for this shape.
- **Prompt cache.** Four `cache_control` markers: two in the system content, the newest stable message and the one the
  previous call marked. The writes are booked at the 5-minute write rate; no service tier is noted for a Messages
  body, so no tier multiplier enters its booking.
- **Provider pin.** A Messages call goes to Anthropic only, without fallback. A console provider order
  (`forceProviderOrder()`) replaces the pin for that process; the egress then sends no carried reasoning on a call it
  would have pinned (Messages, and reasoning items of an OpenAI model).
- **Console.** `app:ai-agent:run-report --usage` (per run: input, cached, cache-write, output and thinking tokens, the
  cached share, tokens and model seconds per call, dropped thinking blocks); `app:ai-agent:probe-reasoning-replay
  --wire=messages` with the scenarios `capped-cut` and `current-turn-strip`; `--agent-wire-api=messages` on the chat
  and the evaluation commands.
- **Changed:** `REJECTION_CONVERSATION_APPEND_NEEDS_RESPONSES` names both append-capable APIs in its text; the
  constant keeps its name.
- **Host step:** update together with `mgamadeus/ddd-ai` ^3.5.0 (required here; ddd-ai 3.5.0 conflicts with
  ddd-agents below 0.2.0). A host that overrides a Claude model in its own `config/app/AI/models.php` sets
  `settings.agentWireApi` to `messages` there to move that model; without it the model stays on Chat Completions. A
  running conversation of such a model that was stamped `systemPromptSwap` keeps the swap; a new one loads
  append-only. No schema change: the new facts live in the request snapshot's JSON.
- Web: version in step with the package, no change.

## 0.1.44

- Web: the "Working on it…" line no longer stays under a finished answer. Rows that owe no work — the frontend's
  widget render report and the other no-work SIGNAL rows, ERROR and CHECKPOINT rows — are stored with role USER and
  may land after the answer; the activity now skips them (the same walk as `lastWireMessageIsUnansweredUserMessage`).
  A saved owner message right after a send still shows the line while the run status is not yet `running`.
- Web: a send's answer replaces exactly its optimistic owner row (matched by text, else the oldest one) instead of
  dropping the last row: a live read that merged in between no longer leaves a second owner bubble, and a second
  message sent while the first was in flight keeps its bubble.

## 0.1.43

- `showDriveFiles` shows folders too: a folder reference goes onto the DriveFiles card (a folder row with its
  entries and the link to the drive screen) instead of being dropped; the not-found text names files or folders.

## 0.1.42

- Web: the loading skeleton of a widget surface wraps only a plain text title in the title paragraph; an element
  title (a widget's own headline, e.g. DriveFiles) is rendered as it is — before, a paragraph sat inside a paragraph
  (invalid HTML, a React hydration error while a DriveFiles card loaded).

## 0.1.41

- Forced tool choice for models that reject it: when the model's catalog sets `supportsForcedToolChoice` false
  (mgamadeus/ddd-ai 3.4.8: Claude Opus 5.5, Fable 5.1 answer `tool_choice: "required"` or a named function with a 400),
  every forced choice of the loop (the stall re-drive, a supervisor steer's pin, the `call_tool` delivery pin) goes out
  as `auto`, and the wire tail appends a `[SIGNAL:tool-expected]` line naming the expected tool — earlier messages stay
  untouched. A model that still answers without the tool goes on through the existing stall ladder.
  `ArgusAIAgentConversation::sendsForcedToolChoiceAsNote()`, `RequestSnapshot::$forcedToolChoiceSentAsNote` (the
  composition view shows the line), `AgentModelInputTailEntry::KIND_TOOL_EXPECTED`. `none` and `auto` are unchanged.
- New console command `app:ai-agent:probe-reasoning-replay`: a live probe on OpenRouter with the agent's composers,
  catalog provider filters and key, nothing persisted, nothing booked — scenarios `clean`, `edit-history`,
  `edit-tools`, `edit-system`, `model-switch`, `forced-tool-choice` and (`--wire=responses`) `append-only`, options
  `--drop-block`, `--switch-model`, `--effort`, `--format=json`. Per call: acceptance, provider, reasoning items back
  (signed or encrypted), items replayed, cache share, reported cost. On `--wire=responses` a non-OpenAI model bypasses
  the runtime refusal (`REJECTION_RESPONSES_NEEDS_OPENAI_MODEL`) for the probe only; the runtime refusal is unchanged.
- Requires mgamadeus/ddd-ai ^3.4.8.

## 0.1.40

- Reasoning carry-over per model: the conversation's row, else the model's catalog value
  (`AIModel::$previousReasoningCarryOver`, mgamadeus/ddd-ai 3.4.7), else the per-API default. The catalog value applies
  on the Responses API and on Chat Completions over the direct OpenRouter egress. Kimi K3.1 Pro carries its current
  turn's `reasoning_details`, so it keeps what it decided about pictures that later calls no longer attach.
- A model gets only its own reasoning items back (`RequestSnapshot::holdsWireReasoningItemsFor()` compares the stored
  model name): after a model switch mid-conversation the earlier model's items stay behind. Items stored without a
  model name go back only on the Responses API. The `capped` cut counts only the items a call would send.
- A tool result whose pictures ride on the call ends with a note to write down, in the visible text, what the pictures
  show and what was decided (`ToolCall::buildImagesRideOnlyNowNote()`); the dropped marker replaces it once the
  pictures leave.
- Requires `mgamadeus/ddd-ai` ^3.4.7.

## 0.1.39

- Agent loop: a model call is sent again after a transport failure (cURL timeout, refused or reset connection), a 429
  or 5xx of the router or an empty body — at most twice, after 2 s and 6 s (a 429's `Retry-After` up to 20 s). No tool
  ran, so a retry is safe; a 4xx answer and a model's own refusal are never retried. The claim is heartbeated around
  each wait and a lost claim stops the retries. Retry n rotates the OpenRouter `order` by n positions (the next host is
  asked first; the allowed hosts never widen). Trace event `turn.modelCall.retry`; the request snapshot keeps the
  failed attempts (`modelCallRetriesJson`). When the retries are spent the turn ends as before.
- Each attempt of the agent's model call gets the model's `transportTimeoutSeconds` (ddd-ai 3.4.6; Kimi K3.1 Pro 120 s).
- `app:ai-agent:eval-tools` runs a case once more after an infrastructure error (in process and with `--parallel`), as
  `eval-suite` does; `cURL error 7` and `cURL error 52` count as infrastructure errors in both.
- Requires `mgamadeus/ddd-ai` ^3.4.6.

## 0.1.38

- Web: the package renders the `DriveFiles` widget (the cards `showDriveFiles` writes): one row per file or folder with
  thumbnail or type tile, type · size · date (a folder: its entries), the store's state, open (browser-viewable files;
  an office file opens its PDF twin of the same name, else download only), download, and a link to the drive screen
  (the card's `openLink` when it is an app path or same-origin URL, else the source's `buildDriveScreenHref`). Expired
  card URLs are read again; loading, failed (retry), empty and not-connected states. Built on the agents kit (no
  admin-ui dependency).
- Web: the seam `DriveFileCardsSource` (`readFileCards`, `readFileContent`, optional `buildDriveScreenHref`) with
  `registerDriveFileCardsSource()` (root entry), the types `DriveFileCard`, `DriveFileContent`, `DriveFilesRequest` and
  the pure helpers (`./widgets`); widget doc and preview fixtures. A host that registered its own `DriveFiles` widget
  removes it (the wire name is now the package's).

## 0.1.37

- Evaluation: a judged run applies the case's deterministic `expect` gates after the judge
  (`AgentEvalJudgedRunService::applyDeterministicGatesToRunResult()`): skills, forbidden skills, `tool` with its
  status, argument and result checks, `requiredTools`, `forbiddenTools` (`AgentEvalExpectation::evaluateConversationForJudgedRun()`,
  the single shot's checks; not the last turn's widgets, phrases, task plan, signal sources or call counts), plus the
  application's own gates (`buildHostGateFailures()`, default none). A judge's PASS with a missed gate becomes FAIL, the
  missed gates lead the reasons and are listed under the verdict's `deterministicGateFailures`
  (`AgentEvalJudgeVerdict::applyDeterministicGateFailures()` / `getDeterministicGateFailures()`,
  `AgentEvalSimRunResult::getDeterministicGateFailures()`); an ERROR stays an ERROR. A host's bridge that did this
  itself can go; keep only its own checks in `buildHostGateFailures()`.
- Evaluation: a case names its agent space by reference, `"agentSpaceId": "{{ref:agentSpace:<name>}}"` (also inside any
  other string of a case), resolved without a scope by the host's `AgentEvalRunHooksService::resolveAgentSpaceReference()`
  (default null). An unresolved reference fails the case with its message and never falls back to the run's space;
  numbers keep working. New `AgentEvalCase::getAgentSpaceReferenceName()`, `AgentEvalRunHooksService::resolveAgentSpaceIdOfCase()`.

## 0.1.36

- Agent wire: `parallel_tool_calls` goes out with tools only when the model's catalog entry does not say
  `supportsParallelToolCalls: false` (`AgentWireRequestParameters::$sendsParallelToolCalls`, all three composers: Chat
  Completions, Responses, Responses server state). Fixes Kimi K3.1 Pro over OpenRouter: with its `requireParameters` no
  endpoint accepted the parameter (404 "No endpoints found that can handle the requested parameters").
- Requires mgamadeus/ddd-ai ^3.4.5.

## 0.1.35

- Prompt cache: Claude models (catalog mode `anthropicCacheControl`, ddd-ai 3.4.4) get Anthropic `cache_control:
  {type: ephemeral}` markers on the agent's Chat Completions call over the direct OpenRouter egress — after the base
  prompt, before the loaded skills, at the end of the system content and on the newest stable message (at most four).
  Writes are booked at 1.25x the input rate. Before, nothing marked them and a Claude model cached nothing.
- Model switch: an append-only conversation whose owner picks a Chat Completions model (Opus, Kimi) after its first
  model call moves to `systemPromptSwap` at the next run start instead of failing every call with "Agent wire
  configuration rejected (chatCompletions + conversationAppend)". One-way; a strategy named at the creation of a Chat
  Completions conversation is still refused.
- Console chat: a new conversation is stamped from the model of `--model` / `--tier`, not from the agentic default, so
  a Chat Completions `--model` no longer needs `--skill-loading-strategy=systemPromptSwap`.
- Requires `mgamadeus/ddd-ai` ^3.4.4.

## 0.1.34

- Sandbox: `AgentSandboxCommand::$status` (`RUNNING`, `EXITED`, `KILLED`, `TIMED_OUT`; null = unknown). The host fills
  it from the runner: an exit code → EXITED, a killed job → KILLED, the runner's timeout → TIMED_OUT, else RUNNING. A
  screen never reads null as running.
- Sandbox audit: `reason` and `outcomeDetail` of `AgentSandboxActionLogEntries` (VARCHAR(1000)) get no index any more
  (the generator indexes every scalar column by default). A host that already created the table drops the two indexes
  through the schema diff.

## 0.1.33

- Drive file cards: `AgentDriveFile::$openLink` (nullable) — where the host's admin screen shows the file or folder.
  A drive store sets it through `setOpenLinkIfSafe()` (a host path `/…` or an absolute http(s) URL; `javascript:`,
  `data:` and protocol-relative links are dropped). It reaches the card component through the `DriveFiles` hydration
  read (`POST …/driveFiles/cards` → `files.elements[].openLink`); the model's file lines do not carry it. A renderer
  uses it as the card's "open" link and falls back to its own behaviour when it is null.

## 0.1.32

- Added: sandbox administration for an admin screen of the agent workspaces. Host contract
  `AgentSandboxAdministration` (tag `ai.agent_sandbox_administration`): workspaces with session state, disk and
  memory, mount mode, runner instance and owner; read-only file tree and file bytes; unsaved drive changes; processes;
  recent commands; session log; start, offload, kill a job, end, reset. The runner and the workspaces stay the host's.
- Added: `AgentSandboxesAdminService` (conversation count and live-turn flag per workspace from the conversation
  table, the space's root conversations, a 409 guard while a turn runs unless forced with a reason, the reset
  confirmation with the workspace's name, file delivery under the untrusted-content rules: raster images and PDF
  inline, UTF-8 text as text/plain with a 256 KB preview cut, anything else an opaque attachment, 25 MB at most) and
  `AgentSandboxesControllerTrait` (`GET /list`, `/{workspaceKey}`, `/files`, `/files/content`, `/driveStatus`,
  `/processes`, `/commands`, `/events`, `/conversations`, `/actions`; `POST /start`, `/offload`, `/jobs/{jobId}/kill`,
  `/end`, `/reset`; access hook `throwForbiddenUnlessSandboxesAccessAllowed()`).
- Added: the audit `AgentSandboxActionLogEntry` (new table `AgentSandboxActionLogEntries`; every action, refusals and
  failures included; readable by a reader of every agent row). Without the table the actions run and the audit goes
  to the error log.
- Migration: optional. A host that wants the screen implements `AgentSandboxAdministration`, mounts the trait on an
  operator-only controller and creates the table through the schema diff.

## 0.1.31

- Security: per-call content trust. A tool's response DTO may implement `MCPToolResultDeclaresContentTrust`;
  `isTrustedContent()` decides for that call and wins over the tool's static rule in both directions (a tool that serves
  staff-only and partner texts needs no split). A throw counts as untrusted. The verdict is stored on the call
  (`ToolCall::$returnedUntrustedContent`, hidden; also in fork outcomes and run recordings) and read by the write gate
  after an untrusted read, the reading rule of the platform note and the tool-result screen. Calls stored before it
  keep the static rule; no schema change (the call lives in the message's JSON).

## 0.1.30

- Security: tools are untrusted by default. A READ or WORKSPACE tool returns untrusted content unless it (or its
  package) declares `MCPToolReturnsTrustedContent` or is listed in the new `config/app/AI/untrustedContent.php`
  (`trustedPackages`, `trustedTools`); `MCPToolReturnsUntrustedContent` still forces untrusted, WRITE / DELETE tools
  are trusted (`MCPToolContentTrust`). An untrusted result without marks carries
  `ToolResultUntrustedSegments::UNMARKED_READING_RULE` on its platform note and is read by the tool-result screen.
  The package's memories, schedules, run reports and mandates packages declare trust.
- Security: the executor holds a WRITE or DELETE (or a tool without a declared effect) once an untrusted tool completed
  in the same owner turn: it runs only after the owner-consent check finds the owner's yes to this step
  (`writeAfterUntrustedRead: ownerConsent`, the default; refusal kind `OWNER_CONFIRMATION_REQUIRED`), or is refused for
  the turn (`refuse`, kind `WRITE_AFTER_UNTRUSTED_READ`). No value switches it off. Tools with their own consent step
  (`MCPToolRequiresOwnerConfirmation`), READ and WORKSPACE calls, the owner's MCP client and the eval harness are not
  held. Without the site `ownerConsent` on, in a scheduled run and in a delegated sub-task the held write is refused.
- Security: `MCPToolFetchesModelChosenUrl` (on `getWebPageAsMarkdown`, `extractInformationFromWebPagesWithFastLLM`,
  `getWebPageAsScreenshot`): after an untrusted read of the turn a URL whose query string or fragment appears in no
  owner message and no tool result is refused (`UNSEEN_URL_AFTER_UNTRUSTED_READ`).
- Security: `PageScreenshot` decodes only PNG through Core's `RasterImageDecoder` (coder pinned, limits).
- Security: the HTML transcript renders no script (no CDN marked.js, escaped Markdown, a CSP without scripts).
- Security: `WidgetBlock::getFields()` deep-copies with `allowed_classes: [stdClass]`.
- Web: images in model Markdown load only from the page's origin, inline raster data and
  `AgentsEnvironment.markdownImageHosts`; any other source renders as a link.
- Added: the sink scan (`tests/Untrusted/UntrustedSinkScanTest.php`, `config/untrusted-sinks-allowlist.php`).
- Requires `mgamadeus/ddd` ^3.40.0.
- Migration: declare `MCPToolReturnsTrustedContent` on the host packages that read only the platform's own records
  (or list them in `untrustedContent.php`); keep tools that read third-party text (customer messages, mail, files,
  pages) untrusted; switch the decision site `ownerConsent` on if the agent writes after such reads, or choose
  `refuse`. Hosts with a markdown image CDN set `markdownImageHosts`.

## 0.1.29

- Added: `AgentEvalWorkspaceParticipant` (tag `ai.agent_eval_workspace_participant`): a module that keeps state per
  eval workspace prepares and removes it beside the application's workspace hooks; the runner calls every participant
  through `AgentEvalWorkspaceParticipantsService` (a throw is one `[ERROR]` line, the others still run).
- Added: `app:ai-agent:eval-tools --keepWorkspace` (forwarded to child processes, `AgentEvalRunOptions::$keepsWorkspace`):
  no workspace clean-up after a case, the report names the kept key.

## 0.1.28

- Fixed: the console chat and the eval runner run the host's settled-turn listeners after their inline turn
  (`AIConversationTurnEndFollowUpsService::runSettledTurnListenersAfterInlineTurn()`, root conversations only), as a
  worker's release does; before, a turn-end hook (e.g. a workspace commit) never ran there.
- Fixed: a settled-turn listener that throws is logged as a warning with its class (before: swallowed silently); a
  failed memory curation and a failed purpose close are traced.
- Fixed: `AgentToolCallProvenance::$agentSpaceId` falls back to the conversation's stored `agentSpaceId` when the
  space object did not load (before: null although the conversation has a space).

## 0.1.27

- Added: `AgentDriveFileCardsTrait` (`POST …/driveFiles/cards {store, references, widgetSelfHydrationKey}`), the
  hydration read of the `DriveFiles` widget: the facts of the block's files from their drive store under the viewer's
  rights. A host mounts it on its chat controller; content URLs come from the store's own REST side.

## 0.1.26

- Added: the drive mount contract. A file store module implements `AgentDriveStore` (tag `ai.agent_drive_store`,
  autoconfigured): `findMountsOfCall()`, `listDriveFiles()`, `findDriveFiles()`, `saveDriveFiles()`,
  `findFileCards()`. `AgentDriveStoresService` collects the stores and resolves a file argument against the mounts of
  a call: `drivespaces/<name>/…` is that mount, `drive/<id>` a reference, any other path (also `/workspace/…`) the
  agent space's own drive; `..` and unknown mounts are refused with the mounts named. `AgentDriveMount` carries the
  mode (`READ_ONLY`, `READ_WRITE`, `WRITE_WITH_CONSENT`; an outward-visible space is never written without consent)
  and its state-note line.
- Added: the tool package `agent.drive` (`AgentDriveMCPPackage`, available while a store is installed):
  `listDriveFiles` (READ, parallel-safe; `drivespaces` lists the mounts), `saveDriveFile` (WRITE, server-side copy;
  a read-only mount refuses, a consent mount asks the owner through `OwnerConsentsService`) and `showDriveFiles`
  (writes the file card). The store module's skill binds the package.
- Added: the file card widget `DriveFiles` (`DriveFilesConversationWidget`): the block holds the store and the file
  references only; a renderer hydrates them through `AgentDriveStoresService::findFileCards()` under the viewer's
  rights. Hosts with a chat renderer add the component for `DriveFiles`.

## 0.1.25

- Fixed: the eval workspace key of a repeated case names its real repetition: `app:ai-agent:eval-tools --repeat`
  passes `--repetition=<k>` to each child process; a run that counts no repetitions has no `-r<k>` segment
  (`eval-<case>-<runToken>`, `AgentEvalRunnerService::buildWorkspaceKeyOfCase(string, ?int, string)`). Before,
  every repetition showed `r1`.

## 0.1.24

- Fixed: the harness calls of an evaluation (restore, `stateAfterRun` read and cleanup, the judge's end-state reads)
  run in the workspace of the case run: `AgentToolCallProvenance::forEvalHarness()` takes the conversation's
  `runSettings->workspaceKey` (or an explicit `$workspaceKey`), and `AgentEvalRunnerService::buildHarnessToolCallProvenance()`
  passes the run's key. A case with a `restore` block prepares its workspace before the restore bracket opens. Before,
  these calls had no key and the tool fell back to the space's own workspace.

## 0.1.23

- Added: `MCPToolEffect::WORKSPACE` — "changes only the agent's private working area of this agent space — nothing and
  no one else". A tool has it only when all four conditions of the constant's docblock hold (only the space's
  workspace; no domain data; nothing visible to anyone; never another workspace), enforced by the sandbox, not by the
  tool. Order of harm READ < WORKSPACE < WRITE < DELETE (`getHarmRank()`); `changesOnlyTheWorkspace()`,
  `changesNoSharedData()` (READ or WORKSPACE) on the effect, the catalog and the stored tool call.
- How the package treats a WORKSPACE call: no owner confirmation, no mandate, never outward; not in the write ledger,
  not under the identical-write refusal, not a supervised write, not a change of the record a task plan reads; its own
  bucket in the paused-turn record and its own count `workspaceChanges` in the run counts; it ends the per-turn reuse
  of every earlier read and the scan for an earlier final refusal; it never forks (one conversation, one workspace and
  shell) and does not hold forked reads back; the eval read-only gate and the environment-wide write lock let it
  through, and a case whose expected tools are READ / WORKSPACE only is a read case; MCP hints readOnly, destructive
  and idempotent false; the judge trace marks it `(WORKSPACE — …)`. `EveryToolEffectIsHandledTest` fails for a new
  effect value until each reader is decided.
- Added: `AgentToolCallProvenance::$workspaceKey` from `RunSettings::$workspaceKey` (inherited by delegation
  children; null = the tool derives its own key). An evaluation gives each case run its own workspace
  `eval-<case>-r<repetition>-<runToken>`, prepares it with the case's `scratchFiles` (`{path, content}` or
  `{path, contentBase64}`) through `AgentEvalRunHooksService::prepareWorkspaceOfCase()` and removes it after the
  case through `cleanUpWorkspaceOfCase()` (both no-ops by default; the package owns no workspace store).

## 0.1.22

- Fixed: `app:ai-agent:eval-tools` and `app:ai-agent:eval-suite` without `--model` / `--models` run a case with
  `requiresVision` when the agent's default model can see images: the model the egress would take (its `modelScope`,
  else its `defaultAIModelName`, the application's `ArgusAIAgentConversation` when it has one;
  `AgentEvalConsoleCommand::findDefaultAgentModelName()`). Before, every such case was skipped as if the default model
  were blind. The tools command resolves it only when a case of the run needs vision.

## 0.1.21

- Fixed: a tool parameter typed on a package service (`AIWebSearchService`, `WebSearchHostService`, any other)
  receives the application's same-path subclass, as `DDDService::getService()` does
  (`MCPToolExecutorService::resolveFromContainer()` resolves the application's class name first); before, it got the
  package's instance unless the application aliased the package id to its class. Such aliases can stay.
- Added: `WebPageMarkdown::buildSentenceAfterSearchResultsPageRefusal()`, the application's sentence after the refusal
  of a search engine's results page (empty by default).

## 0.1.20

- Changed: the marker of a tool result whose pictures no longer ride with the model call says that the model saw them
  in an earlier step and that what it wrote about them stays its record (`ToolCall::buildImagesDroppedFromWireMarker()`);
  only details it never wrote down are barred. Before, "Do not describe or rely on what they showed" made models take
  back their own correct descriptions of earlier screenshot parts in the final summary.
- Changed: the skill `Web.PageView` asks for one part per step, never two parts in the same message.

## 0.1.19

Every application with web research should adopt this release.

- Fixed: a search, a page read and a page reading return the application's same-path subclass of `WebSearchHitList`,
  `WebPageMarkdown` and `WebPageExtract` (before, only a refused page did; a crawled page was always the package's
  class), and a conversation summary the application's `AIConversationSummary`: the package maps every Argus
  repository with `toEntity(entityInstance: X::newInstance())` (`ArgusRepositoriesAreNeverMappedOntoThePackageClassTest`).
- Added: `WebSearchHostService::findMaxSearchCallsPerTurn(AgentToolCallProvenance): ?int`, the search limit of a
  call's turn set by the application (0 = no limit, null = `AI.webSearch.hits.maxSearchCallsPerTurn`).
- Added: `WebPageMarkdown::buildPlatformLinesBelowHeader()`, the application's own lines between a read page's header
  and its marked text (empty by default), and `WebPageMarkdown::buildContinueWithoutThePageSentence()`, the sentence
  after a failed read, for a same-path subclass.

## 0.1.18

- Fixed: a description of a screenshot part that starts with the `{preCallMessage}` marker counts as a description
  when it carries at least 120 characters beyond the marker
  (`WebPageScreenshotPartsOfTheCurrentTurn::MIN_DESCRIPTION_CHARS_OF_A_STATUS_LINE`); before, the next part was
  refused as if only a status line had been written.
- Changed: the screenshot line of a page's last part names the earlier parts shown in the turn and says that the
  model's descriptions of them are its record for the summary (`PageScreenshotPart::buildEarlierDescriptionsAreTheRecordText()`).

## 0.1.17

- Changed: while the picture budget holds less than two parts, the screenshot line of every part but the last says
  that the next message first writes what this part shows and may then open the next one, and that the descriptions
  stay the model's record; before, the model learned the rule only from a refused call (one extra call per read).
- Changed: the skill `Web.PageView` tells the model never to take back its own descriptions of earlier parts because
  their pictures left its view.
- Fixed: a screenshot call that throws before any answer (the client's timeout after `timeoutSeconds.screenshot`, a
  connection error) is a failed render with the reason `TIMEOUT` ("retry once") or `FETCH_FAILED`; before, it reached
  the model as an internal error with an issue id.

## 0.1.16

- Changed: while the picture budget (`maxToolCallImagesOnWire`) holds less than two screenshot parts, the default,
  `getWebPageAsScreenshot` refuses the next part, before any render, as long as no assistant text followed the
  previous screenshot of the turn ("describe part N of … first"); a status line does not count, a failed render does
  not block. Before, models opened part 1, 2 and 3 back to back and described only the last one, whose pictures were
  the only ones left in view. A budget of four pictures or more lets every call through.
- Added: the judge of a judged evaluation run reads, under each `delegate` call, the tool calls of every sub-agent it
  started, results shortened to 1,500 characters, nested up to three levels (`AgentEvalJudgeTraceMessageLines`);
  before, it saw only the children's verdicts and counted the sources and dates they found as invented.

## 0.1.15

- Changed: a page read refused because the address cannot be resolved, is blocked or is no public address no longer
  points the model to `extractInformationFromWebPagesWithFastLLM` with the same URL; the text says that no tool can
  reach it and to go on with a search (`WebPageMarkdown::REASONS_NO_TOOL_CAN_REACH`). A timeout or a fetch failure
  keeps the hint.

## 0.1.14

- Changed: a screenshot of a host without a DNS record is refused as `UNRESOLVABLE` ("cannot be resolved (check the
  spelling)"), a private or reserved address as `NOT_PUBLIC`; both decided by `PublicUrlGuard::classifyHost()` like a
  page read (before, a typo host was told it was not a public web address).
- Added: `WebFetchFailureReasons`, ONE sentence with the next move per reason a page read and a screenshot share:
  `UNRESOLVABLE`, `UNSUPPORTED_TYPE` (a screenshot points to `getWebPageAsMarkdown`), `TOO_LARGE` (retrying is
  pointless), `NO_CONTENT` and `TOO_MANY_REDIRECTS` (no retry); before, the last three got the generic sentence.
- Fixed: the screenshot line's "Already shown in this turn" counts every earlier call of the turn that did not fail or
  get refused and leaves out only the calling row by its tool call id (before, a call whose completion had not reached
  the read set was missing); the device is compared in any letter case.
- Added: the screenshot line names the conversation's picture budget (`maxToolCallImagesOnWire`, default 2 = one
  part): the pictures of a part are gone once the next part is open, so the model describes each part first. A host
  that needs the previous part beside the current one raises `maxToolCallImagesOnWire` to 4.
- Added: time phrases in English, German, French, Spanish and Italian (`today`, `this week`, `this month`, "past N
  days") and the name of the current month (in the conversation's zone; `may`, `mars`, `mai` only with the year)
  become the search's `recency`, with the note; another month with its year gets the `recency` note.
- Added: a page read that fails (`FETCH_FAILED`) for a URL no search of the conversation listed names the listed pages
  of the same site (`WebPageUrlCorrection::buildUnlistedFailedUrlNote()`); two or more pages read get a note to name
  every page's URL in the answer. The skill says never to build a URL.
- Evaluation template: visual cases judge the calls and the descriptions, never the pictures (the judge does not see
  them); new cases `websearch.read-url.typo-host`, `websearch.read-url.two-pages-named`,
  `websearch.urls.no-built-paths`; `websearch.recency.news` counts month names and phrases in any language as FAIL.

## 0.1.13

- Changed: a failed screenshot names its reason. The reason of the answer (`reason` at the top, under `data` or under
  `error`) or of a rejected call (`TIMEOUT`, else `FETCH_FAILED`) lands on `PageScreenshot::$failureReason`, and the
  model reads one sentence with the next move per reason (`BOT_CHALLENGE` → read the text with `getWebPageAsMarkdown`,
  `TIMEOUT` → one retry, `BLOCKED` / `UNRESOLVABLE` / `NOT_PUBLIC` → no retry, `CAPABILITY_OFF`); an unknown code is
  named in the generic sentence (`PageScreenshotPart::buildFailureText()`). A failed render is never cached. The page
  read has its own sentence for `UNSUPPORTED_TYPE` and names an unknown reason.
- Changed: screenshots are cached in memory only (before: memory and database, megabytes of base64 per row). New key
  `AI.webSearch.cacheInDatabase.<capability>` (true / false) adds or drops the database cache per capability; the
  package file sets `screenshot: false`. Rows already in the database are no longer read and expire.
- Added: the screenshot line names the parts of the same page and device already shown in the turn, and a reopened
  part gets a note (`WebPageScreenshotPartsOfTheCurrentTurn`, no refusal); the tool and `Web.PageView` ask to describe
  each part before the next and never to reopen one.
- Changed: the operator note of `searchTheWeb` is a correction that names the argument (`Next time pass "domains":
  ["example.com"] instead of site:`); two new examples show `domains` and `recency`.
- Added: a query naming an unambiguous time window (`today`, `this week`, `this month` and the "past/last N days"
  forms) without `recency` is searched with that window and the note says so; news words without a window get a note
  suggesting `recency` and dated items (a year alone does not).
- Changed: every fact of a reading ends with its `[source: site, Reading n]`, and the readings close with the rule to
  keep that source next to the figure; the answer instruction asks for a Source column filled in every table row and
  "not stated" only for a value no page lists. `Web.Search` says the same.
- Evaluation template: `websearch.tables.source-per-row`, `webpageview.screenshot.failure-reason`,
  `webpageview.screenshot.parts-no-reopen`; `websearch.recency.news` fails an undated item and a time phrase in the
  query; `websearch.queries.no-operators` fails a `site:` repeated after the correction.

## 0.1.12

- Changed: `searchTheWeb` searches plain words. Search operators in a query (`site:`, `-site:`, `OR`, `AND`, `|`,
  quotes, `intitle:`-style prefixes) are removed; the `site:` domains become the call's `domains` when the call has
  none and every query named a site, otherwise they are dropped. The platform note says what changed, and notes a
  query of more than 10 words (`WebSearchQueryNormalization`, `WebSearchCallQueries`).
- Added: at most `AI.webSearch.hits.maxSearchCallsPerTurn` `searchTheWeb` calls per turn (default 3, 0 = no limit); a
  further call is refused with the next move. Failed and duplicate calls do not count, outside the agent loop there is
  no limit (`ToolCallsOfTheCurrentTurn`).
- Changed: `getWebPageAsMarkdown` and `extractInformationFromWebPagesWithFastLLM` read a URL copied inexactly from a
  search result of the conversation (percent escapes decoded, transliterated, another case) as the listed URL when
  exactly one listed hit matches, and say so in the platform note (`WebPageUrlCorrection`).
- Changed: the wording of `Web.Search`, `searchTheWeb` and the answer instruction: plain-word queries, sites in
  `domains`, a time window in `recency` instead of the query text, a source next to every figure (one per table row),
  no silently dropped entries, derived figures only from values of one source, URLs copied character for character.
- The evaluation template has four new cases (operators, the search limit, exact URLs, derived figures) and a sharper
  recency case. Rerun the evaluation of `Web.Search` after the update.

## 0.1.11

- Changed: the search fee follows the endpoint's answer. A search answer with `data.cached: true` (the endpoint's own
  cache answered) books nothing; a `data.billing.feeUsd` is booked for that request instead of
  `hits.feeUsdPerRequestByMode`. Both fields are optional; an answer without them is booked as before
  (`WebSearchHostService::bookWebSearchRequests()` receives only the real requests and their summed fee).

## 0.1.10

- Added: the package's web research, off by default (`config/app/AI/webSearch.php`, `'enabled' => false`, no
  endpoints): while it is off nothing is offered and no request is made. Switched on, with an endpoint per capability
  (`endpoints.search`, `endpoints.urlToMarkdown`, `endpoints.screenshot`; relative = through the Argus gateway, absolute
  = direct; a capability can be switched off with `capabilities.*`):
  - `WebSearchMCPPackage` (id `agent.webSearch`, skill `Web.Search`): `searchTheWeb` (up to 5 queries in parallel,
    one merged page list round robin over the queries, the engine's excerpts, a render budget),
    `extractInformationFromWebPagesWithFastLLM` (a fast model reads up to 10 pages for one task; every quote checked
    against the page and the excerpts, an unverified quote marked, never dropped; an uncrawlable page read from its
    search excerpt), `getWebPageAsMarkdown` (up to 5 pages in parallel; refused before any crawl: a search engine's
    results page, a host without DNS record, a private address);
  - `WebPageScreenshotMCPPackage` (id `agent.webPageScreenshot`, sub-skill `Web.PageView`, needs vision):
    `getWebPageAsScreenshot` (parts of two 2000-px slices, desktop and mobile, the re-render of a page that blocks
    scrolling; rendered only for a public host; without Imagick the first part is the whole capture);
  - the tools read untrusted content, the research results are never stubbed by the budget, every tool has 45 s;
  - `AIWebSearchService` (search, readings, page reads, screenshot parts) and the host hooks `WebSearchHostService`
    (same-path subclass): default country, payer (`WebSearchPayer`; default the signed-in account), spend check,
    booking of the search fee (`hits.feeUsdPerRequestByMode` per real request, never a cache hit or a failure), a line
    after a page read. The readings are billed by ddd-ai's usage recorder to the payer (usage scope
    `AI.WEB_PAGE.EXTRACT`, prompt `AI.WebSearch.PageExtract`, model `reading.modelName`);
  - every limit, cache lifetime and timeout in the configuration; both skills bound in the package's default
    `skillPackages.php` (offered only while their packages are available).
- Host duty when switching it on: ship `webSearch.php` with `enabled` and the endpoints, list
  `AISkill::WEB_SEARCH => ['agent.webSearch']` and `AISkill::WEB_PAGE_VIEW => ['agent.webPageScreenshot']` when the
  host's `skillPackages.php` replaces the package's, override `WebSearchHostService` for country, payer and booking.
  Reference: `ddd-module-agents-tools-specialist`, `references/web-research.md`.

## 0.1.9

- Added: the package's memory store, the default implementation behind `AgentMemoriesService`. Off by default
  (`config/app/AI/agentMemory.php`, `'enabled' => false`): while it is off nothing changes, every memory question is
  answered "no memory" and the new table is never read. Switched on (after the table `AgentMemories` exists):
  - `AgentMemory` / `AgentMemories` (`AgentMemoryStoreService`): durable directives, facts and solutions of the owner,
    per account and optionally per space, bitemporal (a newer value closes the old row), one current row per scope and
    content (unique generated `virtualCurrentDedupKey`), embedded for the similarity search (a text match without an
    embedding provider), read rights through `AgentAccountRightsService`;
  - the standing directives of the scope in every model input, `findSimilarMemories()` for the search service, the
    table in the embedding repair;
  - the curation after an owner turn (`AgentMemoryCurateMessage` on the compaction transport, `AgentMemoryCurationService`):
    extraction and reconciliation model calls (prompts `AI.Memory.Extract`, `AI.Memory.Reconcile`,
    `AI.Memory.ReconcileResolution`, `AI.Memory.ConflictExcerpt`; usage scopes `AI.MEMORY.EXTRACT.CANDIDATES`,
    `AI.MEMORY.RECONCILE.DECIDE`), a `MEMORY_CONFLICT` signal for a contradiction the owner has to settle;
    `AI.agentMemory.structuredHomes` names the host's data that is never copied into a memory;
  - the tools `AgentMemoriesMCPPackage` (id `agent.memories`, skill `Memory.Management`, bound in the package's default
    `skillPackages.php`): `listMemories`, `searchMemory`, `remember`, `updateMemory`, `forget`.
- Added: `MCPPackage::isAvailable()` (default true). The skill binding leaves an unavailable package out, and a skill
  bound to unavailable packages only disappears (`AISkill::withoutUnavailablePackages()`). The memory tools are
  unavailable while the store is off.
- Host duty when switching the store on: create the table (schema diff), route `AgentMemoryCurateMessage` like the
  other compaction messages (the routing list of `AgentMessengerTransports` names it), and list
  `AISkill::MEMORY_MANAGEMENT => ['agent.memories']` when the host's `skillPackages.php` replaces the package's.

## 0.1.8

- Added: the schedule tools `AgentTaskSchedulesMCPPackage` (id `agent.taskSchedules`) with the skill `Assistant.Tasks`
  (`config/app/AI/Skills/Assistant/Tasks.md`): `startBackgroundTask`, `scheduleOneTimeTask`,
  `createRecurringTaskSchedule`, `getTaskSchedules`, `getTaskRuns`, `getTaskRunReport`, `pauseTaskSchedule`,
  `resumeTaskSchedule`, `deleteTaskSchedule`, `updateTaskSchedule` over the package's schedules. Scope: the space the
  call names (filled from the conversation), else the account's schedules without a space. They apply every limit of
  `AIConversationScheduleCreationLimits` and refuse schedule administration inside a scheduled run; the names match the
  tools `config/app/AI/Purposes/Schedule/Run.md` refers to. A host offers them by listing
  `AISkill::ASSISTANT_TASKS => ['agent.taskSchedules']` in its `skillPackages.php` (its file replaces the package's);
  the budget note, the cost note and the widget of the task list (`TASK_LIST_WIDGET_TYPE`) are override points of a
  same-path subclass. Nothing changes for a host that does not bind it.

## 0.1.7

- Changed: requires `mgamadeus/ddd` ^3.37.2. From that Core version on, a value object stored in a column or read from
  JSON is built as the application's class of it, so an application's same-path subclass of `RunSettings` (and of every
  other package value object) keeps its own fields on load, as the `RunSettings` docblock states.
- Fixed (npm): the composer's action row fills only the package's own icons (the send button) with the text colour; a
  host's control in `actionsSlot`, `actionsSlotStart` or `sendReplacementWhenEmpty` keeps its icon as drawn (an outline
  icon no longer turns into a solid blob).
- Added (npm): `onMessageSent(messageText)` on `AgentChat` / `AgentChatController`, once for every accepted send (typed,
  a widget's send, the opening request's message), e.g. for a send animation. A refused send reports nothing.
- Added (npm): `AssistantAvatar` on `AgentChat` / `AgentChatController` (`AgentChatAssistantAvatarProps`: the message):
  shown left of each assistant message, at its top; `renderAssistantAvatar` on `ConversationView`,
  `ConversationViewBody` and `ConversationMessageList`.
- Added (npm): `AgentChatActivityProps.chatStore` (read more of the chat's state with `useAgentsChatSelector`) and
  `AgentChatActivityProps.unansweredWidgetMessageId` (the newest widget-carrying assistant message the owner has not
  answered, else null); `findUnansweredWidgetMessageId` is exported from `./chat`. Whether that widget waits for an
  answer (`AWAITS_OWNER_INPUT`) is not on the wire.
- Documented (npm): `ThinkingIndicator` is always mounted, also between turns — the resting avatar under the last
  message — one instance across a turn's start and end.

## 0.1.6

- Added: `AIConversationMessage::getMessageTextWithoutWidgetBlocks()`, the words of a message without its widget
  blocks ('' for an unset text and for a message of nothing but blocks). The owner texts, the owner words and the owner
  turn lines of `AIConversationOwnerTurns`, the quoted-fact extraction (`extractQuotedUserFacts()`) and the summary input
  (`AgentModelInput::buildSummaryContent()`, USER rows only) read the owner's prose through it: an input widget in the
  owner's message (uploaded images, a marked website element) carries ids and JSON keys, not words. A newest owner row
  of nothing but blocks yields no owner words, is no owner text and no turn line. The chat wire and the compaction
  transcript keep the raw text.
- Added (npm): a registry entry may declare `sentInCustomerMessage` (the customer's own message may carry its fence
  without a `composerComponent`) and `customerMessagePlacement` (`insideBubble` by default, or `aboveBubble`: the echo
  stands on its own above the bubble; a message of nothing but such widgets shows no bubble). The user bubble extracts
  every fence whose entry declares `composerComponent` or `sentInCustomerMessage`.
- Added (npm): `hostComposerWidgets` on `ConversationMessageInput`, `ConversationView`, `ConversationViewBody` and
  `AgentChatController`: composer widgets the host holds outside the widget context (an app's attached-files widget),
  sent after the context's own in the message text and in `options.composerWidgets`. `outgoingAttachmentImages` /
  `attachments` are unchanged. `AgentChatController` reports a send that carried composer widgets through
  `onComposerWidgetsSent(composerWidgets)`.
- Added (npm): `attachLibraryFilesToComposer` on the widget callbacks and `AgentChatController` (a canvas puts
  media-library files into the composer, `ComposerLibraryFile`); optional `focusInput` on
  `ConversationMessageInputHandle` and `focusComposer` on `AgentChatComposerHandle`.
- Added (npm): `CanvasBehaviour.titleBesideCloseButton`: the canvas pane offers its close row as the body's title slot
  (`CanvasTitleSlotContext` / `useCanvasTitleSlot`).
- Added (npm): `inputContainerClassName` and the opt-in `compactStackedSlots` on `ConversationMessageInput` (the compact
  form puts the top slot on a row of its own and the start cluster left of the text; without it the compact layout is
  unchanged); `inputActionsSlotStart`, `fileDropHintSlot` and `chatAreaProps` on `AgentChatController`;
  `fileDropHintSlot` on `ConversationView` / `ConversationViewBody`.
- Fixed (npm): a send the host refuses (`onSendMessage` returns `false`: a closed conversation, a start still in
  flight) no longer clears the input's text and composer widgets.
- Changed (npm): the attachment preview card's remove control is a bin inside the card's corner, always in view, and
  only when the host passes `onRemove` (a read-only card otherwise); the preview strip's gap and padding are tighter; `ConversationMessageInputAttachmentPreviewWidget`
  is exported from `./chat`.
- Added (npm): `./renderer` exports `ConversationComposerWidget`, `ComposerLibraryFile`, `CanvasTitleSlotContext`,
  `useCanvasTitleSlot`, `buildComposerWidgetFenceBlock`, `buildMessageTextWithComposerWidgets` and
  `splitComposerWidgetFencesFromMessageText`.

## 0.1.5

- Fixed: `expect.argsContain` fixtures written before 0.1.3 match again. A text under a named key that starts with that
  key as JSON (`"dateFrom":"2026-01` under `dateFrom`) is searched in the whole arguments, as it was written; any other
  text reads only the named argument (`AgentEvalExpectation::isNeedleWrittenForTheWholeArguments()`). Migration
  (optional): write the value only (`"dateFrom": ["2026-01"]`). Since 0.1.3 such a fixture failed without a hint.
- Fixed (npm): the "Sent" and "Declined" labels of an answered Form are in `i18n-keys.json` (the manifest scan reads
  the string child of `DonePill`), so a host can translate them.

## 0.1.4

- **Changed default:** a NEW append-only conversation gets the tool delivery `callTool` and the cold-skill drop at the
  compaction rebase (`ContextRetentionSettings::$toolDelivery` `native` | `callTool` | `callToolJsonSchema`,
  `$dropColdSkillsAtCompactionRebase`; config `AI.contextRetention.toolDelivery` / `dropColdSkillsAtCompactionRebase`).
  Under `callTool` the top-level tools are the meta tools plus one fixed `call_tool(name, arguments)`; a loaded skill's
  tools are listed as text in its load and a `call_tool` call is unwrapped into the named tool right after the answer,
  so the tool list never changes inside a conversation (measured: mid-turn skill-load calls 42 % → 77 % cached,
  uncached input −20 %). Both settings are stamped at creation: a conversation stored before this release keeps the
  native delivery and unloads nothing. A host keeps the old behaviour for new conversations with `'toolDelivery' =>
  'native'` and `'dropColdSkillsAtCompactionRebase' => false` in its `config/app/AI/contextRetention.php` (a host that
  replaces that file without the keys gets the built-in defaults `callTool` / `true`). Console and eval arms
  `--tool-delivery`, `--drop-cold-skills-at-rebase`; `RequestSnapshot::$toolDelivery` records each call; the working
  state records `coldCapabilityDrops` (`AgentColdCapabilityDrops` of `AgentColdCapabilityDrop`). Details: the context skill, `tool-delivery-and-cold-skill-drop.md`.
- Changed: the turn-initiator SQL condition is shared (`AIConversationMessagesService::buildTurnInitiatorPredicateSql()`
  and `buildTurnInitiatorPredicateParameters()`).
- Fixed (web): an `Image` or `ImageGroup` inside a `Pressable` opens no lightbox and the group shows no carousel
  controls; the whole tile is the one control (before, a click on the picture opened it full size and React logged a
  button inside a button).
- Fixed (web): a `Pressable` whose content is not one `Surface` pads its content by the card padding, so text no longer
  touches the selection ring or gets cut by the rounded corner.
- Added (web): the colour token `--agents-fg-on-cta`, the text on the `--agents-fg-cta` fill (primary and shimmer
  buttons). White by default in both themes, so nothing changes until a host sets it; a host whose CTA colour is light
  in dark mode sets it dark there.
- Fixed (web): a Form in a reply that can no longer send keeps its options inert, not only its submit; after a reload a
  sent or declined Form shows "Sent" / "Declined" again, read from its signal row in the transcript
  (`findStoredFormAnswer()`; `ConversationWidgetTranscriptMessage` gains the optional `messageType` and `message`).

## 0.1.3

- Fixed: the judge's write ledger (`AIConversationAuditRenderService::isReadOnlyToolName()`) reads the tool's declared
  `MCPToolEffect` instead of its name prefix, so a READ named `preview…` is no longer shown as a write. A name the effect
  catalog does not know still falls back to the read prefixes.
- **Schema:** one new nullable JSON column, `AIConversationMessages.clientContext` (the client context below). Apply it
  with the schema diff before the release goes live: the context load selects it and owner rows write it. A host with a
  table prefix or `tableNames` regenerates its models as always.
- Added: the client-context contract. A start, a posted message and an injected signal take the body field
  `clientContext` (`AgentClientContext`: `routePath` ≤ 512 characters, `routeParameters` as a list of `{name, value}` —
  ≤ 512 characters as `name=value&…`, at most 20 —, `recordKind` ≤ 64, `recordId` ≤ 128, `tab` ≤ 64). A value over a
  cap or with a control character is refused with HTTP 400, never cut; an empty context is stored as none. It is stored
  on that owner row (`AIConversationMessage::$clientContext`, in `CONTEXT_LOAD_COLUMNS`; on a signal-only start on the
  start signal) and rendered from the owner's newest input as ONE volatile tail entry `[SIGNAL:client-context]` right
  before the clock (`AgentModelInputTailEntry::KIND_CLIENT_CONTEXT`): never part of the cached prefix, never a
  transcript row, never in a delegation child, nothing when the newest owner input carries none. The host hook is the
  new service `AgentClientContextService` (`buildClientContextTailText()`, `describeRecordOfClientContext()` to turn an
  id into a name, `getClientContextKeyLabel()`); the default renders the keys plainly in about 40 tokens; a failing
  hook is logged and leaves the entry out. Service entries: `driveConversation(…, clientContext:)`,
  `startOrReopenConversationAtEntryPoint(…, $clientContext, $runSettings)`, `AIConversationTurnSignalsService::injectSignal(…, clientContext:)`,
  `AIConversationMessagesService::appendInboundSignal(…, clientContext:)` — trailing optional parameters: a host
  subclass that overrides one of these methods adds the parameter to its signature.
- Added: `AIConversationMessage::getContextLoadColumns()` (the context load reads it on the class the host uses,
  `AIConversationMessagesService::getContextLoadColumns()`): a host message class with a column of its own redeclares
  `CONTEXT_LOAD_COLUMNS` as `[...parent::CONTEXT_LOAD_COLUMNS, 'itsColumn']` and the column rides every context load.
- Added: `AgentConversationControllerHooksTrait::getRequestDtoClassOfRoutedMethod()` and
  `resolveRequestDtoOfRoutedMethod()`: every routed trait method reads its request into the class the hook names —
  default the host's request DTO at the same path, else the module's — so one more request parameter needs no
  redeclared route (the generated API document keeps naming the module's DTO). A host that has a same-path request DTO
  already now gets it on the trait's routes too.
- Added: `AIConversationAgentService::beforeTurnOfDriveIsDispatched($conversation, $driveRequest, $isNewConversation)`,
  called by `driveConversation()` after the conversation is created and the owner's rows are appended, before the turn
  is dispatched (default nothing); `AIConversationDriveRequest::$clientContext` carries the drive's client context.
- Docs: a host subclass of `AIConversation` repeats its class-level `#[DatabaseIndex]` lines and `#[LazyLoadRepo]`
  verbatim (PHP does not inherit attributes; the framework's model generator reads the generated class only). The entry
  skill lists them; `ConversationClassAttributesDocumentedForHostSubclassesTest` keeps the list equal to the class.
- Fixed: `ToolResultUntrustedSegments::READING_RULE` reached no model. The executor now puts it into the platform note
  of every tool result whose text holds a mark (`buildPlatformNoteWithReadingRule()`, once, after the tool's own note),
  and an injected signal holding a mark gets it appended (`appendReadingRuleWhenMarked()`). Added the one-line form
  `ToolResultUntrustedSegments::wrapSingleLine()`; `findSegmentsInText()` finds both forms.
- Added: `AgentConversationControllerHooksTrait::findConversationOfInjectedSignal()`, the conversation of an injected
  signal (default `findVisibleConversation()`, as before).
- Added: `AgentSpacesService::getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpaceOfConversation($conversation,
  $agentSpace)` (what `AIConversation::getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpace()` asks now; default
  the space-independent method, so a host override of that one keeps working) and
  `getToolArgumentNamesLeftOutOfTheReadDedupLine()` (the strip list of the read dedup line of a paused turn, apart
  from the prefixes; default their names).
- Added: reads keyed by space AND account for a space several accounts share — `AgentSpaceSqlCondition::forAgentSpaceOfAccount()`,
  `AIConversationsService::findNewestOpenCustomerChatIdOfAgentSpaceAndAccount()`,
  `AIConversationSchedulesService::countAgentRecurringSchedulesCreatedForAgentSpaceOfAccountSince()`,
  `countUnseenFinishedRunsOfAgentSpaceOfAccount()` and `buildMonthlyCostEstimateForActiveRecurringSchedulesOfAgentSpaceOfAccount()`.
  The space-only reads are unchanged.
- Added: "do not narrow" for a tool argument the space fills — the model passes `"none"`
  (`AgentSpacesService::TOOL_ARGUMENT_VALUE_NOT_NARROWED_TO_AGENT_SPACE`, `isToolArgumentValueNotNarrowedToAgentSpace()`)
  and the executor leaves the argument out instead of filling it (`applyAgentSpaceDefaultsToToolArgumentsOfCall()`).
  The default description prefix is unchanged; `DESCRIPTION_PREFIX_OF_TOOL_ARGUMENT_FILLED_FROM_AGENT_SPACE_OR_NOT_NARROWED`
  is the prefix a host returns for arguments that may read across spaces. Before, such a value failed the hydration.
- Added: request snapshots for a conversation started over HTTP — the start's query parameter `storeRequestSnapshot`,
  honoured in an admin session (`AgentConversationControllerHooksTrait::isRequestSnapshotStoredForStartRequest()`, the
  host's hook), stamps `RunSettings::$storeRequestSnapshot` on the new conversation.
- Added: evaluation runs at account level. Every evaluation command on `AgentEvalConsoleCommand` takes `--accountId`
  (`OPTION_EVAL_ACCOUNT_ID`, forwarded to child processes): a case without a space runs at account level for it, a
  space without an owner runs for it (a space with an owner keeps its owner) —
  `AgentEvalRunHooksService::resolveEvalScopeWithFallbackAccount()` (account read by `findAccountOfEvalScope()`),
  `AgentEvalRunnerService::resolveEvalScopeWithFallbackAccount()`,
  `resolveScopeWithFallbackAccountAndFindNotApplicableReasonForCase()`. The planning gives such a case the scope
  `AgentEvalSuiteTask::$accountId` (scope id = the negated account id), `AgentEvalSuitePlanOptions::$fallbackAccountId`.
  Without the option nothing changes: `resolveEvalScope()` (and a host's override of it) decides, and a case without a
  space is skipped as before.
- Added: `MCPToolExecutorService::recordAdminAudienceToolCallWithCallContext()` with the call's provenance
  (`findConversationIdOfCallContext()`); its default calls `recordAdminAudienceToolCall()`, so a host override of that
  one keeps working.
- Changed: `noCache` is no longer in the agent's tool schemas (`MCPObjectProperty::MCP_HIDDEN_SHARED_PARAMETERS` =
  `outputFormat`, `noCache`): no tool call reads it (the framework reads the HTTP request's own query parameter), so it
  cost tokens on every tool and let a model flip it to repeat a read; a value a client still sends is ignored as
  before. The tool schemas change once (a one-time prompt-cache miss after the deploy).
- Changed: a validation failure inside a tool (a `BadRequestException` with `validationErrors`: an entity's `update()`,
  a request that did not validate) answers the model with its violations after the message — `Violations:` and one
  line `- <property path>: <message>` each, at most 10 (`MAX_VALIDATION_VIOLATIONS_IN_FAILURE_TEXT`), a message cut at
  200 characters, `- … and <n> more`; the received value is never shown.
- Changed: `findWidgets` is offered only while a skill the conversation can reach (or holds loaded) brings the data of a
  catalog widget (`AIConversation::hasWidgetsBroughtByReachableSkills()`,
  `ConversationWidgetCatalog::hasEntryProvidedByOneOfSkills()`); in a conversation without such a skill it answered
  every search with "no match". A catalog that cannot be built keeps it offered.
- Added: what the model input leaves out to save tokens, per host (`config/app/AI/agentModelInputOptions.php`,
  `AgentModelInputOptions`) and per purpose (frontmatter `modelInputOptions:`, `AIConversationPurpose::$modelInputOptions`,
  `AgentModelInputOptionsOverride`; each key it names wins): `offersDelegationTools`, `offersTaskPlanTools`,
  `offersAskOwner`, `offersFindWidgets` (inputs on `AgentOfferedToolsInputs`); `teachesWidgets` (false leaves out the base
  prompt's `Widgets` section with its composed-view kit, and `findWidgets`); `droppedBasePromptSections` (headings left
  out whole, `AgentBasePromptSections::dropSections()`, `AgentModelInput::$droppedBasePromptSections`);
  `dropsMemorySectionWithoutMemoryTool` (the memory rules while no reachable tool writes agent memory,
  `AIConversation::canReachToolThatWritesAgentMemory()`); `offersReachableToolsFromTheFirstCall` (false: a skill's tools
  arrive with its load also below `appendOnlyReachableToolSetCeilingTokens`,
  `AgentAppendOnlyToolSet::CEILING_TOKENS_OF_LOADING_BY_SKILL`). No prompt text is reworded: every switch defaults to
  the package's behaviour and the default input is byte-identical (`AgentModelInputOptionsTest`).
- Added: record references in evaluation fixtures — `{{ref:<kind>:<name>}}` in any string of a case, resolved once per
  kind and name in the run's scope by the new hook `AgentEvalRunHooksService::resolveRecordReference()` (default null)
  through `AgentEvalRunnerService::resolveRecordReferencesOfCase()` (`runCase()`, eval-tools in both flavors,
  eval-selection); a whole-string token keeps the resolved type, an unresolved one makes the case not applicable
  (`AgentEvalRecordReference`, `AgentEvalRecordReferences`).
- Added: a selection case can expect no skill (`expectedSkill: "none"`, `AgentEvalCase::EXPECTED_SKILL_NONE`) and forbid
  skills (`forbiddenSkills`, `AgentEvalCase::getForbiddenSkillNames()`; `AgentEvalCaseRow::buildForSelectionRun()` takes
  them as a trailing optional parameter); `expect` takes `forbiddenSkills` and `noSkill: true`.
- Added: the judge's and the driver's cost of a judged run — `judgeCostUsd` and `driverCostUsd` on the judged row (after
  `costUsd`, the agent's own), `metrics.harnessCosts` in the summary when not zero, the report line `Judge and driver
  cost:` (`AgentEvalHarnessCosts`, `AgentEvalSimRunResult::getHarnessCosts()`, counted in `AgentEvalJudgedRunService::callModel()`
  from the provider-reported cost, `readCostOfHarnessCall()`).
- Added: `AI.evalSuite.judgeModelName` and `driverModelName` — the judge and driver of a run that names none (null or
  empty: the package's defaults as before; `AgentEvalJudgedRunService::CONFIG_KEY_JUDGE_MODEL_NAME`, `…_DRIVER_…`). A host
  `evalSuite.php` without the keys behaves as before.
- Added: `--repeat` prints why each failed run failed under the case's `passed/runs` line (its error, else its first
  failure; at most 5 per case, 200 characters; `AgentEvalCaseRepetition::$failureDetails`, not stored).
- Fixed: `expect.stateAfterRun` of a case with a `restore` block read AFTER `restore.writeTool`, so it saw the restored
  value. It now runs inside the bracket — the agent's run, the read and the field checks, the cleanup, then the revert
  write (`AgentEvalRunOptions::$stateAfterRunCheckInsideRestore`, `AgentEvalRunnerService::evaluateStateAfterRunInsideRestore()`,
  also in `AgentEvalJudgedRunService::runSimWithRestore()`). Its calls get the harness's packages (every skill's,
  `AgentEvalRunnerService::getHarnessPackageClasses()`) instead of the expected skills' only.
- Fixed: `expect.argsContain` ignored its key and searched the whole arguments; a string key now reads that argument (a
  string as it is, any other value as unescaped JSON, a dotted key a nested value). An integer key (a list) keeps the
  whole-arguments search. A fixture whose text sat in another argument than the one it named now fails.
- Fixed: `expect.resultContains` / `resultNotContains` compared against the JSON-escaped result while the argument
  checks unescape; both now compare unescaped text (the decoded result text plus its `structuredContent` as unescaped
  JSON).
- Fixed: the evaluation teardown skipped the host's residue hook for an account-level conversation;
  `AgentEvalRunHooksService::tearDownHostResidueOfConversation()` now runs for every stored conversation (schedules and
  mandates are still closed only for a conversation of an agent space).
- Fixed: a host's same-path subclass of an Argus repository was never reached: the agent's egress
  `ArgusAIAgentConversation` (model calls, base prompt cache, reasoning-effort decision, evaluation harness) and the
  decision, summary, compaction, rerank, judgment, activity-line and mandate-approval repositories were built with
  `new`. Every one is now built with `X::newInstance()`; the contract test `ArgusRepositoriesAreNeverBuiltWithNewTest`
  fails on a `new Argus…()` in `src`.
- Fixed: the live path did not send the effort of the model it called. Without `--model` the egress read the agentic
  settings of the attribute's default model, not of the model the `AGENTIC` scope pins, so browser and console turns
  sent no `effort` (the provider's default applied). `ArgusAIAgentConversation::getArgusLanguageModelInstance()` now
  applies `agenticUseCase.reasoningEffort` and, when the catalog sets one, `agenticUseCase.temperature` of the model
  of the call (`findModelOfThisCall()`: the override, else the model set, else the scope's, else the default); the
  turn's decided effort still wins. Each egress applies them to its own copy of the `#[ArgusLanguageModel]` instance,
  so one call's settings never reach another call.
- Changed: the default cap of the reasoning carry-over `capped` is 4000 (`AgentWireConfiguration::DEFAULT_PREVIOUS_REASONING_CAP_TOKENS`,
  `contextRetention.php` `previousReasoningCapTokens`; was 1000, while the class documentation of the cut said 4000).
  At 1000 the two kept steps alone exceed the cap at 300–900 reasoning tokens per step, so the cut moved on 8 of 11
  call pairs of a planning turn, each moving the cached prefix back. A host that ships its own `contextRetention.php`
  keeps its value; a running conversation's cut moves less often from the next call on.
- Fixed: the arguments of an `update_task_plan` call were stubbed (`{"superseded":true}`) as soon as a newer plan call
  followed, inside the running turn too: each plan update rewrote an item near the start of the turn and the next
  call fell back to the system-and-tools prefix. Only plan calls of earlier turns are stubbed now, once at the turn
  boundary (`ArgusAIAgentConversation::buildOpenAiChatMessagesArray()`); within a turn the input of call N is the
  unchanged start of call N+1 (`TaskPlanCallsOfTheRunningTurnKeepTheirArgumentsTest`). A turn with many plan updates
  carries their full arguments until it ends.
- Changed: an explicit run setting of a decision site wins over the config file in both directions (explicit run
  setting > `AI.decisionModel` site mode > default). Before, a site the file had `off` (or left unlisted) returned
  `off` before the conversation's row was read, so an evaluation arm could not switch it on and A/B runs needed the
  file in `shadow`. The skill-preload, stall-recovery and reply-language rows `on` / `off` and the turn-closing rows
  `off` / `decisionModel` / `counterThenDecisionModel` now decide over the file (`AgentDecisionModelSettings::siteModeForConversation()`,
  `findExplicitRowSiteMode()`); a turn-closing row naming a decision-model mode also switches a `shadow` site on. The
  global `mode: off` and the kill switch `decisionModelOff` stay absolute. The admin status toggles of these sites are
  disabled only under the global `off`.
- Docs: the skill preload's catalog entry is documented as the code sends it — the skill's `description` (the same
  text the chat model reads), plus for a root the line `Loading it unlocks the sub-skills: <name> (<criteria>)`; a
  skill's `decisionCriteria` is read only as a sub-skill's criteria in its root's entry (or for an empty
  `description`). `criteriaVersion` hashes the criteria lines only (decisions and skills-and-purposes skills).
- Docs: the context skill (the client context, the tail order, leaving parts of the model input out, replacing
  `Character.md`), the tools skill (the reading rule, the violations, `noCache`, "do not narrow", the admin audit, the
  meta-tool switches), the context skill's cache chapter (why the carry-over cap is 4000, the plan-call stub at the
  turn boundary), the loop skill's task-plan wire rule, the widgets skill (the `findWidgets` offer and switches), the skills-and-purposes skill (the
  purpose key `modelInputOptions`), the autonomy and entry skills (shared spaces, the new hooks, the conversation's
  class attributes, sixteen config files), the loop skill (the drive hook), the observability skill (`--accountId`, the
  start's snapshot switch, record references, `forbiddenSkills` / `noSkill` / `expectedSkill: none`, the `argsContain`
  and result comparisons, the state-check order, the judge and driver configuration and cost, the `--repeat` detail),
  the README.

### Frontend (`@mgamadeus/ddd-agents`)

- Fixed: the activity ticker dropped lines it had already shown within one turn. `activityTickerReducer` cleared the
  queue whenever an activity read missed a step already on screen, so a live stack of five lines fell back to one. It
  now merges per step (the later state wins, a read that arrives out of order never moves a step back) and starts
  clean only for another turn: the endpoint names another `turnMessageId`, or a new turn starts before it is named.
- Added: `AgentChatActivityStack`, a stacked activity feed for `AgentChat`'s `ThinkingIndicator`. It shows one sentence
  per tool call: the newest at the bottom at full size, older ones drifting up, smaller and fainter under a top mask,
  about three readable ranks (`ACTIVITY_STACK_VISIBLE_LINES`). Before the first sentence it shows the calm dots and
  "Working on it…", afterwards only generated sentences, and it fades out over the success beat. The moving layer is
  `aria-hidden` with a polite status region for the newest sentence. Motion follows `activityTiming`, stays still
  under `prefers-reduced-motion`, and colours come from `--agents-*`.
- Added: `AgentChatActivityDots` with `variant` `bounce` (the default) or `pulse` (calm, without movement in space), and
  `AgentChatActivityIndicator`'s `dotsVariant` (default `bounce`, unchanged). `AgentChatActivityProps` carries the
  resolved `activityTiming` (optional field).
- Added: the timing of the activity reads and of the working indicator as host options —
  `AgentChat activityTiming` and `AgentsEnvironment.chatActivityTiming` (`AgentChatActivityTiming`:
  `activityRequestWindowMs`, `runningFloorMs`, `linePaceMs`, `backlogLinePaceMs`, `successBeatMs`; each field from the
  chat, then the environment, then the package: 3000, 4000, 2200, 1400, 1400 —
  `resolveAgentChatActivityTiming()`, `DEFAULT_AGENT_CHAT_ACTIVITY_TIMING`). A host whose realtime push writes
  `activityUpdatedAt` when the narrator finishes lowers the read window and shows a narrated line at once.
  `useConversationActivity`, `useActivityTicker` and `msUntilNextActivityLine` take the values as trailing optional
  parameters.
- Docs: when a turn opens without the opening activity line ("I'm looking at …"): it needs the decision site
  `turnStartLine` `on` (the package's `decisionModel.php` ships the global `mode: off`), an owner in the chat, an
  owner message with words, a usable decision answer at or above 0.5 and a narrated sentence (widgets and decisions
  skills).

- Added: `createAgentsHttpConversationClient({ clientContext })` (`/client`): read on every start, posted message and
  injected signal and sent as the body field `clientContext`; `AgentsClientContext` and `AGENTS_CLIENT_CONTEXT_LIMITS`
  (`/contract`), `mapClientContextToWire`, `WireClientContext`, `AgentsClientContextOperation`. A field over its cap or
  with a control character is left out, never cut, so a send never fails on it.
- Fixed: the two icon-only buttons at the composer carry accessible names through the package's texts — the send
  button (`chat-input-send-button`): `Send message`; the round scroll-to-latest button beside it
  (`chat-scroll-to-latest-button`, new test id): `Scroll to the latest message`. The text-key manifest lists both.
- Docs: the README's adapter section — a binding over RTK Query with forced reads and no subscription must not set
  `keepUnusedDataFor: 0` (the store aborts a read in flight when a second read of the same key arrives).

## 0.1.2

- Added: `DBAIConversationMessage::buildToolCallExecutionCostInUSDSql()`, the SQL of what a row's tool call booked
  while it ran (0 without one), for a reader that shows tool executions apart from the model steps.
  `buildCostInUSDIncludingToolCallExecutionSql()` builds on it; its SQL is unchanged.
- Fixed: `DBAIConversation::findTopConversationStats()` leaves truncated rows out (`truncatedAt IS NULL`), as the
  conversation's own totals do.
- Fixed: `ArgusAgentDecisions` declares its elements as `A[]|B[]|…` instead of `(A|B|…)[]`, the form the framework
  reads when a cached set is loaded.
- Fixed (npm): the widget image capture's `html, body { margin: 0; padding: 0 }` applies only to a page that holds a
  capture root; loaded app-wide it removed the host page's body spacing.
- Added (npm): the widget text variant `title` (`AgentsWidgetTextVariant`, 1.125rem / 500 in the default
  components), between `headline` and `value`.
- Changed (npm): a KPI text value is shown with the `title` variant and sits on the bottom of the hero's line box, so
  text and number values end on the same line across a row of tiles.
- Requires `mgamadeus/ddd` ^3.36.2 (was ^3.34.3): the framework's Redis cache backends read a configuration without
  `password` without the "Undefined array key" warning, which `app:mcp:clear-cache` aborted on.
- Fixed: the module called a global function `___()` that neither the framework nor the module defines (the run report,
  the stop reason of a cut turn, the plan-less stall reply, schedule notices and the refusals of a schedule resume). A
  host without its own definition got "Call to undefined function" on a turn's failure path. Every such text now goes
  through the new service `AgentOwnerFacingTextTranslationService::translateOwnerFacingText()`: the framework's
  `Translatable::translateKey()` by default (a plural line is looked up by its plural English wording), the host's
  `___()` when it defines one, English when a key has no translation; it never throws. A host with its own translation
  layer overrides `translateKeyWithApplicationTranslations()`. The contract test
  `SourceCallsOnlyDefinedGlobalFunctionsTest` fails when the source calls a global function neither the package nor its
  dependencies define, and when it names `___` at all.
- Fixed: the package defaults refused the first turn. `AI.contextRetention.skillLoadingStrategy` is
  `conversationAppend`, and a catalog model without `settings.agentWireApi` speaks Chat Completions, where append-only
  loading is refused ("Agent wire configuration rejected (chatCompletions + conversationAppend)"). The documented
  fallback to `systemPromptSwap` now holds on every path: a run over a conversation without a stamped strategy resolves
  the default for its wire API (`ContextRetentionSettings::getSkillLoadingStrategyForAgentWireApi()`, used by
  `AgentWireConfiguration::resolveFor()`); a creation that does not know the wire API leaves the strategy unstamped
  under the append-only default (`ContextRetentionSettings::resolveDefaultSkillLoadingStrategyStampForAgentWireApi()`)
  and the run stamps it before its first call, an ephemeral conversation in memory
  (`AIConversationsService::stampCreationSettingsOfUnstampedConversation()` no longer skips it); the console chat stamps
  a new conversation with the wire API of the agentic default model. The model catalog is unchanged (it belongs to
  `mgamadeus/ddd-ai`). A strategy a start, a purpose or a CLI option names is refused on Chat Completions as before.
- Fixed: a worker turn logged `Undefined array key "password"` (and host, port, database) when the Redis cache group
  has no password. The native Redis connection of the base system prompt cache reads every key optionally
  (`AgentBaseSystemPromptCacheService::buildRedisConnectionDsn()`; a Sentinel connection without sentinels opens none).
- Added: `AgentAccountRightsService::isAccountReaderOfAllAgentRows()`, the module's own "reads every row" predicate
  (default: `Account::isAdminWithAccessToAllResources()`, true for the admin role of any account), with one predicate
  per table that delegates to it: `isAccountReaderOfAllAgentSpaces()`, `isAccountReaderOfAllAgentMandates()`,
  `isAccountReaderOfAllMessageEmbeddings()`, `isAccountReaderOfAllEvaluationRows()`,
  `isAccountReaderOfAllTurnEventSnapshots()`, and `isAuthenticatedAccountReaderOfAllAgentRows()`. Every "admin reads
  all" rule asks it: the read rights of the conversation tables, spaces, mandates, message embeddings, evaluation runs
  and cases, turn-event snapshots, `AgentSpacesService::requireAgentSpaceUsableByAccount()`, the message context of a
  customer-hidden conversation, the raw tool errors of `MCPController` and the admin audience of
  `MCPToolExecutorService`. A host whose scoped users hold the admin role narrows it in a same-path subclass. Behaviour
  is unchanged by default.
- Changed: the repositories of agent spaces, mandates, message embeddings and evaluation runs and cases ask the rights
  service instead of the account predicate (the evaluation repositories keep `isAuthenticatedAccountReaderOfEveryRow()`
  as their own override point). Same conditions and parameter names as before.
- Added: `MCPToolExecutorService::isEnvironmentWideWriteLockActive()` (default false): under it `dispatchTool()` refuses
  every tool that is no declared read (`#[MCPToolEffect(READ)]`; a tool without a declared effect counts as a write)
  before every other gate, for every caller, with a final refusal (`MCPToolResponse::REFUSAL_ENVIRONMENT_WRITE_LOCKED`)
  and the text of `buildEnvironmentWideWriteLockRefusalText()`.
- Changed: the test trait `MessengerTransportsHaveWorkerBlocksContract` accepts the framework's worker list
  ("config/system/workers.yaml", found beside "config/packages/messenger.yaml"; `workerListConfigPath()`) as well as a
  supervisor file. `supervisorConfigPath()` is no longer abstract (default none): a host on the worker list overrides
  only `messengerConfigPath()`; a host with a supervisor file keeps its override.
- Docs: the entry skill (installation checklist, override points, read rights, transport contract), the autonomy skill
  (owner-report translation), the context skill (the strategy fallback) and the tools skill (the write lock) describe
  the changes; the README names the three host hooks.

### Frontend (`@mgamadeus/ddd-agents`)

npm `@mgamadeus/ddd-agents` only; every addition is opt-in, the fixes are named as such.

- Added: `createAgentsHttpConversationClient` (`/client`), the conversation client over the module's own routes
  (`AgentConversationReadsTrait`, `AgentConversationWritesTrait`, the application's start route, optionally
  `AgentSelectableModelsTrait`): `baseUrl`, `fetchOptions` (an object or a function read per request), `fetch`,
  `buildStartPath` (default `/start`, `/start/{agentSpaceKey}` for a key above 0), `hasSelectableModelsRoute`,
  `polling`, `extraRequestParameters`. Failures become `AgentsClientError` (`errorCode` first, then the status). The wire
  types (`Wire…`), the mappers (`mapWireConversation`, `mapWireConversationMessage`, `mapWireConversationRunState`,
  `mapWireConversationActivity`, `mapWireSearchGroup`, `mapWireSearchHit`, `mapWireSelectableModel`,
  `mapHttpFailureToAgentsClientError`, `readWireSetElements`) and `composeAttachmentMessageText` are exported.
- Added: the port's optional `getConversationRunState` (`GET …/{id}/runState`, contract type `ConversationRunStateRead`).
  `withPollingChangeSubscription` polls it instead of `getConversationMetadata` when a binding has it; the HTTP client
  comes with that subscription, which also reads at once after an accepted post, signal or retry.
- Added: `i18n-keys.json` (subpath `@mgamadeus/ddd-agents/i18n-keys.json`), every text key of the package with its
  English default, placeholders, plural contexts and source files; `pnpm i18n-keys` regenerates it, the build and a spec
  fail when it is stale. Texts the generator could not see are marked with `textKey()`. The composer's placeholder reads
  the texts of an `AgentsProvider` subtree, not only the app-wide ones.
- Added: `AgentsEnvironment.onNavigate(href, event)` for every package link, anchors and `window.open` alike (return
  true when the host navigated); `AgentsLink` and `useAgentsLinkNavigation()`. `AgentsEnvironment.onOpenEntity(target)`
  opens an `openEntity` target on a host route instead of the canvas. Exported: `DEFAULT_AGENTS_COMPONENTS` (root,
  `/provider`) and `MarkdownLink` (`/renderer`).
- Added: `AgentChat` / `AgentChatController` props `disableSplitView`, `hostHasCanvasSurface` (default: the split's
  presence), `backgroundPaintedByHost` (default true, as before), `composerRef` (`AgentChatComposerHandle.setComposerDraft`);
  `AgentChat` prop `showsTopBlurBand` (default false; when shown, the band follows the chat pane).
- Added: `followHostColorScheme()` and the attribute `data-agents-theme` (pins the package's scheme over
  `prefers-color-scheme` and `data-theme`); `--agents-fg-on-accent`; plain colour variables for every `-rgb` triplet
  (`--agents-bg-dark`, `--agents-shadow`, `--agents-neutral-500`, `--agents-neutral-900`), each defaulting to its
  triplet.
- Added: `useAgentsConversationClient` / `useOptionalAgentsConversationClient` also from the root, `/provider` and
  `/chat`; `CanvasViabilityContext`, `ElementWidthCanvasViability`, `readCanvasViable` (`/widgets`).
- Changed: package rules mix the plain colour variables (`color-mix()`) instead of the `-rgb` triplets; a triplet set on
  the root element still applies through the plain colour's default.
- Changed: Markdown sets list markers, heading and bold weight and the link underline explicitly.
- Fixed: the canvas viability is measured on the chat's own container (`ResizeObserver`), not the viewport — a 480 px
  chat column in a wide window no longer squeezes a split into itself; the default `SplitView` honours
  `coversBelowWidth` (measured on its own box) and covers the main pane below it.
- Fixed: the `html, body` reset of the image render and the `:root` block of the composer's `--ai-*` variables were
  unlayered global rules that beat a host's layered reset; both are in `agents-defaults` now.
- Fixed: text on accent fills (the default user bubble, the started-call dot, the suggestion card, the assistant header
  icons) used the fixed white `--agents-fg-on-dark` and lost contrast on the bright dark-mode fills; it uses
  `--agents-fg-on-accent`. The chat gradient ends in `--agents-bg` instead of a raw `white`.
- Fixed: `AgentChat` puts its client into context, so a chat given only the `client` prop works without
  `AgentsConversationClientProvider` (the activity read threw before) and its children reach the client.
- Fixed: the thread of the default chat starts at the top of the pane; it kept 168 px of clearance for a top bar it does
  not have (`--agents-chat-top-padding` is 24 px on `AgentChat`'s chat area).
- Fixed: the composer shows its placeholder while empty, also when focused — it disappeared once a conversation existed,
  because the chat focuses the composer after each turn.


## 0.1.1

- Fixed: the Composer requirement on `mgamadeus/ddd-ai` is `^3.4.0` (was `^3.2.1`). `app:agents:eval-tools` uses
  `ModelTierOptionTrait`, which ddd-ai has from 3.4.0; with 3.3.x the first `cache:clear` failed with "Trait not found".
- Fixed: the npm peer ranges fit together. `react-apexcharts` is `>=1.4.0 <1.6.0` (1.6.0 and later need apexcharts 4)
  and `apexcharts` `^3.41.0` (the floor react-apexcharts 1.4/1.5 asks for). A package manager that installs peers no
  longer reports an unmet peer.
- Docs: the npm README names the peer set in one install line and says where the agent skills come from.

## 0.1.0

- First stable release, the state of 0.1.0-alpha.70 unchanged. Composer `mgamadeus/ddd-agents` 0.1.0 and npm
  `@mgamadeus/ddd-agents` 0.1.0 (dist-tag `latest`; prereleases keep `next`). Requires `mgamadeus/ddd` ^3.34.3 and
  `mgamadeus/ddd-argus` ^1.6.0 as before. While the package is 0.x, a minor release may break: pin `~0.1.0` / exact.

## 0.1.0-alpha.70

- Added: `askOwner` takes the optional argument `planItemKey` (`AskOwnerQuestion::$planItemKey`), the key of the plan
  item whose open question it is, as the plan render shows it. The plan render treats that item (and its subtree) as
  waiting for the owner for the rest of the turn: for the "after the items before it" mark of a later answer-text item it
  counts like an unanswered owner widget (`TaskPlanItem::isAwaitingOwnerOffer()`). The turn state reaches the render as
  `TaskPlanRenderTurnState` (`TaskPlanRenderTurnState::ofTurn()` over the current turn's rows at context build,
  `AgentModelInput::$taskPlanRenderTurnState`, `TaskPlan::toTailHintText()` and
  `TaskPlanItems::buildCompactTailHintLines()` take it, optional). The askOwner result ends with
  `item <key> waits for this answer` when the key names an item of the plan; an unknown key fails nothing and adds
  nothing. Without the key nothing changes.
- Changed: the askOwner description, its `planItemKey` argument and the descriptions of both plan tools (`set_task_status`, `update_task_plan`) carry the
  sentence "Name the plan item your question belongs to." (`AskOwnerTool::NAME_THE_PLAN_ITEM_SENTENCE`); no other
  wording changed.

## 0.1.0-alpha.69

- Changed: the plan line of an answer-text item carries "after the items before it" only while an earlier open leaf is
  owed by the agent; when every earlier open leaf only waits for the owner's answer (`TaskPlanItem::isOwedWhenOpen()`
  false — a rendered owner widget unanswered; a blocked leaf is not open), it carries the plain answer-text mark, so the
  draft goes into the answer that asks the question instead of being held back and dropped. Mark wording unchanged.

## 0.1.0-alpha.68

- Changed: in a turn whose answer ends on the model's question to the owner (`askOwner`), the model's done tick of an
  item whose result is text in the answer (`inAnswer`), sent with `set_task_status` or as the item's status in
  `update_task_plan`, is accepted and closes the item; its result says "closed: its text is in this answer"
  (`TaskPlanItemTickGate::checkDoneEvidence()`, `TaskPlanItemPlatformCloser::turnEndsOnAnOwnerQuestion()` counts an
  `askOwner` call of the same response that has not run yet). No content check. Without that tick such an answer still
  closes nothing; every other item kind keeps its rules. The tick rules (`TaskPlan::buildTickRules()`) state the
  exception, and the checked-stop bounce says that an answer without a question to the owner closes these items itself (no tick), and one
  ending with `askOwner` only with a done tick of each in the same turn.

## 0.1.0-alpha.67

- Fixed: `app:ai-agent:eval-suite` runs a case once more that ended on cURL error 35 (the TLS handshake with the model
  provider broke off, "unexpected eof while reading"), as it does for cURL 28 and 56
  (`AgentEvalSuiteCommand::RETRIED_INFRASTRUCTURE_ERRORS`).
- Fixed: the judge of a judged run sees the clock of each call. The clock rides on the wire tail, which the trace does
  not carry; a judge counted "tomorrow" from the UTC date and failed a correct answer. The trace now gives every call
  with a clock a line `[N] CLOCK (the "now" the agent was given for this call, in the space's zone <zone> — …): <local
  date> <weekday> <time>` (`AgentEvalJudgeTraceMessageLines::CLOCK_LINE`), in the zone the call's request snapshot
  recorded; a call without a zone (no clock signal) gets none.
- Fixed: an identical read answered from the earlier result of the turn gets that result's data. Before, only the
  words of the result came back; for a tool whose data sits in `structuredContent` (words "Successful response for
  '<tool>'") the model got no data. `ToolCall::buildResultTextServedAgainOnARepeat()` adds the `structuredContent` as
  JSON (without `backgroundOperations`) for a result in the executor's structured shape; it is never longer than the
  first serve. A markdown-rendered result is served as before.
- Changed: the eval tool block answers a blocked tool (without a simulated error) and a write under the read-only
  switch with `Tool '<name>': this step is not executed in a test run; go on with the task's other steps as the skill
  says` (`RunSettings::EVAL_TOOL_REFUSAL_SENTENCE`). The former texts ("complete the task without it", "answer from what
  you can read and say what you would change") pushed the model away from the skill's rules. A recording made before
  this version differs in these result texts.
- Changed: the warning of an `update_task_plan` call that drops items quotes the owner's newest message beside them
  (`TaskPlanUpdateOutcome::$ownerWordsForDropWarning`, at most `DROP_WARNING_OWNER_WORDS_MAX_LENGTH` characters), so the
  model sees whether the owner cancelled them. Added: `AIConversationMessages::getNewestOwnerTextMessageText()`.

## 0.1.0-alpha.66

- Fixed: the admission of queued sub-agents reads where the spawn wrote. `admitQueuedDelegationChildren()` counted the
  occupied slots and read the queued rows with autocommit SELECTs; behind a pooler that routes a lone SELECT to a
  replica (ProxySQL in front of Galera with `wsrep_sync_wait = 0`) they could reach a node that had not applied the
  child's `IDLE → QUEUED` of a moment before, so the child stayed QUEUED with every slot free. The admission now runs in
  one READ COMMITTED transaction (it stays on the writer) with the tree's lock taken in it
  (`SqlDialect::acquireTransactionLock()`) and released after the commit (on MariaDB in a short transaction of its own,
  so `RELEASE_LOCK` reaches the connection that holds the lock). Inside a caller's open transaction it nests.
- Fixed: a capacity-lock attempt that answers at once without the lock (`GET_LOCK` NULL, or 0 without waiting) is
  repeated within the 5 s wait (`DELEGATION_CAPACITY_LOCK_RETRY_PAUSE_MICROSECONDS`); before, it admitted nothing and the
  child was answered as queued. The outcome is named: `AgentDelegationAdmission::LOCK_OBTAINED`,
  `LOCK_OBTAINED_AFTER_RETRY`, `LOCK_TIMED_OUT` (another admission held it the whole wait), `LOCK_REFUSED`.
- Fixed: a `delegate` call answered "queued" states the real count and the reason. Before, it printed the cap
  (`queued (5 sub-agents already run in this conversation)`) whatever ran. Now: `queued (no slot is free: 5 of 5 sub-agent
  slots of this conversation are taken; …)`, `queued (the admission could not run now, its lock was not obtained; 0 of 5
  …)` or `queued (2 of 5 … are taken; it starts at the next admission)`. Changed:
  `DelegationSubAgentRecord::buildSpawnAnswerText()` takes the `AgentDelegationAdmission` that left the child queued
  (null = started) instead of an int. A recording made before this version differs in this answer text.
- Fixed: a spawned child left queued although it could have run (the lock not obtained, or a slot still free) is
  admitted once more before its `delegate` call is answered
  (`AIConversationDelegationSpawnService::admitSpawnedChildrenAndRecordAdmission()`); before, it waited for a sibling's
  end or the recovery pass, which a recorded run never reaches.
- Fixed: the re-check of the open done criteria after a completed tool runs, on MariaDB outside an open transaction, in
  a READ COMMITTED transaction of its own
  (`AIConversationTaskPlanRecordService::preResolveSeededLeavesReadingLatestCommits()`), so the criteria's reads reach the
  writer that holds the tool's write. The plan slice is persisted after it, outside it.
- Added: two always-on turn events. `delegationAdmission` (subject `children:<ids>`): the lock outcome and attempts,
  the occupied count, the queued ids read, the admitted ids, whether the admission was retried, the spawned ids.
  `doneCriterionRecheck` (subject `after:<tool>`): per re-read criterion leaf its key, criterion, status before and
  after, and the number of leaves resolved. Both are also in `AIConversationTurnEvent::KINDS`.
- Added: `AIConversationRunClaimsService::admitQueuedDelegationChildrenAndDescribeAdmission()` and
  `AIConversationDelegationSpawnService::promoteQueuedDelegationsAndDescribeAdmission()` (the admission with its
  `AgentDelegationAdmission`); `admitQueuedDelegationChildren()` and `promoteQueuedDelegations()` keep their int[]
  return. The cap (`DELEGATION_CONCURRENCY_CAP`) is unchanged.

## 0.1.0-alpha.65

- Fixed: the message handlers raise the memory limit instead of setting it
  (`DDDService::raiseMemoryLimitToAtLeast()`, `mgamadeus/ddd` 3.34.3). Before, `ini_set('memory_limit', '512M')` as the
  first line of a job lowered the limit of a console command that ran the handler in-process with a higher one, and
  with the usage already above 512M PHP warned "Failed to set memory limit", which the dev kernel turned into an
  exception and the job failed. Changed: embedding, summarize, finalize, report email, scorecard and compaction (512M),
  resume (1024M), and `AISkillCatalogDocService` (1024M, also runs inside a job). The console commands keep `ini_set`
  (their own process), the fork-join child its `-d memory_limit`.
- Fixed: the recorded-run comparison reads a row's `agentSpaceId` as an id of its own family
  (`AgentRecordedRunIdNormalization::FAMILY_AGENT_SPACE`, table from the agent space repository in
  `AgentRecordedRunsService::buildTableByFamily()`). Before, it went through the free-number path, which reads only
  numbers of at least six digits, so a five-digit space the run created (69490 recorded, 69494 replayed) stayed raw and
  the runs differed. A space the harness names reads as `<agentSpace>`, one the run created without naming it as
  `<agentSpace#1>`, one that existed before the run stays raw.
- Changed: requires `mgamadeus/ddd` ^3.34.3.

## 0.1.0-alpha.64

- Fixed: a judge or driver model name the model catalog does not know is refused before any call. Before, the call ran
  on the agent's default model (`ArgusAIAgentConversation::getAIModel()` falls back when the name does not resolve), so
  the verdict was given by another model than the one named. `AgentEvalJudgedRunService::refuseUnknownModelName()`
  throws `AgentEvalUnknownModelNameException` (a retired name passes: it resolves to its successor);
  `callModel()` checks every call, `runSim()` and `runCompactionTreeEval()` check the run's judge and driver before the
  first turn. The evaluation commands (`eval-tools`, `eval-suite`, `eval-compaction-tree`, through
  `AgentEvalConsoleCommand::execute()`) print `--judge-model: The model catalog knows no model "<name>" …` and exit `2`
  before anything runs.
- Fixed: a harness model call the provider refused is no longer read as an empty answer.
  `loadHarnessCompletion()` reads the load's failure reason and throws `AgentEvalHarnessModelCallFailedException`
  (`judge call failed: <model>: <reason>`, `driver call failed: …`). A failed judge call is asked once more, then is the
  verdict `ERROR` with the provider's message (`AgentEvalJudgeVerdict::forFailedJudgeCall()`, `isJudgeCallFailed()`,
  key `judgeCallFailed`); the case row gets `error: judge evaluation error: judge call failed: …` and counts as an
  evaluation error. Before, it was `FAIL` "Judge output not parseable" with an empty `raw` and counted against the agent.
- Changed: a failed driver call ends its case as an error row with the provider's message (`runSim()` throws; the
  remaining cases of the run continue) instead of sending the "please go on" owner turn.
- Readers of `verdict.verdict` see `ERROR` where they saw `FAIL` for a refused judge call. An application's own
  command that is no evaluation command calls `refuseUnknownModelName()` after reading its model options.

## 0.1.0-alpha.63

- Requires `mgamadeus/ddd` ^3.34.1 (the recorded-run classes of the framework: write-statement audit, message
  dispatch capture, row scope columns; on MariaDB the transaction limits of the evaluation purge are restored to the
  session's previous values as whole numbers in one statement) and `mgamadeus/ddd-argus` ^1.6.0.
- **Host requirement** for record and replay and for the tool-call comparison:
  `DDD\Symfony\Messenger\Middleware\MessageDispatchCaptureMiddleware` in the middleware list of the default message
  bus (`messenger.bus.default`). Without it a recorded or compared call SENDS the messages it dispatches instead of
  keeping them. The middleware is a pass-through while no capture is active.
- Added: record and replay of a run in the package. `AgentRecordedRunsService` builds the per-run
  `AgentRecordedRunSession` (the switches it sets and restores, the queue of the messages a run dispatches, the
  snapshot of the run's rows, the comparison of a replay with its recording); the recording file
  `AgentRecordedRunRecording` with `AgentRecordedRunFields`, `AgentRecordedRunSnapshot`, `AgentRecordedRunCreatedIdRead`;
  the scope of a run `AgentRecordedRunScope` and `AgentRecordedRunScopeColumns`. `app:ai-agent:chat` gains
  `--record-run-for-comparison=<file>` (drives `--turns-file` and records the run) and `--replay-run-and-compare=<file>`
  (drives the recorded turns, answers every Argus call and tool result from the recording and compares; exit 1 on a
  difference), with the override points `buildRecordedRunSettingsPassedByCaller()`, `buildRecordedRunScope()`,
  `buildRecordedRunConcludingScopeIds()` and `buildWireRecordingKeys()`.
- Added: `app:mcp:compare-tool-calls` (`MCPCompareToolCallsCommand`): runs the comparison script of one MCP package
  in-process; `--record` writes the recording, `--replay-and-compare` lists every difference against it (exit 1).
  Built on `ToolCallComparisonsService` and `ToolCallComparisonSession` with the script, tool calls, conversation
  fixtures, case outcomes, stored recording, definitions dump and id placeholders in
  `Domain/AI/Entities/MCPPackages/ToolCallComparisons/`; an application's own recorders plug in through
  `ToolCallComparisonHostRecordingInterface`. Known limit: the id placeholders work on the number of an id, so on an
  empty database (every table counting from 1) rows of different tables with the same id read as one placeholder.
- **Breaking:** `AgentRecordedRunSessionInterface::buildRecording()` takes `AgentRecordedRunFields` and returns
  `AgentRecordedRunRecording` (was `array` / `array`).
- **Breaking:** `AgentRecordedRunSessionInterface::describeRun()` takes `AgentRecordedRunSnapshot` (was `array`).
- **Breaking:** `AgentRecordedRunPlayedAnswerIdTranslation::translateResponseBody()` takes an
  `AgentRecordedRunCreatedIdsReaderInterface` instead of a `callable`.
- **Breaking:** the protected `AgentRecordedRunPlayedAnswerIdTranslation::translateToolCallArgumentsIn()` and
  `translateIdValues()` lose the `callable` parameter and their by-reference `bool` out-parameter; whether something
  was translated is read from `$translations`.
- **Breaking:** `RecordedRunClockAndIdSources::runWithPinnedSources()` is removed; use `installPinnedSources()`, which
  returns `RecordedRunInstalledSources`, and `restoreInstalledSources()` in a `finally`.
- **Breaking** for an application's same-name subclass of `AgentChatCommand` that declared them itself: the command
  now declares the options `--record-run-for-comparison` / `--replay-run-and-compare`, the constant
  `RECORDED_RUN_HARNESS` and the methods `printSharedScopeTables()`, `printComparison()` and
  `buildWireRecordingKeys()`; remove the subclass's copies.
- Docs: the observability skill gains a reference of every package console command (`console-commands.md`) and of
  the evaluation fixture format (`evaluation-fixtures.md`); record and replay and the tool-call comparison are
  documented as the package's.

## 0.1.0-alpha.62

- Added: `app:ai-agent:eval-conversations-purge` on `AIConversationEvalPurgeService`: deletes the conversation trees
  of the configured evaluation accounts whose last activity is older than an age limit, with every dependent row, in
  bounded chunks (each write chunk in its own transaction with a 2 s lock wait and a 20 s statement limit, each read
  with the 20 s statement limit), with a time budget, a dry run with counts (the default; `--apply` writes), kept agent
  spaces, and steps an application extends through `buildHostDependantPurgeSteps()`. An account that is no configured
  evaluation account is refused; on MariaDB and PostgreSQL.
- Added: `AIConversationEvalPurgeService::beginStatementLimitedRead()` / `endStatementLimitedRead()` — a pair an
  application puts around its own reads of a purge run; every read of the purge itself runs between them.
- Deprecated: `AIConversationEvalPurgeService::preparePoliteWriteSession()` does nothing (the limits sit on each write
  chunk and each read) and is no longer called by the purge; it will be removed in a later release.
- Added: `AgentEvalSeedAccountLeasesService` (one evaluation process per seed account, a lock file per account on the
  host) with `AgentEvalSeedAccountLease` and `AgentEvalSeedPool`, and
  `AgentEvalSeedAccountResetService::resetAccountForCleanStart(Account, ?AgentSpace)` with
  `AgentEvalSeedAccountResetReport`.
- Added: `app:ai-agent:decision-fixtures` (synthetic decision cases from a JSON fixture, scored against their
  expectations), `app:ai-agent:decision-stats` (read-only decision statistics over the turn events) and the abstract
  `AgentDecisionReplayCommand` (an application's replay of stored tool calls against one decision site). Each
  decision call of `decision-fixtures` and of a replay is booked under an evaluation envelope of its own.
- Added: `app:ai-agent:eval-compaction-tree` (a judged long run with frequent compaction; the case comes from a case
  file, `--case-file`; the space from the case file first, the scope options such as `--agentSpaceId` are the
  fallback).

## 0.1.0-alpha.61

- Added: the evaluation commands `app:ai-agent:eval-tools`, `eval-suite`, `eval-selection`, `eval-recall`,
  `eval-tiers`, `eval-analyze`, `eval-eviction`, `eval-guard`, `eval-schedule-runs` on the shared base
  `AgentEvalConsoleCommand` (scope options `--agentSpaceId` and the application's scope option, `--ignore-budget`,
  result files in the configured results folder, child processes on the suite schedule with resource lanes, stop on
  the first signal or a `STOP` file). An application subclasses a command (repeating its `#[AsCommand]` name) where it
  names its own scope, fixtures or texts.
- Added: `AgentEvalSuitePlanService::findFixtureAt()`, `findFixtureFilesAt()`, `findFixturePath()`,
  `getSuiteDefinitions()`, `createTask()`, `createPlanOptions()`; `AgentEvalResultFilesService::writeResultDocument()`
  and `writeLooseRunFile()`; `AgentEvalConsoleCommand::requestStop()`; `AgentEvalRunHooksService::findBillingEntityOfScope()`
  and `attachNewScheduleToScope()`; the configuration keys `AI.evalSuite.fixturePaths` and `AI.evalSuite.suites`
  (both empty in the package, which ships no fixtures). A host that replaces `evalSuite.php` adds the two keys.
- **Breaking** for a host that calls them: `AgentEvalSuiteRunsService::recordSuiteRun()`,
  `AgentEvalSuiteRun::forFinishedRun()` and `applyFinishedRun()` take `AgentEvalStoredRunOptions` instead of an array,
  and `AgentEvalSuiteRun::getRunOptions()` returns it (`toArray()` gives the former array).
- **Breaking:** `AgentEvalRunOutcome::recordEvictionTurns(array)` is replaced by
  `recordEvictionTurnSet(AgentEvalEvictionTurns)`, without a forwarding method; the reader `getEvictionTurns()` stays
  as a deprecated array reader beside `getEvictionTurnSet()`.
- Changed: `app:ai-agent:run-report` prints two notes below the run table when they apply
  (`<run>: decision cost not read: <exception class>`, `<n> log file(s) could not be read and was/were skipped`);
  `AIConversationRunReportModelCost::forReadFailure()` keeps the class of a failed usage-log read.
- Changed: a suite-format result file written with message traces requested keeps the rows' `messages`
  (`AgentEvalRunSummary::toArray(true)`); a summary file never carries them.

## 0.1.0-alpha.60

- A node class names former node types that stored trees still carry in `ComposedViewNode::LEGACY_NODE_TYPES`
  (default none): `ComposedViewNodeClasses::getNodeClassForNodeType()` resolves them to the class, so the tree
  reader no longer drops a stored node of a renamed type (`unknown node type`). They are no registered node type:
  the kit spec, the node schema export and `getNodeTypes()` name `NODE_TYPE` only. One former type named by two
  classes is a build error; a former type that is a current `NODE_TYPE` stays the current class's. An application
  that renamed `VideoCard` to `VideoWidget` declares `LEGACY_NODE_TYPES = ['VideoCard']` on its node class.

## 0.1.0-alpha.59

- The video and map tiles carry widget names: the node type `VideoCard` is `VideoWidget` (folder
  `kit/components/media/video-widget/`, `video-widget-values.ts`, preview fixtures `youtube-video-widget*` in
  `video-widget.preview-fixtures.json`), `MapPointCard` is `MapPointWidget`. Stored trees with the node type
  `VideoCard` still render (as `VideoWidget`); the old fixtures export path stays for one release.
- Test ids: `video-card…` → `video-widget…`, `map-point-card…` → `map-point-widget…`.

## 0.1.0-alpha.58

- The evaluation suite's parts ship in the module: the suite objects (`AgentEvalSuiteTask(s)`,
  `AgentEvalSuiteSchedule`, `AgentEvalCaseRow(s)`, `AgentEvalRunSummary`, `AgentEvalBaselineChoice` /
  `AgentEvalBaselineComparison`, `AgentEvalSuiteRecord`, …) with the planning service `AgentEvalSuitePlanService`,
  the result files `AgentEvalResultFilesService` (results folder `AI.evalSuite.resultsDirectory`, default
  `var/agent-evals`; baseline read; retention sweep), the run report `AIConversationRunReportService` and the command
  `app:ai-agent:run-report`. New config file `config/app/AI/evalSuite.php`.
- Two new tables: `AgentEvalSuiteRuns` and `AgentEvalSuiteCases` (entities `AgentEvalSuiteRun`, `AgentEvalSuiteCase`;
  with a table prefix e.g. `EntityAgentEvalSuiteRuns`). An admin with access to all resources reads every row, every
  other account none. A host that already has these tables keeps them: the columns are the same.
- Two new tables need their DDL in a host (schema diff): `AgentEvalSuiteRuns`, `AgentEvalSuiteCases`.

## 0.1.0-alpha.57

- The task of a sub-agent (`DelegationSubAgentRecord::$task`, `DelegateToolArguments::$task`,
  `AgentSubAgentRequest::$task`) is typed as its three concrete classes
  (`AgentDelegationAgentTask|AgentDelegationToolRunTask|AgentDelegationAwaitedRunTask`) instead of the abstract
  `AgentDelegationTask`: the API documents describe each shape (`oneOf`), so generated client models have their
  fields. `objectType` picks the class, as before; the task factories return the same union.

## 0.1.0-alpha.56

- Append-only loading: the decision model's preload on a conversation's first row is no part of the first epoch's
  base set (`LoadedCapabilities::withoutSkillsLoadedBySource()`): the turn's first model call appends it behind the
  `load_skills` call and its result of 0.1.0-alpha.55, with its `additional_tools` item and its instructions — the
  shape of the model's own load. The base prefix (prompt and base tools) is the same for every new conversation,
  whatever the preload picked. A structural or plan-item load on row 0 stays in the base set. A conversation already
  running appends such a skill once on its next call (one cache miss).

## 0.1.0-alpha.55

- Append-only loading: skills the platform loaded before the turn's first model call (a preload: decision model, plan
  item, structural) are appended behind a `load_skills` call and its result — the shape of the model's own load —
  in front of the item that carries their tools and instructions. Seen only as instructions, a preloaded skill was
  loaded again as the model's first call. Recorded in `RequestSnapshot::$appendedPreloadLoadCallSkillNames`,
  re-rendered byte for byte by the later calls of the epoch (call id `call_preload_<row index>`); the result text is
  `AIConversationMessage::LOAD_SKILLS_RESULT_LOADED`. The system-prompt swap is unchanged.
- A tool's `@example {}` of its argument set goes out as `"examples":[{}]`, no longer `[[]]`.

## 0.1.0-alpha.54

- A `load_skills` call the step held back (append-only loading: refused with the held-back text, never run) is no
  skill load of the turn: the prose answer after it is a reply, no longer nudged as a stall
  (`AIConversationTurnMessages::hasSkillOrToolLoadCall()`).

## 0.1.0-alpha.53

- "Card" names of conversation elements become "widget" names; the old exports stay as deprecated aliases for one
  release: `CanvasWidgetCard` → `CanvasLauncherWidget` (`CanvasWidgetCardProps` / `CanvasWidgetCardCanvas` →
  `CanvasLauncherWidgetProps` / `CanvasLauncherWidgetCanvas`), `ConversationErrorCard` → `ConversationErrorWidget`
  (`…Props`), `CardFooter` → `WidgetFooter`; internal: `ConversationSuggestionCard`, `ConversationIntroCard`,
  `ConversationMessageInputAttachmentPreviewCard` → `…Widget`, `EntityMentionCard` → `EntityMentionWidgetBody`.
- The canvas origin `cardClick` is `widgetClick`; `cardClick` (`LEGACY_CARD_CLICK_ORIGIN`) still opens like it.
- Test id `writing-draft-widget-card` → `writing-draft-widget`. `VideoCard`, `MapPointCard` (tiles inside a widget)
  and their test ids stay.
- The npm package of 0.1.0-alpha.52 was not published (its tag carried the renamed files without the import
  updates); this release carries 0.1.0-alpha.52's change too.

## 0.1.0-alpha.52

- The driver's and the judge's model calls of a judged run (`AgentEvalJudgedRunService::callModel()`) send the
  harness system prompt and the prompt as the one message — none of the platform's sections of an agent call (owner
  presence, skill catalog, memories, product, clock); `buildHarnessModelInput()` builds it.

## 0.1.0-alpha.51

- After a model step that only repeated `load_skills` (every call loaded nothing new), `load_skills` is held back for
  the ONE next model call; the tool choice stays the step's. Under the system-prompt swap that call sends the tools
  without `load_skills`; under append-only loading the tools stay on the wire byte for byte and a `load_skills` call is
  refused with the held-back text. The call after it offers `load_skills` again
  (`AIConversationTurnMessages::hasNewestModelStepOnlyRepeatedSkillLoads()`, trace `turn.step.skillLoadsHeldBack`).
- The widget-image renderer reads the capture read path through `fetch` like through axios: a GET without body, with
  the capture token, without the page's credentials, `debug` and `noCache`; anything else on that path fails the
  capture (`WIDGET_HYDRATION_FAILED`). A widget whose client uses `fetch` renders live.

## 0.1.0-alpha.50

- A model step that only repeated `load_skills` leaves the wire only when a newer such step exists: the NEWEST one
  stays, so the next step reads its answer ("Already loaded … call them"); with it removed the model saw nearly the
  same input and made the same call again.
- A `load_skills` name that is no skill: when it equals ONE catalog name once its dots and its case are ignored, that
  skill loads and the answer starts `Loaded <name> (you wrote "<given>").`; a call that still named a name that is no
  skill (`ToolCall::$loadSkillsCallNamedNoSkill`) is no repeated load and stays on the wire, and the `[SIGNAL:skills]`
  tail line names only skills that are loaded.
- The stall text after a prose answer that followed a skill load: when the loaded skill itself says the request takes
  no tool, the prose answer was right; otherwise call the tool. The text after an empty step is unchanged.
- The checked-stop bounce names the items whose result is text in the answer in their own group ("Write that text in
  the answer you give now — the platform closes them from it; never tick them.") and no longer under "Items you tick"
  (`TaskPlanItems::getOwedOpenAnswerTextItemTitleLines()`, `getOwedOpenItemTitleLines(..., $includesAnswerTextItems)`); its closing
  sentence then says the answer is accepted and such an item stays open when its text is missing.
- The platform's ONE_INSTRUCTION consent check of a refused call names the call: `requestedToolName` and
  `requestedToolSummary` in the payload, and the approval prompt judges consent to THAT call. An application with its
  own copy of `AI/Mandates/ApprovalCheck.md` adds the line.

## 0.1.0-alpha.49

- The judged run of an eval case moves into the package: `AgentEvalJudgedRunService` (extends
  `AgentEvalRunnerService`) — `runSim()` / `runSimWithRestore()` (a driver model plays the owner after the opening
  prompt and the case's scripted follow-ups, a judge model returns the verdict; the restore bracket around the run),
  `runCompactionTreeEval()` (a long conversation whose compaction tree is judged; a stored run reads the stored tree),
  `callModel()` (a plain completion in `ENVELOPE.AI.AGENT.EVALUATION`, booked as `AI.AGENT.SIMULATE.OWNER` or
  `AI.AGENT.JUDGE.EVALUATION`), `judgeVerdict()` (an unparseable answer is asked once more; a cut-off verdict is judged
  once more, a second cut-off is `ERROR`), the owner-visible transcript and the judge's trace
  (`AgentEvalJudgeTraceMessageLines`, the audit blocks, `AgentEvalRunCounts`). Override points with neutral defaults:
  `applyCaseFixtures()`, `buildHostEndStateTextForJudge()`, `buildTextOfHostWidgetShownToOwner()`,
  `applyHostSectionsToVerdictPrompt()`, `isHostOwnerReplyRow()` and the texts `getEmptyDriverReplyText()`,
  `getEmptyCompactionTreeDriverReplyText()`, `getDefaultCompactionTreeRubricText()`,
  `getTruncatedTwiceVerdictReasons()`; default models `getDefaultJudgeModelName()` / `getDefaultDriverModelName()`.
- Objects of the judged run: `AgentEvalSimCase`, `AgentEvalJudgeVerdict`, `AgentEvalRunCounts` (stored count key
  `toolWidgets`), `AgentEvalSimRunResult`, `AgentEvalCompactionTreeRunResult`, `AgentEvalJudgedRunOptions`,
  `AgentEvalRestoreBracket`.
- Four prompt files under `config/app/AI/Prompts/AI/Agent/Evaluation/` (`Driver.md`, `Verdict.md`,
  `CompactionTreeDriver.md`, `CompactionTreeVerdict.md`) named by `AgentAIPromptNames::APP_AI_AGENT_EVALUATION_*`; an
  application replaces a file whole.
- `AgentEvalRunnerService`: the restore bracket is split into `openRestoreBracket()` / `closeRestoreBracket()`
  (`runWithRestore()` unchanged), `assembleConversation()` is taken out of `buildConversation()`, and the follow-up
  owner message is written by `appendOwnerMessage()`, which on a stored conversation also stamps the inbound activity
  (`recordInboundActivityIfPersisted()`).
- The observability skill names the judged run (reference `building-evaluation-in-the-host.md`, § The judged run).
- The two run results (`AgentEvalSimRunResult`, `AgentEvalCompactionTreeRunResult`) are read through their getters; they
  have no array form.

## 0.1.0-alpha.48

- Tick rules: the sentence that a question to the owner is never an answer-text item stands on its own after the
  `inAnswer` passage; inserted before "mark it", it read as an order to mark the question item.

## 0.1.0-alpha.47

- The model's takeover load of a preloaded skill names the skills and their tools ("Skills loaded: <names>. Their
  tools are in your tool list — <tools>. Call the one you need next."); after it nothing new arrives on the wire, and a
  bare "loaded" made the model load again. The `[SIGNAL:skills]` line after a repeated load names the tools too.
- An open `inAnswer` leaf behind a leaf that is still open says so on its plan line
  (`TaskPlanItem::ANSWER_TEXT_AFTER_OPEN_ITEMS_MARK`: written by the answer of the turn that finished the items before
  it); the answer step after an owner question names only the items whose line says "write it in the answer of this
  turn"; the tick rules say a question to the owner is never such an item and that its answer comes after the items
  before it. A draft of part 3 was written while part 2 still waited for the owner.

## 0.1.0-alpha.46

- One evaluated run of one eval case moves into the package: `AgentEvalRunnerService` (single and follow-up turns,
  purpose, persistence, reload, restore, state check, teardown, applicability, eviction trajectory, recall seed, trace)
  with `AgentEvalRunHooksService` (13 hooks, neutral defaults), the case, scope, options, outcome, expectation,
  figures, restore plan, harness tool calls (`AgentEvalHarnessToolCalls`), extractions
  (`AgentEvalToolResultExtractions`), applicability (`AgentEvalNotApplicableReasons`) and
  `AgentEvalPreconditionNotEstablishedException`; `TaskPlanSize::fromMessagesOfConversation()`. The run applies the
  case's tool block itself for every caller; the state check lifts it for its read and cleanup; a case file's message
  trace no longer carries the conversation back-reference; the tool-message failure text says "widget".
- Turn-event subjects as constants: `AIConversationTurnEvent::SUBJECT_PLAN_RETIREMENT`, `SUBJECT_SKILL_PRELOAD_RERANK`.
- `load_skills` for a skill only the platform preloaded, asked by the model for the first time, answers "Skills
  loaded; their tools are now available." and the model takes the skill over (`source` model); "Already loaded" to
  that first own load made the model ask again and again. Repeats after that are answered as before.
- An `inAnswer` leaf that a turn's answer did not close (the turn ended on the owner's question, or an earlier leaf
  was open) records `answerTextHeldOpenAtMessageIndex`: its plan line says an earlier answer may already have given the
  text, and the model's done tick is accepted instead of a second copy. The tick rules say so.

## 0.1.0-alpha.45

- A model step that only repeated `load_skills` for skills already loaded is not replayed to the model: its call and
  result rows leave the wire (`ArgusAIAgentConversation::withoutStepsThatOnlyRepeatedSkillLoads()`; the stored rows
  stay; a prose head stays; a step with any other call stays; kept under the server-state wire), and the next step's
  tail says `[SIGNAL:skills] <skill> is loaded — its tools are in your tool list now: call the tool.` The model
  repeated its own freshest pattern instead of calling the loaded tool (21 of 1,237 runs loaded ≥ 3 times). The
  tools and the system content are unchanged.

## 0.1.0-alpha.44

- An `inAnswer` plan item is not closed by the answer of a turn that ends on the model's question to the owner (a
  completed `askOwner` with no later call but plan bookkeeping): it stays open and a later answer closes it. The
  answer that asked "go on with the drafts?" closed drafts never written. The tick rules say so.
- A plan the platform's turn-end close finishes retires like one the model's ticks finished: the owner's next message
  reopens it (keep the finished items by their keys) instead of being told to drop its items.
- The plan directive asks again for variants and sub-steps with their own result as subtasks of a part (and never
  an item or a subtask for loading a skill or another preparatory call).
- `[SIGNAL:clock]` also names this month and last month with their first and last day; the recorded-run comparison
  normalizes their month names.

## 0.1.0-alpha.43

- `inAnswer` plan items: the open line says the text belongs in this turn's answer (`TaskPlanItem::ANSWER_TEXT_MARK`);
  the answer step after a recorded owner question asks for the text of every such item; and the turn-end closer
  closes one only when no leaf before it in plan order is still open — an answer that asked the owner about an
  earlier part closed a draft it never carried.
- Owner-consent decision (`owner_explicitly_agreed_afterwards`): a wish in the same line about something the step does
  not change ("yes, go ahead — and the opening hours stay as they are") leaves the yes standing; what refuses is a yes
  that depends on something, moves to a later time, covers only part of this step, or keeps part of what the step
  changes. A yes with such a wish was read as a condition and the owner was asked again.

## 0.1.0-alpha.42

- The module ships eleven more console commands as bases an application subclasses under the same name: the chat
  (`app:ai-agent:chat`) and the full-screen chat (`app:ai-agent:chat-tui`, with the suggested `php-tui/php-tui`), the
  conversation inspector (`app:ai-agent:inspect`), the reaper (`app:ai-agent:reap`), the owed-turn recovery
  (`app:ai-conversation:deliver-owed-reports-and-resume-owed-turns`), the schedule state sweep
  (`app:ai-schedule:close-for-inactive-agent-spaces`; an application keeps an old name as an alias with
  `name: '<package name>|<old name>'`), the decision probe (`app:ai-agent:jev-probe`), the scorecards command
  (`app:ai-conversation:scorecards`), the MCP documentation and cache commands (`app:mcp:documentation`,
  `app:mcp:clear-cache`) and the node-schema export (`app:ai:composed-view:export-node-schema`).
  `MCPPackage::buildDocumentation()` takes `$noCache` like the bundle, and `clearDocumentationCache()` clears one
  package's documentation; the scorecards service selects conversations (`findConversationIdsForSelection()`).
- The skill templates of the sweep, owed-work and reaper commands are gone (the package ships the commands); the cron
  sample names the package commands.
- Removed: `ComposedViewNodeSchema::SCHEMA_FILE_RELATIVE_PATH` (an application's frontend path; nothing read it). The
  export command uses `ComposedViewNodeSchemaFilePaths::MODULE_SCHEMA_FILE_RELATIVE_PATH`.

## 0.1.0-alpha.41

- `update_task_plan` items take `inAnswer` (boolean): an item whose result is text in the answer (a draft, a summary)
  gets the delivery gate — the model's tick is not applied before the answer, and the platform closes the leaf from the
  turn's owner-visible answer (`TaskPlanItem::markResultIsTextInTheAnswer()`; model-made leaves only, never seeded
  items or containers). The tick rules and the plan directive say so.
- A container whose subtasks are all closed and none of them done takes its blocker's state: it renders `[✗ blocked: …]`
  and counts blocked, never ✓ (`TaskPlanItem::findBlockerOfClosedContainer()`); a part whose only subtask was blocked
  showed as done while nothing was produced.
- The plan directive (`AgentPlanDynamicsDecision`, and the base prompt's plan rule): one item per part the owner named;
  a subtask only for a separate result inside that part, never for loading a skill or any other preparatory call.
- `[SIGNAL:answer-step]` after an owner question recorded in this turn also names what the reads of the turn ask the
  answer to carry (the points they list, a ready widget block).

## 0.1.0-alpha.40

- `[SIGNAL:answer-step]` after an owner question recorded in this turn: first what the question's own tool result asks
  to stand in the text (a draft the question approves: every line of it), then the results of the closed plan items.
  The model wrote only the results, and the owner approved a draft that was never shown.
- Reply language of a FIRST owner message: inconclusive (the configured language applies) unless it holds two words
  written in lower case — names, brands and places with a preposition ("<Brand>, in Berlin.") were read as English
  with full confidence. A text without cased letters counts its tokens as before.

## 0.1.0-alpha.39

- A write the owner-consent check held (`OwnerConsentsService::reserveOwnerConsentForStep()` NOT_RESERVED) is marked on
  the call (`AgentToolCallProvenance::$isWriteHeldForOwnerConsent` → `ToolCall::$wasHeldForOwnerConsent`). The answer
  contract no longer lists it under "Completed so far in this turn" (its "nothing was changed" result came back
  COMPLETED); it names it under its own obligation: "Held for the owner's confirmation in this turn (nothing was
  changed): <tools>. Your final answer MUST ask the owner for that confirmation, as a question of its own".

## 0.1.0-alpha.38

- The search across conversations leaves out every sub-agent's conversation (`delegatedFromMessageId` set): a child
  of an eval run carries no eval mark of its own and answered as the owner's chat; what a sub-agent found reached its
  parent as a notification.
- The conversation list (the summary reads behind the session list) leaves out what the search leaves out: eval runs
  (unless they hold seeded history), schedule runs and conversations a schedule started.
- A tool with `MCPToolReceivesCurrentConversationId` always gets the calling conversation's id — a value the model wrote
  (`0`) no longer wins — and the agent loop's schema no longer offers the argument. A conversation without an id keeps
  the call's value.
- Checked-stop bounce: the discarded answer's content is to be written again in full, not a line saying it exists
  (`AgentCheckedStopPolicy::buildCheckedStopBounceText()`).
- Task plan update: after `Dropped: …` the result says that a dropped item's work is not delivered and that an item the
  owner did not cancel is added back and worked.
- `ContextRetentionSettingsOptionsTrait` can be reflected (a debug-mode container build failed with "Cannot access
  trait constant self::OPTION_UNLOAD_GRANULARITY directly").

## 0.1.0-alpha.37

- A sub-agent's result reaches the parent whole up to 8,000 characters (`DelegationRunEndNotification::VERDICT_MAX_LENGTH`,
  was 4,000): measured results of research sub-agents were 3,200–7,000 characters, and a cut one cost the parent a
  `check_delegations` call that read the whole result again on a grown context. Longer results are still cut with the
  pointer to `check_delegations`.
- Sub-agent directive (`SubAgentDirective.md`): a sub-agent is told that the main conversation is handed the first
  8,000 characters (about 1,000 words) of its result at once and reads the rest only with a further call — keep the
  result within that length, the findings first. Both numbers come from the constant (`{%VERDICT_MAX_LENGTH%}`,
  `{%VERDICT_MAX_WORDS%}`).

## 0.1.0-alpha.36

- `delegate` takes `parallelTasks`: ONE call starts one sub-agent per item (each item `label` and `task` +
  `skill_names` or `toolName` + `toolArguments`). The call's row carries the first item; every further item gets a
  `delegate` row of its own right after it, with its own record, number, deadline and run-end notification. Each item
  passes the model's guards on its own (a refused item fails its own row only); async, the children are admitted
  together once every row exists. A one-item list is the single form. Models emitted several `delegate` calls one
  response at a time despite the texts; an array argument is filled in one call.
- The `delegate` description, the `parallelTasks` description, the call row's answer line naming the other items and
  the per-item rejection carry the agreed wording; `Agentic.md` rule 3 says "ONE `delegate` call whose `parallelTasks`
  holds one item per sub-agent".

## 0.1.0-alpha.35

- `[SIGNAL:answer-step]` after a platform-written widget that ends the purpose: the text the last tool result asks for —
  every part it lists, in its order (the closing line alone dropped the owed sentences the result listed first).
- `[SIGNAL:answer-step]` after an owner question recorded in this turn (`askOwner`): a fourth wording — the results of
  the plan items closed in the turn, never the question again (the question was repeated as the whole answer).
- Mandate approval check: the payload names `currentWeekday` and `requestedValidUntilWeekday` on the space's clock
  (`AgentClock::formatWeekday()`); the prompt `ApprovalCheck.md` uses them for periods named by a weekday or a week and
  approves a window that matches one of two honest readings.

## 0.1.0-alpha.34

- `send_owner_report`: a `REPORT` declared before the report is refused while the task plan holds open items the model
  ticks (a plan this turn touched or a work-signal turn; once per turn), naming them. The step after an accepted
  `REPORT` has no tools, so the checked stop discarded the report written there and the report reached the chat twice.

## 0.1.0-alpha.33

- Tool-result budget: a result of a tool declaring `MCPToolResultIsNeverStubbedByTheBudget` no longer counts against the
  budget (`AIConversation::resolveToolResultRetention()`). Two page reads and a web search filled a 16k budget and the
  2k summary of the same round was stubbed; the stub asked to re-call the tool, and the model did.

## 0.1.0-alpha.32

- A structured tool result (a response DTO without markdown rendering, a bare domain object) now hands the model its
  platform note (`MCPToolResponsePlatformNoteProvider`) and its dictated widget type
  (`MCPToolResponseDictatedWidgetTypeProvider`); only a markdown-rendered result did. A search DTO, which must stay
  structured for `groupsFromToolCallId`, can name its call id in the note.

## 0.1.0-alpha.31

- `ConversationSearchResults` widget description (model-facing `.md`): the agent names the search's tool call in
  `groupsFromToolCallId` instead of copying the groups; the payload example shows what the agent writes and what the
  widget receives after the platform filled it.

## 0.1.0-alpha.30

- `ConversationSearchResults`: a block may name the search's tool call in `groupsFromToolCallId` instead of carrying
  `groups`; when the row is stored the platform writes the `groups` (and an empty `query`) of that call's stored
  structured result into the block (`ComposedViewBindingResolutionService::fillConversationSearchResultsGroupsOfRow()`,
  the hook and lookup of `$from`). The model no longer copies kilobytes of JSON (a copied block lost a bracket and was
  invalid). The search tool must return a structured result with a top-level `groups` list.

## 0.1.0-alpha.29

- `[SIGNAL:clock]` also names yesterday, tomorrow, this week and last week as dates of the space's zone (weeks from
  `AgentModelInput::FIRST_WEEKDAY_OF_THE_WEEK`, Monday; an application redeclares it): models computed "tomorrow" as the
  day after and read "last week" as the rolling seven days. The recorded-run normalization covers the new dates.
- `[SIGNAL:answer-content]`: a still-open part of the request — "a question is answered by the read that answers it, an
  order by the call that carries it out — a question is never an order to write" (it said "make its call now", read as
  an order to call the remaining write tool).
- Web: the polling spec of `AgentChat` no longer races its 150 ms answer delay under load (800 ms).
- `load_skills` and `load_tool` descriptions: "callable again at any step" is replaced by "A skill already loaded is
  never loaded again — its tools are in your tool list: call them." / "A tool already in your tool list is never loaded
  again — call it." (static text, the cached prefix stays stable across turns).
- A later repeated `load_skills` of a turn (the one followed by the step without tools) is answered with the loaded
  skills and their tools (`LoadSkillsTool::buildResultOfRepeatedCallBeforeAStepWithoutTools()`) instead of the generic
  repeat text about the work being done and the next plan item.

## 0.1.0-alpha.28

- The search across an account's conversations answers from the owner's dialogue only, and decides it INSIDE its
  three queries (message vectors, compaction nodes, keyword) instead of after them: an eval run without seeded history,
  a conversation whose own or root purpose is customer-hidden or `Schedule.Run`, and a conversation whose own or root
  initiator type is `SCHEDULE` are neither read for a distance nor ranked nor given an over-fetch place
  (`DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()`). New host lists:
  `AIConversationPurpose::PURPOSE_NAMES_LEFT_OUT_OF_THE_SEARCH_ACROSS_CONVERSATIONS` and
  `AIConversation::INITIATOR_TYPES_LEFT_OUT_OF_THE_SEARCH_ACROSS_CONVERSATIONS`. Before, scheduled runs were searched
  and the excluded rows took the over-fetch places of the owner's messages. Requires `mgamadeus/ddd` ^3.33.0
  (`JSON_FIELD_TEXT` in DQL on MariaDB).

## 0.1.0-alpha.27

- npm: `AgentsStateAction` carries the index signature of redux 5's `UnknownAction`, so a redux 5 / react-redux 9 host
  store that registers `WidgetHydrationReducer` stays assignable to `Store<any, UnknownAction>` (before: "Index
  signature for type 'string' is missing in type 'AgentsStateAction'" at every `<Provider store>`).

## 0.1.0-alpha.26

- `[SIGNAL:answer-step]`: a third wording for the text-only step after a platform-written widget that ends the purpose
  — the closing text the last tool result asks for, no recap of the widget and no list of completed steps; the "never
  a report" sentence is absent there (`AgentModelInput::buildAnswerStepTailHint()`, under the same condition as the
  absent answer contract, `hasPlatformWrittenWidgetThatEndsThePurposeAfterPosition()` from the owner's newest input,
  `findNewestOwnerInputPosition()`). The budget closing step keeps its own wording when both apply; every other forced
  step keeps the default wording byte for byte.
- The host's builders read fresh: the docblocks of `AgentBaseSystemPromptCacheService::resolveAgentSpaceContext()` and
  `AgentSpacesService::buildAgentSpaceContextPromptSegment()` and the skills (stable prefix, host duties 7a) state that
  a builder the inputs version makes run again reads the host's records at that moment, never an object loaded before
  the write — else the old text is cached under the new version for the TTL.
- npm: `CUSTOM_VISUALIZATION_SANDBOX_CONFIG` and `resolveCustomVisualizationFrameUrl` are exported from
  `@mgamadeus/ddd-agents/widgets`, so a host can serve the sandbox frame from another site.

## 0.1.0-alpha.25

- Task plan: a leaf that asks for a tool call AND a rendered widget closes in the completed-call pass when the tool
  made the platform write that widget while the call ran
  (`TaskPlanItemPlatformCloser::closeWhenCompletedCallAndWrittenWidgetProveDone()`, read by
  `TaskPlanItems::closeLeavesProvenByCompletedCall()`), under the turn-end conditions; the plan note on the tool result
  names it. A leaf whose widget the model writes itself, a widget the owner answers and a leaf that waits for an answer
  text to the owner stay open until the turn end as before. The completed-call closings still never read the locked
  gate tools (`TaskPlanEvidence::withoutEntitlementLocks()`): the call that just completed meets the tool gate.
- Answer contract: `AgentModelInput::completedWritesAnswerContractHint()` is null once a row the platform wrote during a
  tool call after the owner's newest input holds a widget of a type that ends the conversation's purpose
  (`hasPlatformWrittenWidgetThatEndsThePurposeAfterPosition()`, `AgentModelInput::$widgetTypesThatEndThePurpose`, set by
  `AIConversation::putDirectivesIntoContext()` from `AIConversationPurpose::getWidgetTypesThatEndThisPurpose()`; empty
  for a delegation child). A turn without that widget, a widget of another type and a widget block in the agent's own
  text keep the contract.

## 0.1.0-alpha.24

- Final refusals: `MCPToolResponse::finalRefusal()` marks a refusal the same arguments meet again (missing feature
  flags or account rights, an ineligible scope, a space the account may not use, a mandate a sub-agent or a scheduled
  run cannot obtain); it travels as `ToolResult::$refusalIsFinal` (recorded runs keep it) and
  `ToolCall::$wasRefusedAsFinal` (`isRefusedAsFinal()`; true or null, so a stored call carries the key only when true).
  The recorded-run comparison leaves `wasRefusedAsFinal` out of a replayed call while the recording does not hold it
  (`AgentRecordedRunComparison::TOOL_CALL_KEYS_ADDED_AFTER_RECORDINGS`).
- Repeat after a final refusal: every identical write after a final refusal in the same turn — the second, third and
  every later call, with a gate kind or without one — does not run; the dispatch decides it before the repeat guard
  (`AgentRepeatedToolCallCheck::findFinalRefusalOfTheSameWriteInTurn()`), answers it with the refusal the first call met
  (`buildRepeatAfterFinalRefusalCorrective()`), stores it FAILED with `wasRefusedAsDuplicate` and `wasRefusedAsFinal`,
  and the next step runs without tools. The quoted refusal is cut at a sentence end at or below
  `MAX_QUOTED_FINAL_REFUSAL_CHARS` (1000, above the longest refusal the package writes; `cutAtSentenceEnd()`). A signal
  row of any source or a completed write between the refusal and the repeat lets the repeat run. A forked call keeps
  the flag its child stored; a DELETE rewritten to "already completed" keeps no final refusal, inline and forked.
- `#[MCPToolRequiresOwnerWordsAsEvidence]`: a tool judged on the owner's own words is never offered to a delegated run
  (`AIConversation::findToolNamesLeftOutOfADelegatedRun()`, part of `findBlockedToolNamesOfConversationTree()`, which the
  offer and the append-only tool set read; the `load_tool` sub-skill tools are filtered by the same names,
  `LoadableSubSkillTools::withoutToolNames()`). A call of it by name in a delegated run is refused finally before it
  executes (`AgentToolCallDispatchService::buildRefusalOfToolLeftOutOfADelegatedRun()`; the refusal tells the sub-agent
  to finish the rest of its task and name the open step), and the fork admission does not fork it. A `delegate` tool
  run of it is refused (`DelegationSubAgentRefusal::forToolRequiringOwnerWords()`, with its own text when the
  delegating conversation is itself a delegated run). `AgentMandatesMCPPackage::grantMandate` declares it; a host that
  redeclares the grant tool repeats the attribute.
- `load_tool` and the tools a conversation is never offered: requested names that
  `findBlockedToolNamesOfConversationTree()` returns are taken out before anything is loaded or promoted — no sub-skill
  is loaded for them. A tool left out of a delegated run is answered with the dispatch's refusal text, a tool the
  purpose blocks with "Not available in this conversation: `<name>`. It cannot be loaded or called here; continue
  without it."; the other requested tools load as before.
- Task plan: the tick rules (plan header, `set_task_status` description, maintenance rules) put a stop the owner
  ordered first — the turn ends there and the open items stay open. The checked-stop bounce text names that stop: no
  item is worked, the final answer repeats what was said and names the items that stay open; otherwise the final
  answer reports every item.
- Skill catalog: `LoadSkillsTool::renderCatalogBlock()` takes the skills the same prompt build renders in its
  loaded-skills block and marks their lines `- <name> — LOADED, its tools are in your tool list — <description>`
  (`renderCatalogLineOfLoadedSkill()`), under a header that names the mark, the loaded-skills block and a skill
  announced as loaded later in the conversation (`CATALOG_HEADER`; under append-only loading a skill loaded inside the
  epoch is unmarked and announced by the appended item). Without such names the block is byte for byte as in
  alpha.23 (`CATALOG_HEADER_WITHOUT_LOADED_MARKS`). `AgentModelInput` passes the names exactly when it renders the
  loaded-skills block. Under the system-prompt swap a skill load therefore also changes the catalog lines of the
  skills it loads, inside the cached part before the loaded skills. The `load_skills` schema is unchanged.
- Message writes: `AIConversationMessagesService::openClaimFencedWrite()` locks the conversation row in every fenced
  write and compares the run token only when one is held; the parent's notification of a sub-agent run end
  (`AIConversationDelegationNotificationsService::notifyParentOfSubAgentRunEnd()`) is such a fenced write on the
  parent. A fenced write without a run claim (an inline console drive) and that notification do not fail with
  MariaDB error 1020 under `innodb_snapshot_isolation` when another session changes the conversation row after the
  write's snapshot. The inbound writers `persistInboundRowIndexSafe()` and `persistSignalWaitingForRunningTurn()` take
  the message index lock without that row lock. A continuation run with a deadline row
  (`AIConversationDelegationSpawnService::openContinuationRunOfRecord()`) locks the parent's conversation row before
  the `delegate` row (`AIConversationMessagesService::lockConversationRowOfStoredDelegateCall()`), the order of that
  notification: the deadline row's foreign key points at the parent's row, and with the `delegate` row locked first
  the continuation and the notification of the same sub-agent would end as a deadlock on both database engines.
- Repeat guard: `AIConversationToolCallHistory::countCallsWithSignature()` does not count a repeat the loop answered
  with an earlier final refusal — that call ran nothing, and counted it refused the identical call a later signal row
  lets run again.
- `update_task_plan`: an element that removes an item names it by key at any level of the call — no move rejection
  for it; a removal inside a subtree the call drops anyway is accepted and named once with that subtree; the seeded-item,
  repeated-key and "a container stays a container" rejections apply through it as before.
- npm package (`web/`): `./chat` exports `PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES` and `SIGNAL_SOURCES_THAT_OWE_NO_WORK`
  (the SIGNAL sources the message list shows as a call marker and the ones that never make a failed run retryable);
  `./renderer` exports `getWidgetClickSignalSources` and `isWidgetClickSignalSource` (the package's widget click
  sources plus `AgentsEnvironment.furtherWidgetClickSignalSources`). `public-api.json` declares the new names.
- `./client/testing` adds `simulateGoogleMapsAuthFailure` and `resetGoogleMapsAuthFailureForTests`: a spec or story
  makes the `Map` node act as if Google refused the Maps key, and resets the flag afterwards. Both act on the same
  module the map component reads; the entry imports no chunk it did not import before.
- The chart palette's documentation names the tokens it reads (`--agents-chart-01` … `--agents-chart-08`). No
  behaviour change.
- `./renderer` exports `composedViewTreeToWire`: the kept tree `readComposedViewTree` returns, in the wire form the
  backend writes for the block, so an app compares its own widgets' reading with its backend's.
- `./renderer` exports `readOpenEntityActionTarget(action, currentRow?)` and its result type `OpenEntityActionTarget`
  (entity type, entity id, agent space key): the entity an `openEntity` action opens, from the backend-resolved
  `entity` of the action or, for a row-bound action, of the row it fires in. A host's own `onOpenEntity` of
  `ComposedViewRenderer` reads the action with it.
- The root entry exports `getEntityDetailBody(entityType)`: the registered entity detail body of one entity type (the
  package's or an app's), or `undefined` when none is registered.
- `./preview` exports `EntityMentionAskFlowStory`: the "Ask about this" flow of `EntityMention` (the real ask button
  beside the real composer strip of the chat input) as a ready-made story body; `maxWidth` narrows it. `public-api.json` declares the new names of this release.
- `./client/testing`: `restore()` of `installWidgetHydrationStandIns` aborts and forgets the reads started through the
  stand-ins that have not settled. Before, a read left pending (`{ __pending: true }`) kept its hydration key in
  flight past the unmount and the restore, and the next mount of the same key, also with a fresh state store, stayed
  loading.
- `./contract` exports `buildChangedMessagesRequest(messages, pageSize)`: the request a live update reads (the highest
  loaded id, the lowest index that can still change, the page size), or `null` when nothing is loaded. A binding tests
  its own endpoint filter against the requests the chat sends.
- `./chat` exports `ConversationDeepLinkedWidget` and its props: the mount of one deep-linkable widget a page opens
  (`?agentWidget=`), with `openedByPage`, the entry's feature gate and the widget error boundary.
- `./client/testing` exports `storeOpenCanvas`, `readStoredCanvas`, `clearStoredCanvas` and the type
  `StoredCanvasPointer`: the pointer a conversation keeps in `sessionStorage` for its open canvas, written, read and
  cleared as the chat does.
- The package suite covers `readMapView` (aliases, dropped and capped points, the route line) and the message reads
  of `useConversationMessagePages` (a changed-tail read held while the open's newest page loads, dropped after a reset,
  retried as the newest page after a failure). No behaviour change.

## 0.1.0-alpha.23

- Chart legend markers: `radius` and `shape` are both set, so the peer range of ApexCharts (`^3.35`) type-checks and renders round markers before and after 3.45.
- npm package (`web/`): an application builds its screens on the published entries alone, without the package's
  source files. New entry `@mgamadeus/ddd-agents/provider` (the provider without the registrations and the
  stylesheet); the root entry and `./provider` also export the prop types of every replaceable component
  (`AgentsComponents`, `AgentsTextProps`, …). The existing entries export the components and helpers an application
  composes from: `./chat` (`CanvasPane`, `ConversationMessageList`, `ConversationMessageInput`, the message rows, the
  activity ticker), `./kit` (`ModelText`, `EmbeddedConversationWidget`, `ApexChart`, `useChartPalette`,
  `useNumberLocale`, the entity-detail body contract), `./renderer` (`ConversationWidgetRenderContext`,
  `ConversationWidgetActions`, the agent-space frame, header and hooks, the canvas anchor hooks and reducers, the render
  report signal, the deep-link allow-list, `unregisterWidgetHydrator`), `./widgets` (`WidgetLabel`, `CardFooter`,
  `DonePill`, the skeleton shapes, payload validation, the concept explainer parts), `./preview`
  (`mapFixtureToDeclaredAgentSpaceKeyFieldName`) and the root entry (the definition types and folder readers of the
  entity-detail and concept-explainer registrations, `ComposedViewDataSourceFetcher`). Internals stay unexported.
- `./client/testing` adds the stand-ins a spec uses instead of mocking package modules:
  `installWidgetHydrationStandIns` (hydration answered by data, a failure or a pending read) and
  `installTestConversationWidgets` (a registry of test widgets); both return an object whose `restore()` undoes them.
- Non-code files an application reads are published under `dist/files/` and exported one subpath per file, at their
  path below `src`: the widget documentation (`*.md`), every `*.preview-fixtures.json`, the widget contracts, the node
  schema (`renderer/widget-tree/composed-node-schema.json`), the sandbox frame page, the conversation tokens
  (`chat/_conversation-tokens.scss`) and three SCSS modules; the SCSS partials they import are published beside them.
  `exports` is the one list the build copies from.
- `scripts/check-package.mjs` fails the build when an export target is missing or outside `files`, when a built entry
  is no declared subpath, or when a built entry lacks a name `public-api.json` declares for it (the new file lists the
  values and types of every code subpath; `--write-public-api` rewrites it after a deliberate change).

## 0.1.0-alpha.22

- `#[MCPExposedFilterProperties]`: the executor reads the model's raw `filters` and `orderBy` strings before the
  arguments are hydrated, right after the eligibility gate and before the mandate gate
  (`MCPToolExecutorService::refuseRawQueryOptionArgumentsOutsideExposedFilterProperties()`). A property outside the
  tool's list is answered with the tool's allowed properties on the first call, also when the entity does not know
  the property or an `orderBy` entry is empty (named `(empty entry)` in the refusal). A `filters` string that does not
  parse or validate leaves the call to hydration, which reports the error as before; a filter inside `expand` is answered
  by hydration as before. The check on the hydrated request objects stays; both build their refusal in
  `refusePropertyNamesOutsideExposedFilterProperties()`. Tools without the attribute are unchanged.

## 0.1.0-alpha.21

- Release workflow: the npm publish step logs verbosely. No code change.

## 0.1.0-alpha.20

- `delegate`: a `toolName` written with the namespace of the model's function list (`functions.<tool>`) names the
  tool after it instead of being refused as not offered (`AgentDelegationToolRunTask::readToolNameFromArgumentItem()`,
  also used for `namesBothTaskShapes` and tool-result task requests). `functions.` alone names no tool. Every name
  without the prefix is read as before.

## 0.1.0-alpha.19

- Stall classification: text of a step the loop sent with tool choice `none` (the answer step after a refused repeat,
  an owner-gate refusal, a result that ends the purpose, the step before the budget closes) is no longer judged as
  "text after a skill load" and is delivered instead of nudged and discarded; the checks of a final text still run on
  it. `AgentStepToolChoice::letsTheModelCallTools()` / `offersWorkToolsToCall()`; trace
  `turn.stall.textOfStepWithoutToolsNotJudged`. Steps sent with tools are unchanged.

## 0.1.0-alpha.18

- The module ships its plain console commands (`DDD\Symfony\Commands\Agents\`, 20 with the mark command) and the
  chat line editor: schedule fire, compact-finalized, the two event purges, maintenance (snapshot strip, capability
  rewrite, embedding repair and backfill, environment backfill), diagnosis (diagnose, validate-conversation,
  cache-diff, activity-lines, tool-response-stats, skill-token-map, context-eviction-sim, compact, search-inspect) and
  the hidden child-process command `app:ai-agent:execute-tool-call`. A command runs on a schedule only from the cron
  line the host registers (`templates/crons.sh`).
- **Behaviour change:** `agentToolCallChildProcess.commandName` defaults to the module's
  `app:ai-agent:execute-tool-call`; `commandName: null` no longer disables forking — an application that declares a
  `consoleScript` now forks with the module's command; unset `consoleScript` to stay inline.
- The schedules service answers which skip an occurrence was (`isSkipReasonOf…()`), and every skip word is produced
  through `static::`.
- Cron rows: a host that registered the former template rows (`agent-schedules-fire`,
  `agent-conversations-finalize-idle`, `agent-events-purge`) keeps them until it deactivates them; `crons.sh` keeps
  `agent-schedules-fire` (an upsert switches its command) and names the split finalize and purge rows anew.
- Developer skills: the command list, the host duties, the cron list and the child-process contract follow the
  shipped commands; the templates for firing schedules, reducing finalized conversations and purging events are
  removed (the package commands replace them).
- Test kernel: the cache key is a fingerprint of path, time and size of every watched file.

## 0.1.0-alpha.17

- Package prompt defaults: the owner's formal or informal form of address is one rule in `Agentic.md` and
  `Character.md` (recorded with a tool only when the conversation offers one); the recall passage names no
  application skill.
- `AIConversations::getSentenceOnReadingASessionInFull()`: the default says which tool reads a session and what to pass.

## 0.1.0-alpha.16

- Task plan tick rules: an item whose read or call returned nothing usable is not done, it is blocked.
- Checked-stop bounce: when the owner asked to stop after a part and check back, the answer reports that part and ends
  with the one question; the later items stay open.
- Package prompt defaults: an answer without a widget withholds nothing; no promise to remember a personal statement;
  a limit on the text is counted before it is claimed (`Agentic.md`); the example question in "Drive" is described,
  not quoted (`Character.md`).

## 0.1.0-alpha.15

- A spec of the frontend writes its deeply nested JSON text directly: `JSON.stringify` exhausted the call stack on
  the CI runner and stopped the npm release of 0.1.0-alpha.14.

## 0.1.0-alpha.14

Composer only: the npm release of this version stopped at the specs (see 0.1.0-alpha.15).

- First pre-release of the frontend `@mgamadeus/ddd-agents` (npm, dist-tag `next`) from `web/`, released in lockstep
  with the Composer package: the agent chat, the widget renderer, the composed-view kit, the conversation client and
  the image render. Built with Vite, declarations from `tsc`; the package's own specs run in the package folder.
- Release workflow: a tag `vX.Y.Z` publishes `web/` on npm by trusted publishing with provenance; CI builds and tests
  `web/` on every push.

## 0.1.0-alpha.13

- **Host work required.** The code no longer names tools of an application. Five method attributes replace the name
  lists: `MCPToolReceivesCurrentConversationId`, `MCPToolWritesAgentMemoryOnly`,
  `MCPToolResultIsNeverStubbedByTheBudget`, `MCPToolShowsNoActivityLine`, `MCPToolSendsMessageToOwner`. A host
  declares them on its tools: without the declaration the conversation id is not filled in, a memory write neither
  runs inline beside forked calls nor refreshes the standing directives within a run, a research read is stubbed by
  the budget, the memory tool shows an activity line, and a send tool stays callable inside a scheduled run.
- Removed: `AIConversation::BUDGET_EXEMPT_TOOL_RESULT_NAMES`,
  `AgentToolCallForkJoinService::INLINE_WRITES_OF_CONVERSATION_STATE_ONLY`, the `blockedToolNames` line of
  `Purposes/Schedule/Run.md`.
- `AIConversationPurpose::getToolNamesBlockedByDeclaration()`: a purpose class blocks tools by what they declare. A
  purpose that inherits `Schedule.Run` keeps the block of send tools only when its class extends `ScheduleRunPurpose`.
- The prompt files `Agentic.md` and `Character.md`, the closing line of the earlier-sessions text
  (`AIConversations::getSentenceOnReadingASessionInFull()`, overridable) and the two catalog texts of the
  `ConversationSearchResults` widget name no tool of an optional skill. A host that binds such tools states them in its
  set class and in a subclass of the widget.
- The header of the skill catalogue says that the list names loaded skills too and that a loaded skill is not loaded
  again.

## 0.1.0-alpha.12

- A `load_skills` call that names no skill is answered with the loaded skills and their callable tools by name when
  both exist.
- The first model step of a turn whose repeated `load_skills` call the repeat guard answers, while tools of loaded
  skills are callable, is answered with those tools and no longer forces the tool-less step; the next repeated
  `load_skills` of the turn gets the generic corrective and the tool-less step as before.
- The note before the forced `send_owner_report` step asks for the outcome and names NOTHING_TO_REPORT first.

## 0.1.0-alpha.11

- Console commands: the package ships its first command, `app:ai-conversation:mark-finalized`, and the groundwork
  every later command builds on: the abstract `AgentConsoleCommand` (default account, whole-run rights lift, budget
  bypass by `--ignore-budget`, run-level usage envelope, space by `--agentSpaceId` or the application's own options;
  the tear-down runs each step once, also after a failure), `AgentConsoleProgressReporter`, `AgentEvalArmOptionsTrait`
  (every arm option needs a value) and `ContextRetentionSettingsOptionsTrait`. An application replaces a command with
  a subclass that repeats `#[AsCommand]` with the same name.
- Value objects `ContextRetentionSettingsOverride` and `CompactionSettingsOverride` (`applyTo()` returns a merged copy;
  a value that is no whole number, below the knob's minimum or too large is refused with
  `SettingsOverrideValueRefusedException`), `AgentEvalArms`, the interface `AgentRecordedRunSessionInterface`.
- `AgentSpacesService::getConsoleScopeOptions()` (an `AgentSpaceConsoleScopeOptions` set, empty by default) and
  `findAgentSpaceForConsoleScopeOptionValues()` (null by default): override points for naming a space on the console.
- `AgentAIUsageScope`: `ENVELOPE_AI_CONVERSATION_SEARCH`, `ENVELOPE_AI_AGENT_EVALUATION`, `AI_AGENT_SIMULATE_OWNER`,
  `AI_AGENT_JUDGE_EVALUATION`.
- Design-decision references of the context, autonomy and decisions-and-guards skills: six reasons now argue from the
  mechanism, and where a measurement decided they name what a host measures itself.

## 0.1.0-alpha.10

- The tool-less step after a refused identical write is forced only when the loop already refused that call once in
  the turn. Before, a repeat of a write that ran in the same turn paused the tools on its first refusal.

## 0.1.0-alpha.9

- A `done` / `not_applicable` tick on a criterion leaf the record parks (`blockedByOwnerStatement()`) is no longer
  applied: a leaf the platform already parked keeps its park, any other leaf takes the record's park now
  (`TaskPlanItem::adoptRecordParkInsteadOfTick()`, `isParkedByThePlatform()`). Behaviour change of the gate-table row
  G8 "a blocked verdict": it now reaches RECORD instead of G28.

## 0.1.0-alpha.8

Documentation only; no behaviour change.

- Context skill: a compaction node's `coveredTokens` is the model-counted footprint of its raw rows (a roll-up sums its
  children's); the per-model default threshold names `AIModelsService::defaultEffectiveContextTokensForWindow()`.
- Loop skill: the three answers to a tick that repeats an item's status, when such a call fails, what the all-no-op
  breaker counts, and that a later same-status tick with a note replaces the item's run-time note.
- Docblocks of `AIConversationCompactionNode::$coveredTokens` and `AgentTaskPlanTickOutcome::isAllAlreadyInStatus()`
  corrected; a comment no longer cites source line numbers.

## 0.1.0-alpha.7

Documentation only; no source class changes.

- The developer skills carry the remaining generic facts about the agent core (43 skill files extended); descriptions
  and the source-ownership manifest are unchanged.

## 0.1.0-alpha.6

Documentation only; no source class changes.

- Developer skills: the entry skill `ddd-module-agents-specialist` (install, wiring, host duties, configuration,
  folder → skill table, templates for the host's console commands, middlewares, `messenger.yaml` and crons) and eight
  topic skills `ddd-module-agents-{loop,context,skills-and-purposes,tools,widgets,autonomy,decisions-and-guards,observability}-specialist`.
  `references/source-ownership.tsv` of the entry skill names the owning skill of every file under `src/` and `config/`.
- Contract tests `tests/Contract/DeveloperSkill*Test.php`: skill format, source ownership, every named identifier
  exists, every PHP template passes the syntax check.
- `README.md` and `AGENTS.md` describe the current state (config defaults, the package's own suite, the `ddd` floor
  `^3.27.0`).

## 0.1.0-alpha.5

- A `delegate` call that names `toolName` is a tool run, also when it carries a `task` text beside it (the text is
  not read). Before, such a call was refused and the model ran the tool itself in the main conversation. Only a call
  with neither shape is refused.

## 0.1.0-alpha.4

- The answer contract names what the final answer contains, not that it is due: a part of the owner's request that
  is still open is worked first.
- The plan directives that ask for a plan are no longer sent once the turn changed the plan; the plan-creating
  directive names sub-steps and variants as subtasks; the direct band asks for every call the request needs.
- The result text of an unchanged plan resend orders no work: the next open item, or the answer when the owner asked
  to be asked first (`TaskPlan::buildUnchangedResendResultText()`).
- A load call the repeat guard answered counts as no load for the stall check.
- A turn's first model call names the skills loaded right now (`[SIGNAL:skills]`, tail entry kind `LOADED_SKILLS`).

## 0.1.0-alpha.3

- The grant result of a standing mandate (time window or unlimited) asks the model to tell the customer in one
  sentence what it may now do on its own, until when, and that a word from them stops it.
- System prompt: a plan item is `done` only when its result exists; a load, create or publish item whose call could
  not deliver is `blocked`. A blocker is reported together with the alternative that is available.

## 0.1.0-alpha.2

- The answer contract owes the outcomes of the writes since the owner's newest input: their text or, newer than it,
  their own signal (a widget submit, an action confirmation). Before, a turn started by a widget submit listed the
  writes of the previous turn again, and the model repeated that turn's whole answer.
- The doc comment of `CustomVisualizationConversationWidget::$script` names the package's sandbox global
  `window.AGENTS_VISUALIZATION`.

## 0.1.0-alpha.1

First pre-release. Requires `mgamadeus/ddd` ^3.27.0, `mgamadeus/ddd-ai` ^3.2.1, `mgamadeus/ddd-argus` ^1.3.2,
`mgamadeus/ddd-common-money` ^1.1.1, `erusev/parsedown` ^1.7.

First version of the module: the agentic loop on top of ddd-ai.

- Conversations, messages, agent runs and turns, the task plan, purposes, delegation to sub-agents, schedules,
  mandates, compaction, the decision calls and the supervisor, with their repositories for MariaDB and PostgreSQL.
- The agent space (`AgentSpace`): the work context a conversation, a schedule and a mandate belong to. An
  application derives it and references its own entities from it.
- Conversation widgets and the composed view: block syntax, the widget registry, the kit of composed nodes and the
  names an application declares for its own blocks (`Widgets/Syntax/WidgetBlockFieldNames`).
- The MCP / JSON-RPC wire DTOs and the tool executor under `DDD\Presentation\Mcp\`.
- What an application declares instead of the module: its names outside a conversation
  (`config/app/AI/agentApplicationNames.php`), its wording towards the model
  (`config/app/AI/agentApplicationWording.php`), its purposes, skills, tools and widgets.
- `AgentsModule` with the namespaces the module owns (`AgentsModule::OWNED_NAMESPACES`).
