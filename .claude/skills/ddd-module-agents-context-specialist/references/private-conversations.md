# Private conversations

**Reader:** host developer

Contents: 1. The switch · 2. The codec · 3. Stored form · 4. Which columns · 5. What a private conversation does not get ·
6. Memories · 7. Locked · 8. Errors · 9. Converting an existing conversation

A conversation can keep its content private: its texts are stored only through the application's codec (encrypted
with keys the application holds), nothing is recorded beside the messages, searches and text reports leave it out,
and while the application holds no key for it the conversation is locked and skipped. An open conversation is
unchanged, byte for byte.

## 1. The switch

- `ContextRetentionSettings::$isContentPrivate` (bool, in the existing JSON column, no DDL), read with
  `AIConversation::isContentPrivate()` (or `ContextRetentionSettings::isContentPrivate()` on the settings), set with `AIConversation::setContentPrivate()` (persist the conversation
  afterwards). A delegated child inherits it.
- At the start: `isContentPrivate` on `AIConversationStartWithMessagePostRequestDto` (and the space start that extends
  it) and `AIConversationStartPurposePostRequestDto`; it travels as `RunSettings::$requestedContentPrivate` and is
  stamped before the first text is written.
- Switchable both ways at any time, also in the middle of a turn (a tool may call `setContentPrivate(true)`): from the
  switch on every write of the conversation follows the new value. In the switching process every object of the
  conversation counts as private from then on, also one loaded before the switch
  (`AIConversationContentCodecService::noteContentPrivacyChangeOfConversation()`); other processes read the row. A
  Messenger worker forgets these notes before each job (`AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess()`,
  also for tests in `tearDown()`): the next job reads the setting from the row.
  Texts written before keep their stored form; converting the existing rows is section 9.

## 2. The codec

`AIConversationContentCodecService` (from the container). The application replaces it with a same-name subclass in
`App\Domain\AI\Services\Conversations\Privacy` and overrides three protected methods:

```php
protected function encryptContentOfConversation(int $conversationId, string $plainText, string $contentField): string;
protected function decryptContentOfConversation(int $conversationId, string $storedText, string $contentField): string; // throw AIConversationContentLockedException without key
protected function isContentOfConversationUnlocked(int $conversationId): bool;
```

`$contentField` is a stable column name (`AIConversationContentFields::MESSAGE_TOOL_CALL` = `AIConversationMessage.toolCall`, …):
bind it into the ciphertext as additional data. Without an application subclass a private conversation is locked
(the defaults encrypt nothing and refuse every read and write) — never written in plain text.
`calculateKeyedHashOfConversationContent()` (protected) is the keyed hash of `calculateContentKeyHash()` for keys built
from text; `calculateKeyedHashOfAgentSpaceMemoryContent()` (protected) is the keyed hash of
`AIConversationContentCodecService::calculateMemoryContentKeyHash()`, the duplicate hash of a memory of a private conversation (keyed per space, not per
conversation, cut to `AIConversationContentCodecService::MEMORY_CONTENT_KEY_HASH_LENGTH` = 32 characters; default
`Encrypt::calculateKeyedFingerprint('ddd-agents.private-memory-key', <space id>|<normalized text>)`);
`AgentMemoriesService::calculateMemoryContentHash()` stays the hook of the duplicate hash of every other memory.
The default is not keyless: it needs `APP_SECURITY_ENCRYPTION_FINGERPRINT_KEY` (32+ characters) or, without it, the
hash salt `APP_SECURITY_ENCRYPTION_SCOPE_HASH_SALT` (16+); with neither, storing a memory of a private conversation
throws. An application whose codec keys its hashes itself (a key of its own) overrides
`calculateKeyedHashOfAgentSpaceMemoryContent()` too, so the memory hash comes from the same key material.

Public API the package (and the application's own repositories) use: `isConversationContentPrivate()`,
`isConversationContentUnlocked()`, `assertConversationContentUnlocked()`, `encodeText()` / `decodeText()`,
`encodeJsonDocument()` / `decodeJsonDocument()`, `encodeJsonContent()` / `decodeJsonContent()`,
`encodeJsonPathValue()`, `calculateContentKeyHash()`, `buildConversationIsNotContentPrivateSqlPredicate()`, and for the
issues log `enterPrivateContentScopeOf()` / `markPrivateContentThrowableOf()` / `restorePrivateContentScopeOf()`.
`AIConversationContentCodecService::isEncodedText()` and `AIConversationContentCodecService::isEncodedJson()` tell a
stored form; `AIConversationContentCodecService::STORED_FORM_PREFIX` is its prefix.

A writer that holds only a message row's id encodes for the row's conversation:
`AIConversationMessagesService::findConversationIdOfStoredRow()` reads it (null when the row is gone).

**What the application does** to use private conversations: (1) the codec subclass above, with the keys in its own
store; (2) nothing for the package's own tables: their DB repositories pass the codec on every write and read
through the entity mapping as well (`PrivateConversationContentMappingTrait`, `PrivateConversationContentMappingOverridesTrait`);
an own repository of another table of conversation text calls the same codec; (3) memories of private conversations
carry the codec's keyed hash of their space: the default needs `APP_SECURITY_ENCRYPTION_FINGERPRINT_KEY` or the hash
salt `APP_SECURITY_ENCRYPTION_SCOPE_HASH_SALT` in the environment; a codec that keys its hashes itself also overrides
`calculateKeyedHashOfAgentSpaceMemoryContent()`; (4) a client that starts private chats sends `isContentPrivate`; (5) the schema
diffs of 3.33.0 (nine columns become `TEXT`, below) and of the memories of private conversations
(`AgentMemories.subject` becomes `TEXT` without an index). No setting. Open conversations need none of it.

In use when the application replaced the codec (`AIConversationContentCodecService::isPrivateContentInUse()`): without
an application codec the package reads no privacy setting from the database (open conversations pay nothing).

**Schema:** `AgentBackgroundJobs.label`, `AgentBackgroundJobs.liveNote`, `AIConversationTraceEvents.summary`,
`AgentWriteToolCalls.reason`, `AgentConnectionApprovalRequests.summary`, `AgentConnectionActions.outcomeText`,
`AgentConnectionPermissionChanges.note`, `AIConversationTurnEvents.subject` and `AIConversationFileChanges.mountName`
are `TEXT` from 3.33.0 (apply the schema diff): an encoded value is longer than the plain text its length rule allows.
`AgentMemories.subject` is `TEXT` (its index dropped) since memories of private conversations are stored encoded.

## 3. Stored form

- A text column: the prefix `AIConversationContentCodecService::STORED_FORM_PREFIX` + the application's ciphertext. Decoding reads the prefix, not the setting, so a
  text written before a switch and a private text after a switch back read the same way. A text that only begins
  with the prefix (typed by a person) is encoded like any other; only a stored form the codec can decrypt is kept.
- A JSON column, fail-closed, value by value: every string is encoded unless it stands under a control key at the top
  of the document or inside a structural key of the column, or on a control path. Below any other key (tool
  `arguments`, a `result`) every string is encoded, whatever its key is called. Numbers, booleans, null and property
  names stay readable. Control keys: `AIConversationContentFields::GLOBAL_CONTROL_KEYS` (`objectType`, `id`, `status`,
  `state`, `kind`, …), keys ending in `AIConversationContentFields::GLOBAL_CONTROL_KEY_SUFFIXES` (`Id`, `Ids`, `At`)
  and the column's own (`AIConversationContentField::$controlKeys`, `AIConversationContentField::$structuralKeys`,
  `AIConversationContentField::$controlPaths`; `AIConversationContentFields::TOOL_CALL_CONTROL_KEYS`,
  `AIConversationContentFields::TOOL_CALL_CONTROL_PATHS`). The roles: `AIConversationContentFields::findRoleOfKey()`
  (`AIConversationContentFields::KEY_ROLE_CONTROL`, `AIConversationContentFields::KEY_ROLE_STRUCTURAL`,
  `AIConversationContentFields::KEY_ROLE_CONTENT`), `AIConversationContentFields::isControlKeyOfContentField()`,
  `AIConversationContentFields::isControlPathOfContentField()`, `AIConversationContentField::isControlPath()`.
- Status, ids, times and tool and skill names stay plain, so every SQL condition keeps working.

## 4. Which columns

`AIConversationContentFields::getContentFieldDefinitions()` (`AIConversationContentFieldDefinitions`,
`AIConversationContentFieldDefinitions::findByName()`; each `AIConversationContentField` with table
`AIConversationContentField::getTableName()`, column, id column, conversation column and whether it is JSON): message
text, tool call, delegation results, request snapshot, task-plan snapshot, client context; conversation summary,
episodic history, working state; turn-event payload; trace summary and payload; background job label, live note and
outcome; background tool call outcome; step confirmation arguments, lines, texts and result excerpt; file change path,
previous path, mount name, source address and diff preview; compaction node summary and facts; memory content;
memory subject (`AIConversationContentFields::MEMORY_SUBJECT`); write-call arguments summary and reason; connection thread message text and files; the gate pass of a background tool
call (`AgentBackgroundToolCall.gatePass`: the package, the mandate class and binding key stay plain, the gated
arguments are encoded; a locked conversation still releases the pass from the stored document, without its text);
the turn-event subject; the task of a voice call; a connection action's outcome text; an approval request's summary,
content, step arguments and options; a permission change's note. The package encodes every write of these columns,
raw statements and the entity mapping alike (its DB repositories use `PrivateConversationContentMappingTrait`: the model is encoded after the
mapping, decoded only for the read into the entity; a locked conversation is read in its stored form and cannot be
written; a column the write carries as null counts as written, so a value read empty while locked, such as a JSON
document, is never written back over the stored one). Keys and hashes built from text are keyed for a private conversation: a step confirmation's `targetKey`,
`contentHash` and `linesHash` (`AgentStepConfirmation::keyHashForPrivateConversation()`); the arguments hash of a
background tool call (`AgentToolCallBackgroundJobsService::buildArgumentsHash()`, cut to 32 characters); the content
hash of a connection operation (`AgentConnectionOperation::getContentHash()`, stored by its action and its approval
request); the event key of a turn event (built from a keyed hash of its subject: the same subject gives the same key,
so the insert stays the replay guard; a subject stored encoded already keeps its key). A click on a step of a
locked conversation runs nothing (`AgentStepConfirmationsService::CONVERSATION_LOCKED_TEXT`, 409). The default keyed
hash needs the key of `Encrypt::calculateKeyedFingerprint()`; without it a private write fails rather than storing a
plain key.

**Every text, JSON and hash column has a declared role.** The package test `EveryTextColumnHasADeclaredPrivacyRoleTest`
reads every generated model of the package: a column is a content column above, or it carries a role — control
(states, kinds, names, ids, tokens, settings), keyed hash (also a memory's `contentHash` and the generated `virtualCurrentDedupKey`), the hash of a file's bytes (`sha256Before`, `sha256After`:
the drive and the sandbox keep it themselves), outside any conversation (connection and space settings, the host's
chronicle areas), not written for a private conversation, connection activity (the addresses a connection acted on:
`AgentConnectionActions.target`, `AgentConnectionActionTargets.target`, read by the activity and limit checks), what
the external channel shows its members (author name, link of a thread message), an owner record that outlives the
conversation (schedule title, task and done criteria, mandates, goals), evaluation runs. A column added without a role fails
that test: add it to `AIConversationContentFields` (encoded) or give it a role in the test's
the role list of that test; a role for a column that no longer exists fails too.

## 5. What a private conversation does not get

No trace events (a voice call's unlinked events are deleted instead of linked; turn events stay, their payload
encoded), no full request snapshot or retries record (`AIConversation::storesFullRequestSnapshots()` is false whatever
the retention or run settings say; the slim snapshot of a row is stored encoded), no Argus request journal, no record-change capture, no
embeddings (messages, compaction nodes, memories, the memory search query: section 6), no activity lines, no scorecard, no diff text of a file change, no write-call texts, no prompt cache (base
prompt, template and space context are built per turn). The client-tool request cache stores encoded values, and the realtime message of a client-tool request carries no
arguments (`AgentClientToolRequestsService::PRIVATE_CONTENT_REQUEST_PAYLOAD_JSON`): the client reads the request
from its run-state read, which decodes it. The conversation's summary never reaches another conversation's episodic
history. The reads a host's day context uses (`AIConversationsService::findConversationsWithSummariesSince()`,
`findConversationsWithSummariesOfAccountAcrossAgentSpacesSince()`) still return private conversations: a host that
puts their titles into another conversation's prompt leaves them out with `AIConversation::isContentPrivate()`. The conversation list keeps the owner's private conversations; a search by text in it
never answers from one. The space move preview reads a private conversation's file widgets decoded, page by page
(`AgentSpaceMovePreviewsService::PRIVATE_CONVERSATION_MAX_MESSAGE_PAGES_READ`).
Searches leave it out (recall, keyword and vector searches, the memory search of every other conversation, inspect); text reports leave
it out (quality findings: `AgentConversationPopulationScope::buildMembershipConditionSql()` with
`$excludesPrivateConversations`); counts, costs and usage keep it. `DBAIConversations::buildIsContentPrivatePredicate()`
is the SQL mark of a private conversation.

## 6. Memories

A private conversation keeps memories (the curation after a turn and the memory tools), and nothing of them leaves
its space:

- **Scope.** Every memory of a private conversation belongs to the conversation's space, a memory about the owner as a
  person too (`AgentMemoryCurationService::resolveScopeAgentSpaceId()` with `$isContentPrivate`). A private conversation
  without a space keeps none: it is not curated, `remember` answers `AgentMemoryMCPPackage::PRIVATE_CONVERSATION_WITHOUT_SPACE_MESSAGE`.
- **Curation.** `AgentMemoryStoreService::isConversationCuratable()` takes a private conversation while an application
  codec is in use, it has a space and its content is unlocked. `AgentMemoryCurateHandler` skips a locked one without an
  attempt counted or an error (the messages stay not ingested; the next harvest takes them) and works inside the
  issues log's private content scope (errors with class and place only). The neighbours are only the memories of the
  private conversations of the same space (`AgentMemoryStoreService::findSimilarMemoriesOfPrivateConversationsOfAgentSpace()`,
  `AgentMemoryStoreService::findCurrentMemoriesOfPrivateConversationsOfAgentSpace()`), found without an embedding. The trace lines carry counts
  only (`memory.curate.extracted` `{"candidates":n}`, `memory.curate.reconciled` `{"operations":n}`, no content).
- **Stored form.** `content` and `subject` are encoded for the conversation of the source message (the repository's
  mapping); `contentHash` is `AgentMemoryStoreService::calculatePrivateMemoryContentHash()` (the codec's keyed hash of the
  space), so two private conversations of one space find the same fact as one memory
  (`AgentMemoryStoreService::findCurrentDuplicateOfContentFromConversation()`); the embedding is the zero vector (no text reaches an embedding
  provider; the embedding repair skips an encoded text and counts it,
  `AIConversationEmbeddingsRepairTableReport::$rowsOfPrivateConversationsSkipped`).
  `AgentMemoryStoreService::persistMemoryFromConversation()` refuses a memory whose source message is no stored message
  of the conversation (it could not be encoded), one without a space, and writes nothing while the conversation is
  locked (`AIConversationContentLockedException`). A new memory whose keyed hash a current memory of the space already
holds is answered with that memory before the insert (no key violation inside a surrounding transaction;
memories-and-standing-directives.md, "Dedup per space"). An edit of such a memory (`persistMemory()` of a row whose source
  message is private) stays private.
- **After a truncation.** `AgentMemoryStoreService::undoMemoriesOfTruncatedMessages()` works on ids and the stored
  `contentHash`, never on a text: it also runs while the conversation is locked (memories-and-standing-directives.md,
  "Undo after a truncation"). The truncation itself needs no key either, with two differences while
  locked: a dropped display summary is not replaced by a title from the opening words (context-reduction.md, section 7b),
  and the task plan of a pruned turn stays stored (the working state reads as empty): truncate from the same index again
  once the conversation is unlocked, before new messages follow.
- **Who reads them.** The reads by a conversation (`AgentMemoryStoreService::findCurrentMemoriesReadByConversation()`,
  `AgentMemoryStoreService::findCurrentDirectivesReadByConversation()`,
  `AgentMemoryStoreService::findSimilarMemoriesReadByConversation()`;
  `AgentMemoriesService::findStandingDirectivesReadByConversation()` and `findSimilarMemoriesReadByConversation()`): an
  open conversation never reads a memory of a private one, its standing directives included; a private conversation
  reads the open memories of its scope and, decoded, those of the private conversations of its own space (the newest
  `AgentMemoryStoreService::PRIVATE_SEARCH_CANDIDATE_ROWS`; a row read empty while its conversation is locked is left
  out; none while the reader is locked). The model input, the reply-language decision, a voice call's briefing and the
  memory tools pass the reading conversation. `updateMemory` and `forget` of an open conversation do not reach a memory
  of a private one (`AgentMemoryStoreService::isMemoryReadableByConversation()`).
- **The search of a private conversation** (`searchMemory`) never embeds the query: the memories it reads are ranked by
  their shared words (`AgentMemoryStoreService::rankMemoriesBySharedWords()`, words of at least
  `AgentMemoryStoreService::MIN_SEARCH_WORD_CHARS` characters).
- **Without a reading conversation** (the application's own reads, `findCurrentMemoriesForScope()`, a tool call over
  HTTP) every memory of the scope is read as before, decoded under the rights. Without an application codec and for an
  open conversation the reads by a conversation are the old reads (a host store that overrides them keeps answering).
  `SemanticSearchService::searchMemory()` takes no conversation: a host that calls it for a private conversation calls
  `AgentMemoriesService::findSimilarMemoriesReadByConversation()` instead.

## 7. Locked

`AIConversationContentLockedException` (no 5xx, never shown in the chat; `AIConversationContentLockedException::forConversation()`,
`AIConversationContentLockedException::$conversationId`). A locked conversation is not claimed; a run that meets the
lock at a step boundary stops silently (`AgentRunRelease::afterContentLocked()`: idle, the turn stays owed, no attempt
counted); handlers (compaction, finalize, summarize, screening, resume, background jobs) and the reaper skip it, the
max-age expiry never fails it, and the owed-compaction selection passes over it (up to
`AIConversationsService::PRIVATE_LOCKED_SKIP_PAGES` batches per run), so locked conversations never take the places of
open ones. A background job's check moves to later; a `tool.call` job is dispatched again after
`AgentToolCallBackgroundJobHandler::LOCKED_CONTENT_RETRY_DELAY_SECONDS` (60). Lists and reports show no title or
outcome of a locked conversation (null). The symptom: `IDLE`, an owner message unanswered, `agentTurnOwedAt` set,
`resumeAttempts` unchanged, no `turnEnd` and no error row; the owed-turn pass drives it once the application reports
the content unlocked. A write that cannot be encoded is not made in plain text.

## 8. Errors

Work on a private conversation runs inside the issues log's private content scope (mgamadeus/ddd 4.15:
`IssuesLogService::runInPrivateContentScope()`, `markPrivateContentThrowable()`): an error is logged with its class
and place only, also when it is logged later.

## 9. Converting an existing conversation

Since 3.35.0. `AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation(AIConversation $conversation, bool
$makeContentPrivate, bool $areMemoriesConverted = true)` (shorthand `AIConversation::changeContentPrivacy()`) brings
every stored text of a root conversation and of its delegated children (found recursively through
`delegatedFromMessageId`) into the form of the new state, and returns an `AIConversationContentPrivacyChangeResult`.

**Transaction rule.** It runs only inside the caller's open transaction (else
`AIConversationContentPrivacyChangeRefusedException`, `refusalCode` `AIConversationContentPrivacyChangeRefusedException::CODE_NO_OPEN_TRANSACTION`) and never begins or
commits one: a rollback of the caller leaves every row as before (then reload the conversation: its in-memory
setting was switched). It locks the root's row and each child's row `FOR UPDATE` first, so no run claims them until
the caller's transaction ends.

**Refused** (409, `AIConversationContentPrivacyChangeRefusedException`, message without content, listed in
`i18n/server-messages.json`): a delegated child given as root (`AIConversationContentPrivacyChangeRefusedException::CODE_DELEGATED_CHILD`; the change runs once per root — two roots of
a space are two calls), and a turn in progress on the root or a child (`AIConversationContentPrivacyChangeRefusedException::CODE_TURN_IN_PROGRESS`, `AIConversationContentPrivacyChangeRefusedException::$blockingConversationId`):
`runState` `RUNNING`, `AWAITING_DELEGATES` or `QUEUED`, `agentTurnOwedAt` set on a row that has not ended, or a root
at rest whose turn is still underway (`AIConversationRunClaimsService::isTurnStillUnderwayWhileIdle()`: unfinished
waking work, a resume waiting). An ended run (`FAILED`, `COMPLETED`, `CANCELLED`) is at rest and never refuses.
Without the key of a converted conversation: `AIConversationContentLockedException` (both directions need it).

**The direction is the parameter.** The old state is never read from `isConversationContentPrivate()`. While the call
runs, the codec follows the target (`AIConversationContentCodecService::enterContentPrivacyChangeOfConversation()` /
`AIConversationContentCodecService::restoreContentPrivacyChangeOfConversation()`,
`AIConversationContentCodecService::findContentPrivacyTargetOfChangeInProgress()`), and every encode path and the
entity mapping ask `AIConversationContentCodecService::resolveContentPrivacyOfConversation()` (the target first, then
`isConversationContentPrivate()`). So both orders of an application's own binding work: open → private, bind first
and call (the still-open values are read as plain and encoded once); private → open, call first and unbind after (the
old key decodes, nothing is encoded again). The conversion writes with targeted `UPDATE`s of the named columns, past
the entity mapping, through the codec's explicit methods
(`AIConversationContentCodecService::encodeTextForContentPrivacyChange()`,
`AIConversationContentCodecService::encodeJsonContentForContentPrivacyChange()`,
`AIConversationContentCodecService::calculateKeyedContentHashForContentPrivacyChange()`,
`AIConversationContentCodecService::assertContentKeyOfConversationAvailable()`).

**Steps** (each a protected method of the service, overridable by a same-path subclass):

1. Going private: delete what a private conversation does not keep (`deleteRecordsNotKeptByPrivateConversations()`):
   `AIConversationTraceEvents` rows of the conversations and of their voice calls; `AIConversationMessageEmbeddings`
   of their messages; the zero vector for `AIConversationCompactionNodes.summaryEmbedding`; `argumentsSummary` and
   `reason` of `AgentWriteToolCalls` set to NULL; `diffPreview` and `diffStorageKey` of `AIConversationFileChanges`
   set to NULL, an `INLINE` / `STORED` diff becomes `UNAVAILABLE` (the stored diff objects are named in
   `AIConversationContentPrivacyChangeResult::$diffStorageKeysToErase`; erase them AFTER the commit with
   `AIConversationContentPrivacyChangeService::eraseStoredDiffsAfterCommit()`); the scorecards
   (`deleteScorecardsOfConversations()`: the package writes none, a quality component that stores them deletes them
   there); the cached activity lines and turn feeds (`AgentActivityLinesService::forgetCachedActivityLinesOfRootConversation()`),
   the cached base prompt (`AgentBaseSystemPromptCacheService::forgetCachedPromptsOfConversation()`) and the client-tool
   requests (`AgentClientToolRequestsService::forgetRequestsOfConversation()`) — caches take no part in the
   transaction; forgetting them costs a rebuild only. The full request snapshot, the raw response and the retry record
   (`AIConversationContentPrivacyChangeService::REQUEST_SNAPSHOT_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS`) and the
   record-change capture of a tool call (`AIConversationContentPrivacyChangeService::TOOL_CALL_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS`)
   are dropped from the documents during step 3.
2. Keys built from text (`recalculateStepConfirmationKeys()`): a step's `contentHash` is recalculated from its tool
   and arguments; it also tells in which state the row was written (plain or keyed). Going private keys `contentHash`,
   `targetKey` and `linesHash` of an open row; going open sets the plain `contentHash` of a private row and leaves
   `targetKey` and `linesHash` keyed (their texts are not stored: a newer step of the same target then does not
   replace it, and a click finds its lines changed and asks the tool again). A changed `contentHash` is also replaced
   in the documents and texts of the conversation (the step's widget carries the hash the click sends back). The
   `bundleHash` of a step card already posted to an external chat is not rewritten: such a list answers "changed" and
   is asked again.
3. Every column of `AIConversationContentFields` that names its conversation (`convertContentFieldsOfConversations()`),
   value by value and in batches by id (`AIConversationContentPrivacyChangeService::CONVERSION_BATCH_ROWS`): an
   encoded value is never encoded again, an open value never decoded; an unchanged value is not written.
4. `recalculateBackgroundToolCallArgumentsHashes()` (md5 open, keyed hash of the root private, from the arguments of
   the call's message), `recalculateTurnEventKeys()` (the event key from the subject open, from its keyed hash
   private; a key another event holds already keeps that event, the converted duplicate is deleted),
   `recalculateConnectionContentHashes()` (an approval request's hash from its capability, operation and step
   arguments; its actions take it over; an action without a request has no stored arguments: going private clears its
   hash, going open leaves it).
5. Memories (`convertMemoriesOfConversations()`, below), unless `$areMemoriesConverted` is false.
6. `convertApplicationRecordsOfConversations()`: the hook for an application's own tables of conversation content
   (default nothing; a repository replaced at the same path that keeps private content in an own encrypted column
   is converted here or by the host itself — the package writes its own encoded form into the package columns),
   then `storeContentPrivacyOfConversations()` writes `contextRetentionSettings.isContentPrivate`
   (true, or removed for open) on every converted conversation.

**Memories ownership.** By default the package converts the memories whose source message belongs to a converted
conversation: `content` and `subject` in the new form; `contentHash` (and so the dedup key of scope key and content hash)
recalculated — `AgentMemoryStoreService::calculatePrivateMemoryContentHash()` private,
`AgentMemoriesService::calculateMemoryContentHash()` open. Going private a memory belongs to the conversation's
space (an account-wide memory is moved there), its embedding becomes the zero vector, and a memory of a conversation
without a space is deleted (a private conversation keeps none). **Dedup collision:** a current memory whose new key a
current memory of its scope already holds is retired (`validTo`, `invalidatedAt` now, `supersededByMemoryId` = the
holder): the memory that held the key first stays, as when a memory is replaced. An application that keeps memories
of private conversations in its own encrypted store (a same-path memory repository) passes
`$areMemoriesConverted` false — no `AgentMemories` row and no memory hash is touched,
`AIConversationContentPrivacyChangeResult::$memoriesLeftToTheApplication` says so — or overrides
`convertMemoriesOfConversations()` to convert its own rows.

**Going open** regenerates nothing. Message embeddings stay deleted (the recall's vector search does not find the
older messages; keyword search does); compaction nodes and memories keep the zero vector until the embedding repair
(`AIConversationEmbeddingsRepairService`, it skips encoded texts only) embeds their now plain text.

**After the commit** the host compacts the tables the result names
(`AIConversationContentPrivacyChangeResult::getTableNamesToCompact()`: `AIConversationContentPrivacyChangeResult::$writtenTableNames` and
`AIConversationContentPrivacyChangeResult::$deletedFromTableNames`): `VACUUM FULL` on PostgreSQL, `OPTIMIZE TABLE` on
MariaDB, so no old row version keeps the former form; then erases the stored diffs. The result carries no content:
`AIConversationContentPrivacyChangeResult::$convertedConversationIds`, `AIConversationContentPrivacyChangeResult::$madeContentPrivate`,
`AIConversationContentPrivacyChangeResult::$convertedValueCount`, `AIConversationContentPrivacyChangeResult::$recalculatedKeyCount`,
`AIConversationContentPrivacyChangeResult::$deletedRowCount`, `AIConversationContentPrivacyChangeResult::$clearedRowCount`,
`AIConversationContentPrivacyChangeResult::$convertedMemoryCount`, `AIConversationContentPrivacyChangeResult::$retiredMemoryCount`.
No text reaches a log, a trace, an issues event or an exception message: the work runs inside the issues log's
private content scope.

```php
$connection = EntityManagerFactory::getInstance()->getConnection();
$connection->beginTransaction();
try {
    $applicationPrivacyBinding->bindAsPrivate($conversation);           // open → private: bind first
    $result = $aiConversationContentPrivacyChangeService->changeContentPrivacyOfConversation($conversation, true);
    $connection->commit();
} catch (Throwable $throwable) {
    $connection->rollBack();
    throw $throwable;
}
$aiConversationContentPrivacyChangeService->eraseStoredDiffsAfterCommit($result);
// then VACUUM FULL / OPTIMIZE TABLE on $result->getTableNamesToCompact()
```

**Marker test.** `DDD\Testing\Agents\Privacy\PrivateConversationConversionMarkerTestCase` (shipped): an application's
suite subclasses it (`createOpenRootConversation()`; `seedApplicationRowsOfConversation()` and
`getApplicationTableNamesHoldingConversationContent()` for its own tables); it seeds
`PrivateConversationConversionMarkerTestCase::MARKER_TEXT` into every content column, converts to private, and fails
when any searched row still holds it in plain text. The application's bootstrap boots its kernel, a throwaway database
and its codec with a key.

