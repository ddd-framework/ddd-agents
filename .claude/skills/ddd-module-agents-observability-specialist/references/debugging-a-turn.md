# Debugging a turn

**Reader:** host developer

Contents: request snapshots · the full payload and raw response · the reconstructed payload · the context composition · the prompt-cache diff · tool timings · the integrity report · the delegation tree · trace log lines · the reference kernel's request log · cleaning up debug payloads · full class names

What the model saw on each call, which tools it was offered, what it answered, and where the time went. Every
reader here is a service method or a value object of the package; the host wraps them in a console command or an
admin route. Why the model input looks the way it does: `ddd-module-agents-context-specialist`.

## Request snapshots

Every assistant row of a model call carries a `RequestSnapshot` in `AIConversationMessage::$requestSnapshot`
(also the loop's empty-turn nudge, so a stall is inspectable). Always stored, small:

| Field | What it tells |
|---|---|
| `modelName`, `reasoningEffort`, `wireApi` | the model, effort and wire API of the call |
| `sentAt`, `clockAt`, `timezoneIdentifier` | when it was sent, which "now" and which zone the model was told |
| `forceToolChoice` | the forced tool choice (`none` = a tool-less answer step), null = the model chose |
| `variants`, `skillSections` | the skill variants and conditional skill sections the call was rendered with |
| `systemSegmentHashes`, `toolsHash`, `appendedToolsHash` | a hash per system segment and of the tools: the cache diff reads them |
| `epochStartIndex`, `epochCoverFingerprint`, `skillLoadingStrategy` | the prefix epoch the call was built on |
| `loopStepOverheadMs` | the loop's own milliseconds: `preCall`, `schemas`, `contextBuild`, `wire`, `egress`, `snapshot` |

A row without a request snapshot was no model call (an owner message, a tool row, a signal).

## The full payload and raw response

`sentPayloadJson` (the whole request body: system, messages, `tools`, `tool_choice`) and `rawResponseJson` (the
response before parsing) are written only while the conversation stores full snapshots —
`AIConversation::storesFullRequestSnapshots()`:

- `ContextRetentionSettings::$storeRequestSnapshot` on the conversation (an admin start passes the settings,
  `driveConversation()` stores them on a continue), or
- `RunSettings::$storeRequestSnapshot` (the measurement setting an eval runner stamps on every conversation it
  creates; delegation children read the run settings of their tree). A conversation started over HTTP gets it when
  the start trait's hook `isRequestSnapshotStoredForStartRequest()` answers true — by default for the start's query
  parameter `storeRequestSnapshot=true` in an admin session (the console's `--store-snapshot` sets the retention
  setting instead).

Never for a private conversation: `storesFullRequestSnapshots()` is false there whatever both settings say, no retries
record and no Argus request journal is kept, and the slim snapshot of its rows is stored encoded
(`ddd-module-agents-context-specialist` › private-conversations). The inspection lists no private conversation.

Switch it on **before** the call you want to see; a call already made has no payload. The raw response tells "the
model returned nothing" apart from "the model returned a call the loop failed to parse". The tool-call journal of
Argus requests (see tool timings) follows only the conversation's `ContextRetentionSettings::$storeRequestSnapshot`,
not the run setting.

**A call that failed** (the router answered an error body instead of a completion) writes an ERROR row
(`AIConversationOwnerReportDeliveryService::failFastOnProviderError()`). Its text, and the message of the thrown
`AIModelCallFailedException`, name the upstream provider when the router's error answer names one (`Model call failed
— provider error (upstream provider: <name>): <error body>`, `AIConversationOwnerReportDeliveryService::composeProviderErrorText()`;
`ModelResponse::$upstreamProviderName`, read by
`ModelResponse::findUpstreamProviderNameOfErrorAnswer()` from OpenRouter's `error.metadata.provider_name`). With full
snapshots on, the ERROR row carries the failed call's request snapshot — the sent body and the raw error answer — so
`app:agent:inspect <id> --snapshots --full` shows what the failed call sent. A transfer that failed without an answer
(`AIModelCallTransportFailedException` after the retries) writes no such row.
A Claude call with pictures in the context that fails with `authentication_error` / `invalid x-api-key` (or
"cache_control is not permitted on a turn-scoped system message") is a cache marker on a `clear_at` note, not a key
problem: fixed in 3.31.4 (context skill › prompt-cache-and-stable-prefix.md, section 2, "No marker on a note the
provider clears").

## The reconstructed payload

Without the stored payload, `AIConversationModelCallsService::reconstructSentPayloadForDisplay($conversation,
$message, $baseSystemPrompt)` rebuilds the request of one assistant row: the system content composed now, the
message rows as of the snapshot's `sentAt` with the compaction cover of that moment, and the tool schemas of the
skills that row had loaded. Pass the base prompt from `resolveBaseSystemPrompt($conversation)`, or the rebuilt
system block starts at the per-call sections. The rebuild is content-faithful for the stored rows; the system prompt,
the space's context, memories and skill files may have changed since. Rebuild one message at a time, never per row
of a list. The package's printer prints it under `debug` ([console-chat-on-the-printer](console-chat-on-the-printer.md)).

The package ships the request and response DTOs of an admin route for it
(`AIConversationMessageSentPayloadGetRequestDto`, `AIConversationMessageSentPayloadGetResponseDto`), not the route:
a host's admin controller declares it and calls the method above.

## The context composition

`AIConversationMessage::buildContextComposition($conversation, $baseSystemPrompt, $openAiToolSchemas)` returns a
`ModelCallComposition`: the context of one call split into labelled `AgentContextSegment` parts (base prompt, each
loaded skill block, the compaction summary, the tool schemas, each wire message) with a token count each — the data
of a "what filled the context" view. `ModelCallComposition::unavailable()` marks a row without a snapshot;
`keepSegmentTextsOnlyForTypes()` drops the texts of the other segment types before a response leaves.
`AIConversation::buildCompactionThresholdBreakdown()` answers which compaction threshold applies and why
(`CompactionThresholdBreakdown`). `thresholdTokens` is the applied value; `modelEffectiveContextTokens` is the model's own
value before the 100k ceiling. The source `purposeContextBudget` comes from the stamp the purposed start left on the
settings (`CompactionSettings::isTriggerStampedByPurpose()`); only settings stored without a stamp are matched by value.

## The prompt-cache diff

`PromptCacheDiffReport::fromMessages($messages)` walks the snapshot-bearing rows in order and names, per call, where
its request first differs from the previous call's — the tools, the system content and its first changed segment,
or a wire message — with the provider's cached tokens and a cause (`CAUSE_*`: `append`, `system`, `tools`,
`toolsAppended`, `resultStub`, `pictureLeftWire`, `toolResultRewrite`, `ownerMessageRewrite`, …; a tool result in
a Messages user message is `toolResultRewrite` or `pictureLeftWire`, never `ownerMessageRewrite`; a call whose
reasoning cut moved — `RequestSnapshot::$previousReasoningCutFromMessageIndex` differs from the previous call's — is
`reasoningCutMoved` instead of `systemAndToolsUnchanged` or `historyRewrite`). `hitPercent()`, `$callsByCause` and `$cachedByCause` sum it
up. The tools and system causes work on every call (they compare hashes); the wire-message causes need the full
payload, so measure with full snapshots on. What busts the cache and how to keep the prefix stable:
`ddd-module-agents-context-specialist`. `app:agent:cache-diff <conversationId>` prints this report per call with a
summary by cause (`--json` for the report as JSON).

## Tool timings

Each finished tool call stores `ToolCall::$durationSeconds` and, while the conversation's
`ContextRetentionSettings::$storeRequestSnapshot` is on, the Argus requests it made per endpoint (`ToolCallArgusEndpointTimings`: request count, total, maximum and span in milliseconds). Old rows
keep the keyed form `argusCallsMs`; `ToolCallArgusEndpointTimings::buildObjectFormFromStoredKeyedForm()` reads it.
The conversation metrics sum durations per tool ([metrics-and-cost](metrics-and-cost.md)).

`ToolCall::$loopOverheadMs` (never on the wire) holds the loop's own milliseconds around one call, by part:
`persistBefore` (the PENDING row), `renew` (the database connection renewal), `forgetLoaded` (the entity registries
and units of work emptied before the call), `dispatchExtra` (the dispatch minus the tool's own execution), `reSweep`,
`planNote`, `persistAfter` (the row with its result) and `previousPersistAfter` (the previous call's result persist,
carried here); the `…Breakdown` keys split a persist into its phases. A forked call has no `persistBefore`, and its
`renew` / `forgetLoaded` are the parent's at the join.

## The integrity report

`AIConversationIntegrityReport::buildFromRecords($rows, $records, $runState)` with
`AIConversationMessagesService::findIntegrityProjectionRows()` and
`AIConversationTurnEventsService::findIntegrityRecordsOfConversation()` checks one stored conversation:

| Check | Fails when |
|---|---|
| `CHECK_PRELOAD_ON_ANCHOR` | a skill a preload decision admitted is not on a row of its turn before the first model output |
| `CHECK_NO_SAME_TURN_RELOAD` | the model loaded a skill again in the turn its preload admitted it |
| `CHECK_ADMISSION_SUCCEEDED` | a preload's write failed and rolled back |
| `CHECK_TOOL_CALLS_FINAL` | with no run active, a tool call is not in a final status |
| `CHECK_UNIQUE_TOOL_CALL_IDS` | a tool-call id appears twice |
| `CHECK_CONTIGUOUS_INDEXES` | a message index is missing |

`hasViolations()` decides the exit code: `app:agent:validate-conversation` checks one or more conversations, prints
every violation and exits 1 on any.

## The delegation tree

`AIConversationDelegationTreeReport::buildFor($conversation, $batchesService)` (messages loaded) lists the child
conversations spawned by the rows with messages, tokens and cost, one block per sub-agent with each run and its
deadline row, and the older fork-join batches with their member tally. `toLlmMarkdown()` prints it.

## File changes of a tool call

A tool that writes files hands each change to `AIConversationFileChangesService` as an `AIConversationFileChangeDraft`
(`recordFileChange()`, `recordFileChanges()`): source (`SANDBOX`, `CLOUDDRIVE`, `EXTERNAL_DRIVE`, `WEB`), mount, path, change
type (`DOWNLOADED` for a file fetched from the web, with its address, job and role: turn-trace-and-inspect.md,
section 10a), sizes, hashes, the drive or provider ids and, when the recorder holds them, the two texts. The service writes
one `AIConversationFileChange` row per change (table `AIConversationFileChanges`), bound to the conversation, its tree
root and the tool-call row. The texts are compared by `AgentTextDiffService` (line based, unified diff) and never
stored; credentials in the diff are shortened (`RequestSnapshot::shortenSecretsInText()`).

| `diffState` | Meaning |
|---|---|
| `INLINE` | the whole diff is `diffPreview` |
| `STORED` | `diffPreview` is the start; with a `diffStorageKey` the whole diff lies in the object store, without one the preview is all there is |
| `BINARY`, `TOO_LARGE`, `UNAVAILABLE` | no diff: a side is no text, is above the limit, or could not be read |
| `NONE` | a change without content (rename, folder, deletion without the old text) or texts that are equal |

Recorded only for a call of a conversation (`isRecordedForCall()`: not the HTTP-MCP server, not a harness call of an
evaluation) and while `AI.fileChanges.enabled`. A failure of the record never fails the tool; it is written to the
issues log. A missing table switches the record off for the process and is tolerated by the installation check.

Config `config/app/AI/fileChanges.php` (`AI.fileChanges`): `enabled`, `textMaxBytesPerSide`, `maxLines`,
`previewMaxBytes`, `objectStorageName` (null = previews only), `objectKeyPrefix`, `maxDiffedFilesPerCall`,
`diffTimeBudgetMilliseconds`, `retentionDays` (180: the age after which `app:agent:file-changes-purge` deletes a row and
its stored diff; a conversation whose rows were purged reads as one without file changes in the trace, the workspace
view and the runs — no restore or rollback reads these rows).

Reads: `findOfConversation()`, `findOfConversationTree()`, `findOfToolCallMessageIds()` under the reader's rights,
`readFullDiff()` for the whole diff. A host that deletes conversations calls `eraseStoredDiffsOfConversationIds()`
before the rows go; the eval purge does. Rows of kept conversations go by age: `app:agent:file-changes-purge`
(`AIConversationFileChangesService::purgeOlderThanDays()`, a daily cron of the host) reads the diff keys of a batch,
deletes the rows and erases the diffs after them.

## Trace log lines

Services and handlers that use `AITraceLogTrait` write one line per async boundary (`turn.settled`,
`scorecard.done`, …) when `DEV_AI_AGENT_TRACE_ENABLED` is truthy (`1` or `true`), prefixed with
`AgentApplicationNames::getTraceLinePrefix()`. Set it inline on the command or on a worker run in the foreground
(`DEV_AI_AGENT_TRACE_ENABLED=1` before `messenger:consume`, verbose); the lines go to the logger at INFO. A host that has always used
another variable name declares it in `agentApplicationNames.php`. Persisted events: [trace-and-turn-events](trace-and-turn-events.md).
Background jobs write `backgroundJob.*` and `backgroundToolCall.*` lines (start, check, end, report, notification,
stop, failure); the list: `ddd-module-agents-autonomy-specialist`, background-jobs reference, "Trace lines".

## The reference kernel's request log

The reference kernel answers every model call from hand-written answers
(`ReferenceScriptedModelTransport`, installed by `ReferenceScriptedModelSubscriber`) and writes each request it
received to the folder `ReferenceScriptedModelSubscriber::REQUEST_LOG_DIRECTORY` names (below the kernel's root) as
`answered` or `unanswered`. That log is the exact body the loop sent — the
fastest way to see what the model saw while you write the first skill of a host. An unanswered request fails like an
unrecorded call; its body is what the next hand-written answer has to match.

## Cleaning up debug payloads

Full snapshots make message rows large. `AIConversationMessagesService::removeDebugPayloadsFromRequestSnapshots()`
strips `sentPayloadJson` and `rawResponseJson` from rows older than `$olderThanDays`, in primary-key windows with
short write transactions, pauses while the database is busy, stops after `$maxSeconds` and continues from a stored
cursor on the next run. It returns an `AIConversationRequestSnapshotDebugPayloadRemovalReport`
(`toReportFields()` for the command output); `$dryRun` counts without writing; an
`AIConversationProgressReporterInterface` gets one line per window. The package's command
`app:agent:request-snapshot-debug-payloads-strip` runs it; on a schedule it needs a nightly cron line of the host
with `--maxSeconds` below the cron ticker's limit of 360 s (the default is 1500 s).

## Full class names

The classes this reference names, with their namespace (for the `use` lines of a host's code):
`DDD\Domain\AI\Entities\Conversations\AIConversation` ·
`DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange` ·
`DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDraft` ·
`DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService` ·
`DDD\Domain\AI\Services\Files\AgentTextDiffService` ·
`DDD\Domain\AI\Entities\Conversations\Diagnostics\AIConversationDelegationTreeReport` ·
`DDD\Domain\AI\Entities\Conversations\Diagnostics\AIConversationIntegrityReport` ·
`DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage` ·
`DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSentPayloadGetRequestDto` ·
`DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSentPayloadGetResponseDto` ·
`DDD\Domain\AI\Services\Conversations\AIConversationMessagesService` ·
`DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService` ·
`DDD\Domain\AI\Interfaces\AIConversationProgressReporterInterface` ·
`DDD\Domain\AI\Entities\Conversations\Messages\Maintenance\AIConversationRequestSnapshotDebugPayloadRemovalReport` ·
`DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService` ·
`DDD\Domain\AI\Traits\Conversations\AITraceLogTrait` · `DDD\Domain\AI\Entities\Environment\AgentApplicationNames` ·
`DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegment` ·
`DDD\Domain\AI\Entities\Conversations\Agent\Context\CompactionThresholdBreakdown` ·
`DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings` ·
`DDD\Domain\AI\Entities\Conversations\Agent\Context\ModelCallComposition` ·
`DDD\Domain\AI\Entities\Conversations\Diagnostics\PromptCacheDiffReport` ·
`DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot` ·
`DDD\Domain\AI\Entities\Conversations\Messages\RunSettings` · `DDD\Domain\AI\Entities\Conversations\Messages\ToolCall`
· `DDD\Domain\AI\Entities\Conversations\Messages\ToolCallArgusEndpointTimings`
