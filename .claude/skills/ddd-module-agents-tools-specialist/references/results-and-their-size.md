# Results and their size

**Reader:** host developer

Contents
- What the executor makes of a return value
- Failures and refusals
- What rides beside the result
- Pictures
- Third-party text
- Why size matters, and the levers in order
- A list names its window
- Measuring

## What the executor makes of a return value

`MCPToolExecutorService::renderToolResultForModel()` decides, in this order:

| The tool returned | The model reads |
|---|---|
| an `MCPToolResponse` it built itself | that response, verbatim — the way to attach image parts (`addImageContent()`) or resources |
| an `LlmMarkdownRenderable` (and the caller did not ask `outputFormat=structured`) | `toLlmMarkdown()`; the loop-control fields of the DTO ride in a control-only `structuredContent` (loop-control-fields-and-tool-written-messages.md); `applied: false` rides there too |
| a `RestResponseDto` | "Successful response for '<tool>'" plus the serialized DTO as `structuredContent` |
| any other framework object | the same, serialized through its own recursion-safe serializer |
| an object with `getContent()` | that text |
| a string | the string |
| anything else | `json_encode` of it |

The markdown is the default, and the model cannot switch it off: `outputFormat` is not in its schema. An HTTP client
can pass `outputFormat=structured`.

**Return a `RestResponseDto`, never a bare entity.** A DTO serializes through `toObject()`: recursion-guarded, and
`HideProperty`, the static hide lists and TOON apply. Make it `LlmMarkdownRenderable` when the structured shape is
large or repetitive; leave a small flat result (a settings object, a confirmation) structured — there the JSON costs
nothing extra.

The rendering is a pure function of the DTO's own data: no repository call, no persist. Lead with the answer (the
current value, the change), group repeats (a daily series as constant spans), give a one-line legend for any
encoding, and let every object render itself — a container composes its children's renderings and never formats a
child's fields. An empty or not-connected state renders as a normal answer ("No notes yet."), never as an error. Put
an example output into the method's docblock. Three details:

- Guard a typed property that may stay uninitialized (loaded on demand, or never set) with `isset()` before reading
  it: reading an uninitialized typed property is a fatal error, and it surfaces as a failed tool call.
- An object that appears both alone and inside a list offers a compact or one-line variant beside its full
  rendering; the container calls the short one.
- Entries that carry no detail worth acting on collapse into one line of names with their count, instead of one block
  each.

## Failures and refusals

| Situation | What the model reads | `isError` |
|---|---|---|
| a framework exception with a 400–499 code (bad request, forbidden, not found) or `AgentToolExecutionTimeoutException` | "Execution failed for Tool '<tool>': <message>" | yes |
| a validation failure (a `BadRequestException` with `validationErrors`: an entity's `update()`, a request that did not validate) | the message, then `Violations:` with one line per violation, `- <property path>: <message>` — at most `MCPToolExecutorService::MAX_VALIDATION_VIOLATIONS_IN_FAILURE_TEXT` (10) lines, each message cut at `MAX_VALIDATION_VIOLATION_MESSAGE_CHARS` (200), `- … and <n> more`; the received value is never shown | yes |
| a busy or restarting service the tool needs: a Core `ServiceUnavailableException` with a retry hint (`getRetryAfterSeconds()` set), thrown or anywhere in the previous chain (`MCPToolExecutorService::MAX_TRANSIENT_REFUSAL_CHAIN_DEPTH`, 8; e.g. the drive client's refusal for "no free slot") | "… a service it needs is busy right now — a temporary refusal, not an error of the arguments. Retry the same call in about <n> s; do not mark the work blocked for it. The service said: <message>" — the hint cut to 1–`MCPToolExecutorService::MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS` (300) s, the message without URLs and at most `MCPToolExecutorService::MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS` (400) characters; logged as a WARNING (`logTransientToolFailure()`), never an issue. The answer is a TEMPORARY refusal
(`MCPToolResponse::temporaryRefusal()`, `MCPToolExecutorService::isTransientServiceRefusalOfFailure()`): the call is stored with
`ToolCall::$wasRefusedTemporarily`, the repeat guard does not count it, and no plan note holds it back (its text carries
`MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK`: the retry time is its own). The retry time travels with it
(`MCPToolResponse::temporaryRefusalWithRetryAfter()`, `MCPToolResponse::getRefusalRetryAfterSeconds()`,
`MCPToolExecutorService::findRetryAfterSecondsOfTransientRefusal()`, `ToolResult::$refusalRetryAfterSeconds`, in a recorded run `ToolResultRecordingEntry::$refusalRetryAfterSeconds`): an identical retry
before it is refused without running, and after `AI.toolCallRepeats.maxTemporaryRefusalsPerTurn` (4) refusals for now the
call is not run again in the turn (`config/app/AI/toolCallRepeats.php`; loop skill, stall-and-final-text.md). A `ServiceUnavailableException` without the hint (a missing configuration: a fix, not time) stays an internal error | yes |
| any other throwable | "… an internal error occurred (issue id <id>)…" — the message is written to the issues log (`IssuesLogService`), never shown | yes |
| a refusal of an executor gate | the gate's text; `MCPToolResponse::$refusalKind` set (`REFUSAL_MANDATE_REQUIRED`, `REFUSAL_OWNER_CONFIRMATION_REQUIRED`, `REFUSAL_SCOPE_NOT_ELIGIBLE`, `REFUSAL_ADMIN_ACCESS_REQUIRED`, `REFUSAL_ENVIRONMENT_WRITE_LOCKED`) | yes |
| a FINAL refusal — the same arguments are refused again (`MCPToolResponse::finalRefusal()`: a missing feature or account right, an ineligible scope, a space the account may not use, a mandate a sub-agent or a scheduled run cannot obtain) | the refusal's text; `MCPToolResponse::isFinalRefusal()` (public; the property `$refusalIsFinal` it reads is protected, never in the response); the loop answers the identical repeat of such a write in the same turn without running it and the next step has no tools | yes |
| a refusal FOR NOW — the call cannot run at the moment but may later (a limit of running jobs, every shell busy): `AgentToolCallRefusedTemporarilyException` (a `BadRequestException`) thrown by the tool, or `MCPToolResponse::temporaryRefusal()` | the message alone, without "Execution failed for Tool …"; the call is stored with `ToolCall::$wasRefusedTemporarily` (`ToolResult::$refusalIsTemporary`, `AgentTraceStep::$wasRefusedTemporarily`); with an open plan a plan note says not to retry now (not for a busy service's refusal, row above: its answer names the retry), the checked-stop signal names the tool until a later call of the same identity completes or an end of background work follows, and the repeat guard does not count the call | yes |
| `OwnerGateRefusal::because($reason)` thrown by the tool | "… REFUSED — <reason>"; the loop forces the next step to be text (present, ask, end the turn) | yes |
| a result whose `structuredContent` says `outcome: incomplete` or `applied: false` | the result; the loop counts the call as "ran, saved nothing" — it proves no plan item and a retry is no identical repeat | no |

Write a refusal for the caller: what did not happen, why, the one next move. Throw a 4xx framework exception for a
refusal the model must read; anything else is hidden behind an issue id. The failure text is an override point
(`MCPToolExecutorService::buildToolFailureText()`, `MCPToolExecutorService::isToolFailureMessageWrittenForTheCaller()`,
`MCPToolExecutorService::findTransientServiceRefusal()`, `MCPToolExecutorService::buildTransientServiceRefusalText()`,
`MCPToolExecutorService::logTransientToolFailure()`), owned by the entry skill. A tool that waits on a busy backend
throws its 503 with `Retry-After` (Core `ServiceUnavailableException::setRetryAfterSeconds()`) instead of catching it.

**The environment-wide write lock.** `MCPToolExecutorService::isEnvironmentWideWriteLockActive()` (default false) puts
the process under a write lock: `dispatchTool()` refuses every tool that is no declared read
(`#[MCPToolEffect(MCPToolEffect::READ)]` on the method, else `MCPToolEffectCatalog::isReadOnlyToolName()`; a tool
without a declared effect counts as a write) before every other gate, for every caller. The answer is a final refusal
with `REFUSAL_ENVIRONMENT_WRITE_LOCKED` and the text of `MCPToolExecutorService::buildEnvironmentWideWriteLockRefusalText()`.
A host switches it on in a same-path subclass of the executor (a read-only replica, a maintenance window, a frozen
environment); the hook is asked once per tool call.

## What rides beside the result

| Field | Set by | Stored | On the wire |
|---|---|---|---|
| platform note | `MCPToolResponsePlatformNoteProvider::buildPlatformNoteForModel()` | on `ToolCall::$platformNoteForModel`, outside the result | after the result |
| dictated widget type | `MCPToolResponseDictatedWidgetTypeProvider::getDictatedWidgetType()` | on the call | never; the stall check reads it |
| preserved facts | `AgentToolResultFactsService::extractPreservedFacts()` (default: none) for a markdown-rendered `RestResponseDto` or framework object | in the stored result | stripped |
| bindable record | a result implementing `ComposedViewBindableResult` | on `ToolCall::$bindableResult` | the `$from` paths and entity references, where the model is taught the kit |

The platform note and the dictated widget type are read ONLY from a response that implements `LlmMarkdownRenderable`
and is rendered as markdown, i.e. the call did not ask `outputFormat=structured`: a DTO that carries a note implements
both interfaces, and a structured call loses the note without an error. Put instructions to the model into the
platform note, not into the result: the injection screening reads the result only, and the platform's own
instructions in a result read like an injection. `findFiles` keeps its next steps ("Next, in ONE round: readDocument
…", "To show them: showFiles …") and its compute hints in the platform note for that reason (a clean price list was
once removed with them in the result).

## Pictures

- Attach with `MCPToolResponse::addImageContent()`. The executor splits image parts out of the text, so their base64
  never lands in the text the model is billed for (`ToolResult::$images`).
- Each image is checked before it is kept (`ToolResultImage::decodeMcpImageContentPart()`): valid base64, at most
  `MAX_DECODED_BYTES` (5 MB), a decodable PNG, JPEG or WebP by its magic bytes (`ALLOWED_MIME_TYPES`), at most
  `MAX_PIXELS` (20 MP). Per result: `DEFAULT_MAX_IMAGES_PER_TOOL_CALL` (4) unless `MCPToolImageBudget`, never more than
  `MAX_IMAGES_PER_TOOL_CALL_CEILING` (12), together at most `MAX_IMAGE_BYTES_PER_TOOL_CALL` (6 MB). A rejected or
  excess image becomes a text note, never a failed call.
- An inline image is normalized to the wire profile and stored by the package's picture store when the call
  completes (`AI.toolCallImageStore`: process cache, shared cache, object store), so it rides on later calls too while
  its result is in full, the retention keeps it and the picture cap allows it; with no tier configured it rides once.
  At a turn change older picture results leave the context with a placeholder line; `viewEarlierToolImage` (skill
  `Agent.Images`) attaches one again (`ddd-module-agents-context-specialist` › references/tool-picture-store.md). A tool whose pictures already live in a store of its own declares it: a durable picture names its store and id on the part (`sourceStore`, `sourceImageId`),
  and the package that serves it implements `ToolCallImageStore` (`ToolCallImageStore::getToolCallImageStoreName()`,
  `ToolCallImageStore::resolveToolCallImage()`, deterministic and cheap per id); which pictures ride on later model calls is the context
  skill's (`ddd-module-agents-context-specialist`).

## Third-party text

Wrap every passage a third party wrote with `ToolResultUntrustedSegments::wrap($source, $text)` (one passage per
line of its own) or `ToolResultUntrustedSegments::wrapSingleLine($source, $text)` (a passage inside one line: line
breaks become spaces). The executor puts `ToolResultUntrustedSegments::READING_RULE` into the platform note of every
result whose text holds a mark (`ToolResultUntrustedSegments::buildPlatformNoteWithReadingRule()`, once, after the
tool's own note); a signal that holds a mark gets the rule appended
(`ToolResultUntrustedSegments::appendReadingRuleWhenMarked()`). The marks show the model where foreign text starts and
ends; the screening of a tool marked `MCPToolReturnsUntrustedContent` then reads only the marked passages (both
forms).

**Once a result marks one passage, every stored value goes inside a mark.** The screening of a marked result never
reads the text outside the marks, so a record's name in a head line, a legend or a title printed beside the marked
rows is not screened at all. Mark it too (`wrapSingleLine()` inside the line), and never put a stored value into the
`source` of a mark (the source is not screened either). Only the platform's own text stays outside: ids, counts, the
window line, a reading hint. The shipped DTOs follow it: `AdminRecordListResponseDto` marks the stored name of
`setSubject()` (label and id stay plain), a `subjectLine` set directly and the `legendLines` whenever its rows are
marked (`untrustedSource`) or a record line marks a passage itself, and keeps `noteLines` (the platform's lines after
the legend) unmarked; `readConversation` puts the title into the passage and marks the owner's label;
`readDocument` / `readDocuments` mark the path in the head line and name the passage `drive document`.

## Why size matters, and the levers in order

A result is sent again with every later model call until the wire clears it (the clearing stub replaces results of
`MIN_RESULT_CHARS_TO_STUB` (256) characters or more; `MCPToolNewestResultIsNeverStubbed` exempts the newest).
Clearing and compaction are the context skill's. Levers, in this order, each re-measured:

1. **Markdown rendering** (`LlmMarkdownRenderable`) — the biggest lever for large or repetitive data; lossless:
   everything the owner would see on the screen this data backs, in compact form.
2. **Hide repeated nested context** — the static methods of the framework's `SerializerTrait`
   (`DDD\Infrastructure\Traits\Serializer\SerializerTrait`), called on the child class per call:
   `SerializerTrait::addStaticPropertiesToHide()` with `true` and the property names.
3. **TOON for a flat homogeneous list** (dozens of rows with repeated keys) — `SerializeInToonFormat` on the list
   property plus `SerializerTrait::$toonEnabledSerialization` set to true in the tool, or
   `SerializerTrait::addStaticPropertiesToSerializeAsToon()` on the list class; `SerializerTrait::setStaticToonColumnsSpec()`
   curates columns and is lossy.
4. **Drop noise at the query level** — a default filter the caller can override.
5. **Scope the request** — a cap on how many rows one call returns, said in the description; a huge result with a huge
   argument is a scoping problem, not a serializer problem.

## A list names its window

A list tool that returns one page of a longer list leads its reading with the total, then the window it holds, then
more rows as an option: "140 rows in all. Rows 26–50 shown, ordered by created, newest first. More rows: skip 50 (only
if the admin wants them)." Without the line every page looks like the first; the model calls again to check, and a
reader cannot tell pages apart. The total comes first and further pages are offered, never prescribed: worded as an
instruction ("Next page: skip 50."), the line made the model page through 689 rows in 14 calls to answer a count
question. The admin tools render it with `AdminToolResultLines::windowLine()` (`AdminToolResultLines::TOTAL_ROWS`,
`AdminToolResultLines::TOTAL_ONE_ROW`, `WINDOW`, `NEXT_PAGE`, `END_OF_LIST`); another list tool keeps the convention
in its response DTO, set from the applied query options and rendered first (the template's `toLlmMarkdown()` shows the
shape).

A document read is the same convention by pages: `readDocument` returns as many pages as fit into
`maxCharactersPerRead` of `AI.documents` (each under a `--- page N ---` line, a sheet with its name), leads with
"pages 1–6 of 14 · next: fromPage 7" and wraps the text as one untrusted passage; the extracted text is cached by the
document's sha256, so the next page costs no second extraction.

## Measuring

Measure the characters of the result as the model reads it and divide by four — the same estimate the loop uses for
the schema (`ToolDefinition::$residentSchemaTokens`). Call the tool through the executor in a host test or a console
command of the host (testing-a-tool-in-a-host.md) with realistic arguments, once with the markdown, once with
`outputFormat=structured`; a routine result above a few thousand tokens is a problem to fix. Over stored
conversations, `app:agent:tool-response-stats` ranks the tools by the size of their stored results and lists the
largest results of one tool (`--tool`); `app:agent:skill-token-map` measures the schema tokens of every skill's
tools on the wire schema the loop sends (`--tool` for one tool).

## The outcome of a call (data beside the text)

A tool may report what it achieved as data, for the conversation view of the inspection (never for the model):
`ToolCallOutcome::of('<package>.<action>', <status>, <target>)` with counts, issues (reason codes in upper snake case),
notes, an attempt key (`ToolCallOutcome::buildAttemptKey('logo', $url)`), phases and file references. Return it from
the result DTO (`MCPToolResponseOutcomeProvider::buildToolCallOutcome()`; the drive DTO's
`AgentDriveFilesMcpResponseDto::reportOutcomeAs()`) or report it on the call (`AgentToolCallProvenance::reportOutcome()`;
phases with `startPhase()` / `endPhase()`). Keys only, never sentences; a key that is no key is dropped. The text the
model reads does not change. A background job's result and a fork child carry the outcome of the call that started
them. Files a download stores outside the call go through `AgentConversationFilesRecorder`. Reading the outcome:
`ddd-module-agents-observability-specialist` › turn-trace-and-inspect.md, section 10a.
