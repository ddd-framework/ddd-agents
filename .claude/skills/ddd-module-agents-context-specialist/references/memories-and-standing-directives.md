# Memories and standing directives

**Reader:** host developer

Contents: 1. What belongs in a memory · 2. What the core asks of the host · 3. Standing directives in the model
input · 4. Episodic history · 5. Moments in memories · 6. Host checklist (own memory component) · 7. The package's
memory store · 8. The memory store as the host port (a store over the host's own rows)

The core asks its memory questions through `AgentMemoriesService`; every answer comes from the memory store
`AgentMemoryStoreService`, the host port. `AI.agentMemory.enabled` (`config/app/AI/agentMemory.php`, default off) means
"memory is on", not "the package's table is used". Off: every method of `AgentMemoriesService` answers "no memory",
nothing reads or writes a memory row, the memory tools are not offered. On: three ways to back it:

- **The package's memory store** (section 7): the default store over the package's table. Switch memory on once the
  table exists. It stores, curates and recalls memories and brings the memory tools.
- **A store over the host's own rows** (section 8): a same-path subclass of `AgentMemoryStoreService` that answers the
  port from the host's entity, with memory switched on and no package table. Tools, curation, repair and purge reach it
  unchanged.
- **The host's own memory component**: a same-path subclass of `AgentMemoriesService` under the host's root namespace
  that overrides the methods (the switch stays off) — still supported.

This reference says what the core asks, where the answers land in the model input, and how the package's store works.

## 1. What belongs in a memory

A memory holds only the durable, unstructured residual that has no field anywhere: a way the owner wants to be
addressed, a rule for the agent's own replies, a soft fact or approach of the owner. Anything with a home in the host's
structured data (settings, records a tool edits) is edited there through its tool and never copied into a memory: a
copy drifts from the source of truth. Standing directives are the one kind the core injects on every call; the rest is
searched on demand.

## 2. What the core asks of the host

| Method of `AgentMemoriesService` | Called | Default |
|---|---|---|
| `findStandingDirectivesForAgentSpace($accountId, $agentSpace)` | while building the model input (phase J), once per conversation object, again only after a call of a tool declaring `MCPToolWritesAgentMemoryOnly` completed | null (the store: its current directives) |
| `curateConversationAfterTurn($conversation, $async)` | after an owner turn of a root that ended with nothing new arriving during it (`AIConversationTurnEndFollowUpsService`), with `$async = true`; a failure is swallowed | nothing (the store: `AgentMemoryCurateMessage`) |
| `findSimilarMemories($query, $accountId, $agentSpace, $limit)` | by `SemanticSearchService::searchMemory()` | empty `AgentMemoryHits` (the store: its nearest memories) |
| `getEmbeddingRepairTargets()` | by the embedding repair ([recall-and-search.md](recall-and-search.md)) | empty `AgentEmbeddingRepairTargets` (the store: its table) |

`$agentSpace` null means the account-wide entries only, never those of the account's spaces.

The core itself calls the conversation-aware variants, `AgentMemoriesService::findStandingDirectivesReadByConversation()`
(the model input, the reply-language decision, a voice call's briefing) and
`AgentMemoriesService::findSimilarMemoriesReadByConversation()` (the memory tools): for an open conversation and
without an application codec they answer what the methods above answer (a host override of those keeps working);
an open conversation never reads a memory of a private one (private-conversations.md, section "Memories").

## 3. Standing directives in the model input

- `AgentStandingDirectives::$directivesBlock` is appended as the MEMORY_DIRECTIVES segment exactly as returned, after
  the time rule and the owner presence, before the episodic history: the block carries its own leading separator and
  header.
- With the memory store the block is `AgentMemories::toDirectivesBlock()`: `"\n\n"`, the header line, then one
  `- <directive>` line each. The header line is an override point of the port: the protected
  `AgentMemoriesService::getDirectivesBlockHeader()` answers `AgentMemories::DIRECTIVES_BLOCK_HEADER`
  (`# Standing instructions of the owner — always follow them`); a same-path subclass with its own word for the owner
  answers its own line, and only that line changes. The voice briefing reads the same block. The line sits in the
  cached prefix: answer the same line for every conversation. A host that overrides
  `findStandingDirectivesForAgentSpace()` itself writes its own header and never reaches this method.
- `AIConversation::findMemoryDirectivesBlock()` memoizes the block on the conversation object under a key of account,
  space and the number of completed calls of the tools declaring `MCPToolWritesAgentMemoryOnly`. **Trap:** a host
  memory tool without the attribute never refreshes the block within one conversation object; its change reaches the
  model with the next conversation object (the next run). Put the attribute on the host's memory tools (only on tools
  whose sole writes are memory rows: the same attribute lets a call run inline beside forked calls).
- Under `onceWhenChanged` the block is part of the epoch record; a change arrives once as a `standing-instructions`
  note that replaces the directives of the instructions ([volatile-context-once-per-change.md](volatile-context-once-per-change.md)). Under `everyCall` a
  change rewrites the prefix from that segment on.
- `AgentStandingDirectives::$newestValidFrom` lets the reply-language decision weigh a directive against the age of the
  conversation's anchor (decisions-and-guards skill).

Keep the block short and stable in byte order (sort the directives): it sits in the cached prefix of every call of the
space.

## 4. Episodic history

At creation a root gets a narrative of recent sessions (`AIConversationsService::composeAndPersistEpisodicHistory()` →
`AIConversations::buildEpisodicHistoryText()`), stored on `AIConversation::$episodicHistory` and rendered as the
EPISODIC_HISTORY segment for the whole conversation:

- the `EPISODIC_RECENT_WINDOW_SIZE` (5) newest sessions of the space (without a space: across all spaces of the account) that hold a
  usable summary and are not private (a private conversation's summary never reaches another conversation's prompt), one line each with date, title, outcome and `#conversationId`;
- up to `EPISODIC_SURVIVOR_CAP` (3) older sessions whose summary importance is at least
  `EPISODIC_SURVIVOR_MIN_IMPORTANCE` (4);
- a closing line that points the model at the host's recall tools.

It is never re-read during the conversation, so it never moves the prefix. A purpose that loads earlier sessions itself
(`AIConversationPurpose::$loadsEarlierSessionsItself`) gets none; a delegation child never gets one. The pointer line
names no tool: a host that binds recall tools states them by overriding
`AIConversations::getSentenceOnReadingASessionInFull()` in its same-path subclass of `AIConversations`. The text is
stored once per conversation, so a conversation that has it keeps the sentence it was written with.

## 5. Moments in memories

A memory that records when something was said keeps the instant and the zone it was read in; the zone of a call is
`AgentToolCallProvenance::getTimezone()` and a recorded call's zone is on its request snapshot
([owner-presence-device-and-time.md](owner-presence-device-and-time.md)).

## 6. Host checklist (own memory component)

1. Same-path subclass of `AgentMemoriesService` (template in [SKILL.md](../SKILL.md)).
2. The memory tools the model calls, in a skill of the host that loads on demand, not as tools offered on every call
   (tools and skills-and-purposes skills): an always-offered tool's schema is sent and billed again on every call, and a
   long flat tool list weakens a cheap model's tool choice, while memory operations are rare. Only tools declaring
   `MCPToolWritesAgentMemoryOnly` refresh the directives within a run.
3. An embedding provider (`AITextEmbeddingsService` subclass) if `findSimilarMemories()` is vector-based, and the
   memory table in `getEmbeddingRepairTargets()` (with a store subclass: `AgentMemoryStoreService::getEmbeddingRepairTargets()`).
4. Curation off the critical path: `curateConversationAfterTurn()` is called with `$async = true`; dispatch a message,
   never run model calls inline.

## 7. The package's memory store

**Switch it on.** Create the table `AgentMemories` (the schema diff of the framework lists it; the generated model is
`DBAgentMemoryModel`), then ship `config/app/AI/agentMemory.php` with `'enabled' => true` (the file replaces the
package's whole). Run the compaction transport's worker: the curation message travels there. With an embedding provider
(`AITextEmbeddingsService` subclass) the search is semantic; without one a memory is stored with the zero vector, the
search falls back to a text match, and the embedding repair re-embeds the rows once a provider exists.

**What a memory is** (`AgentMemory`, set `AgentMemories`, service `AgentMemoryStoreService`):

| Column | Meaning |
|---|---|
| `accountId` | account level: the owning account and its read-rights anchor; a memory of a space: who stated it (provenance only, never a filter; may be empty = author unknown) |
| `agentSpaceId` | the space of a memory about the business; empty = account level (a memory about the owner as a person, or one said without a space) |
| `memoryType` | `DIRECTIVE` (injected into every conversation of its scope), `FACT`, `SOLUTION` (searched on demand) |
| `subject` | `USER` (about the owner as a person → account level) or `BUSINESS` (→ the conversation's space); `TEXT`, stored encoded for a memory of a private conversation |
| `content`, `embedding` | the text (at most 1000 characters) and its vector (1536 dimensions; the zero vector when none was generated) |
| `source` | `USER_STATED`, `AGENT_INFERRED`, `ADMIN_CONFIG`, `USER_MANUAL` |
| `validFrom`, `validTo`, `invalidatedAt`, `supersededByMemoryId` | bitemporal: a newer value closes the old row, nothing is deleted |
| `contentHash`, `scopeKey`, generated `virtualCurrentDedupKey` (unique) | at most one current row per scope (`s:<space>` / `a:<account>`) and content; the hash is `AgentMemoriesService::calculateMemoryContentHash()` (default the md5 of `AgentMemory::normalizeContentForHash()`); a memory of a private conversation carries the keyed hash of its space (`AgentMemoryStoreService::calculatePrivateMemoryContentHash()`, private-conversations.md) |
| `sourceMessageId`, `sourceInstant`, `sourceTimezone` | where and when the memory was said |

Memories outlive the conversation they came from: the owner's delete is soft (`AIConversation::$deletedAt`), so
`sourceMessageId` keeps pointing at a message row that exists; a link "open the source conversation" gets 404 from
`findVisibleToCustomer()` and says "conversation deleted".

A read "for a space" returns the reading account's account-level rows and EVERY row of that space, never those of
another space.

**Space memories are shared.** A memory of a space (subject `BUSINESS`) belongs to the space, not to the account that
stated it: everyone who may use the space lists, searches, finds as a duplicate, supersedes and forgets it. In a
personal space that is its owner alone (nothing changes); in a shared space (a team space) every member of its audience;
in an application's own space whoever the application lets read it. A memory of the account level (subject `USER`)
stays its account's and holds in every space of the account (in a shared conversation it stays out, see the data-flow
rule of `keepOnlyMemoriesFitForConversationSpaceId()`).

- **Read rights** (`DBAgentMemory` → `AgentAccountRightsService::applyAgentMemoryReadRights()`): an account-level row by
  the account rule (`applyNonAdminAccountCondition()`, an application's hierarchy included); a space row when the
  reader may read the space — the read rights of the space repository (`DBAgentSpace::applyReadRightsQuery()`, an
  application's override included) embedded as a subquery, asked fresh on every read. The conditions of that rule count
  even when it returns false. Fail closed: a space rule that adds no condition opens every space only to a reader of
  every space (`isAccountReaderOfAllAgentSpaces()`); anyone else then reads the memories of the spaces it owns
  (`accountId` of the space) and of the shared spaces of its audiences, never all
  (`buildAgentSpaceMemoryConditionOfAuthenticatedAccount()`). Never a row of another account's personal space, never
  one of a shared space whose audience the reader does not belong to — the author included once it left the audience;
  both exclusions skip only a reader of every memory, so narrowing that predicate brings them back also for a reader of
  every agent row. A reader of every memory (`AgentAccountRightsService::isAccountReaderOfAllAgentMemories()`, default: a reader of every
  agent row) reads all. An application whose account condition joins tables of its own gets that condition on every
  row (narrower, never wider) and overrides `applyAgentMemoryReadRights()` to open its space memories.
- **Embedded space rule:** the space repository's rule goes into the memory query as a subquery
  (`AgentAccountRightsService::buildSubqueryDqlWithParametersMovedToQuery()`): its alias is renamed and every parameter
  of the rule moves under a name of its own (`<subquery alias>_<name>`), so a rule may name its parameters freely (also
  after the alias, `:AgentSpace_ownAccountId`), use positional ones, or reuse a name the memory rights set.
- **Host checks:** `isAccountReaderOfAllAgentMemories()` defaults to `isAccountReaderOfAllAgentRows()`; a host where
  that is true for every admin but whose own read rights are narrower opens USER memories and personal spaces of all
  accounts to them — override it to return false. The exclusion of other accounts' personal spaces relies on
  `AgentSpaceAnchors` rows: a host without anchor rows has no such protection for a reader of every agent row (with a
  narrowed memory predicate) and excludes personal spaces itself through its own columns (its space read rule or an
  override of `applyAgentMemoryReadRights()`).
- **Provenance:** `accountId` of a space memory says who stated it. It is never compared by a read, the dedup or the
  curation, and it may be empty: rows without an author are read, searched, deduplicated, superseded, forgotten and
  shown (the memory line names no author) like any other. The foreign key to `Accounts` deletes in cascade: a hard
  delete of an account removes the space memories it stated, also those the other members of a shared space read; a
  host that wants them kept clears `accountId` of the account's space rows before the delete.
- **Dedup per space:** the unique dedup key of a space memory is its scope key (`s:` and the space id) with the
  content hash. `findCurrentDuplicateOfContent()`
  looks the space up without the account, so two members stating the same sentence find one row. The write of a new
  memory (`persistMemory()`, `persistMemoryFromConversation()`) reads the key of the unique index (scope key and content
  hash) before the insert and answers with the current memory that holds it
  (`DBAgentMemories::findCurrentMemoryByScopeKeyAndContentHashIgnoringRights()`): a duplicate lookup that missed the
  row (a host's own hash, a row the caller's rights hide) never ends in a violation of `uniq_virtualCurrentDedupKey`,
  so a surrounding transaction stays usable. Only two writes at the same moment still meet the violation; the insert
  catches it and answers with the same row. A new memory is written with a strict insert, an edit with an update (an
  edit to content another current memory of the scope holds still throws).
- **A conversation converted open ↔ private** (`AIConversationContentPrivacyChangeService`): its memories follow by
  default — content and subject re-encoded or decoded, `contentHash` recalculated (keyed hash of the space private,
  `AgentMemoriesService::calculateMemoryContentHash()` open), an account-wide memory moved into the conversation's space
  when it goes private (deleted when the conversation has no space). A current memory whose new key a current memory
  of its scope holds already is retired, superseded by the holder (the older one stays). A host whose memories of
  private conversations live in its own store passes `$areMemoriesConverted` false or overrides
  `convertMemoriesOfConversations()`; private-conversations.md, section 9.

**Curation** (`AgentMemoryCurationService`, model calls in `AgentMemoryCurationModelCallsService`): after an owner turn
of a conversation where the owner was present (never a scheduled, background, delegated, supervisor or evaluation run,
a private conversation only into its own space, encoded and without an embedding: private-conversations.md, section
"Memories"),
`AgentMemoryCurateMessage` (compaction transport) harvests the new owner messages since the last harvest:

1. **Extraction** (`ArgusAgentMemoryExtraction`, prompt `AI.Memory.Extract`): candidate memories of the new messages,
   with the earlier messages as read-only context. `AI.agentMemory.structuredHomes` (string list) names the host's data
   with a home of its own (opening hours, products, a writing setting …); such data is never copied into a memory.
2. **Reconciliation** (`ArgusAgentMemoryReconcile`, prompts `AI.Memory.Reconcile` and, for a candidate that settles a
   raised contradiction, `AI.Memory.ReconcileResolution`): ADD / UPDATE / INVALIDATE / NOOP / CONFLICT against the
   nearest stored memories of the scope (and every current directive when a candidate is a directive).
3. **Apply**: ADD stores unless the scope holds the same content; UPDATE / INVALIDATE store the successor and close the
   target (a target whose label or first words do not match falls back to an ADD). The successor's text is the
   operation's `content` alone, so the prompt has an UPDATE restate everything the target states plus the new detail,
   and has a candidate that only shares a word with a neighbour ADDed; a host that overrides `AI.Memory.Reconcile`
   keeps both rules, or an UPDATE deletes the target's other statements. CONFLICT stores nothing and appends a
   `MEMORY_CONFLICT` signal (with where and when the old value was said, `AI.Memory.ConflictExcerpt`) so the agent asks
   the owner, and resumes the conversation. The where and when is an `AgentMemoryConflictProvenance`, built with
   `newInstance()`: an application that words the age of the old value its own way (`describeStatedAgo()`) puts a
   subclass at the same path.

Every content is written in the owner's interface language (`AgentSpacesService::resolveUserLanguageCode()`); the
costs are booked under `AI.MEMORY.EXTRACT.CANDIDATES` and `AI.MEMORY.RECONCILE.DECIDE` inside the envelope
`ENVELOPE.AI.MEMORY.CURATE`, billed to the space's billing entity. A model that gives no answer puts the harvest back
(at most five times); a turn still running defers it.

**The model calls of a curation** are on its results, so an application that evaluates its curator can read a failed
check of what was stored against what the model received and answered. Every attempt is one
`AgentMemoryCurationModelCall` (`Entities/Conversations/Memories/Curation/`): `stage` (`STAGE_EXTRACTION`,
`STAGE_RECONCILIATION`, `STAGE_CONFLICT_RESOLUTION`), `aiModelName` (the model that ran), `requestBody` (the body as
sent), `rawResultText`, `rawResponse` (the provider's whole answer, decoded), `inputTokens`, `outputTokens` and
`attempt` (2 = the repetition after an answer of the wrong shape). Only the request body is kept: the headers carry the
egress authentication and are never copied. The record is read from what the language-model trait of `mgamadeus/ddd-ai`
keeps of the last call (the `body` of `lastRequestPayload`, `lastRawResponse`, `getLastInputTokens()`,
`getLastOutputTokens()`, `getAIModel()`) by `ArgusAgentMemoryCurationCall::buildModelCallOfAttempt()`; each call class
names its stage (`getCurationStage()`). An application that measures its curation on several models chooses the
model of each call with `ArgusAgentMemoryCurationCall::useAIModel()` in an override of
`AgentMemoryCurationModelCallsService::loadCall()`; the record then names that model.

| Result | Carries |
|---|---|
| `AgentMemoryCurationResult::$modelCalls` (of `extractCandidates()`, `reconcileCandidatesRoutingByResolution()`) | every attempt of `loadWithParseRetry()`, also the one whose answer was thrown away; `mergeResult()` appends the other side's calls, so the reconciliation's calls come before the conflict resolution's |
| `AgentMemoryReconcileResult::$modelCalls` (of `curateAndApply()`, `curateConversation()`) | every call of the pass in call order: the extraction, then the reconciliation and the conflict resolution; the extraction alone when it found no candidate; none when the pass had no delta |

`AgentMemoryCurationModelCalls` (an object set keyed by object: two attempts with identical content are both kept)
gives `getModelCallsOfStage()`, `sumInputTokens()` and `sumOutputTokens()` for the tokens per stage. The calls are
always recorded; they hold the request bodies of one pass in memory until the result is dropped. Not recorded: the
conflict excerpt (`ArgusAgentMemoryConflictExcerpt`, made while the conflict signal is written), and the calls of a
pass that throws `AgentMemoryCurationUnavailableException` (no answer after the repetition).

**Tools** (`AgentMemoryMCPPackage`, id `agent.memory`, skill `Agent.Memory`, bound in the package's default
`skillPackages.php`): `listMemories`, `searchMemory`, `remember`, `updateMemory`, `forget`. The account is the one the
call acts for; the space defaults to the conversation's. In a private conversation the tools keep everything in its
space and never embed (`remember` stores encoded, `searchMemory` ranks by shared words; private-conversations.md,
section "Memories"). The three writes declare `MCPToolWritesAgentMemoryOnly`, so a
new directive reaches the running conversation. The package class carries `MCPToolAlwaysLoad`: the five tools load
with the skill `Agent.Memory` also when a conversation loads tools lazily (`loadToolsOnSkillLoad: false`), and stay
evictable. The skill's `decisionCriteria` keeps it out of a decision another skill records with its own tool (a
declined topic, a setting): the decision model loads that skill, not `searchMemory` / `remember`. Once loaded, the skill text and the `remember` description say the same: such a decision (a declined topic, an entry of a shared list or catalog, a setting) is recorded with the owning skill's tool after `loadSkills`, never as a memory. Under eager loading (the default) and under append-only loading a skill brings all its tools anyway, so the
attribute changes nothing there; under lazy loading the five schemas cost about 1,155 tokens (chars / 4 of their
wire schemas, as `ToolDefinition::$residentSchemaTokens` counts; about 1,240 in a conversation with a space, whose
schemas carry the note on the space argument) in every call while the skill is loaded.

Every tool answers with memory lines (`AgentMemoriesMcpResponseDto::toLlmMarkdown()` → `AgentMemory::toLlmMarkdown()`):
`- #<id> [<type>/<scope>] "<content>" (<source>; <age>)`. The scope is `account` for a memory of the account; for a
memory of a space it is what `AgentSpacesService::buildAgentSpaceLabelForTheModel($agentSpaceId)` answers (default
`space:<id>`), asked once per line. An application that knows the space under its own term and id answers those (the
id its tools take). The directives block, the curation's neighbour lines and the memory hits of the search carry no
space. While the store is off the package reports itself unavailable
(`MCPPackage::isAvailable()`): the binding leaves it out, the skill disappears, and a direct call is refused. A host
whose `skillPackages.php` replaces the package's file lists `AISkill::AGENT_MEMORY => [AgentMemoryMCPPackage::class]` itself.

**Adopting the store with an existing memory table.** A host that already keeps memories in its own table maps the
store onto it through `tableNames` (its database config, `Base.Repo.database.tableNames`) only when the columns match the table above;
otherwise it keeps its own component. Every statement on the memory table takes the name from the model
(`DBAgentMemoryModel::getTableName()` for the raw closing and forgetting of the store, the model class in the DQL of the
repositories, the embedding repair and the purge's column list): after the models are regenerated
(`app:generate-doctrine-models-for-entities`) every path uses the mapped table, no hardcoded name remains. A host's
generated column `virtualCurrentDedupKey` written as `IF(validTo IS NULL AND invalidatedAt IS NULL, CONCAT_WS('|',
scopeKey, contentHash), NULL) STORED` computes the same key; `app:agent:check-installation` compares tables only and
says nothing about it, while the framework's schema diff (MariaDB) reports it as a MODIFY of the virtual column
(`generationExpression`, DESTRUCTIVE: a DROP and an ADD of the column). Applying it is optional; on MariaDB the DROP takes
the unique index on the column with it, and the next diff adds it back (`uniq_virtualCurrentDedupKey`) — apply that one
too, or keep the host's expression.

**Undo after a truncation (since 3.36.0).** A truncation (`AIConversationMessagesService::truncateFrom()`) never touches memories: they
may belong to a whole space. A host that wants them undone checks the rights of the acting account and calls, after the
truncation:

```php
/** @var AgentMemoryStoreService $agentMemoryStoreService */
$agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
$truncationUndoResult = $agentMemoryStoreService->undoMemoriesOfTruncatedMessages($conversation);
```

It closes the current memories whose `sourceMessageId` is a truncated message of the conversation or of a sub-agent below it
(`AIConversationMessagesService::findTruncatedMessageIdsOfDelegationTree()`, `AIConversationMessagesService::filterTruncatedMessageIds()`) and opens the
ones they had superseded. The result (`AgentMemoriesTruncationUndoResult`: `retiredMemoryIds`, `reopenedMemoryIds`,
`duplicateMemoryIds`, `hasChanges()`) holds ids only.

| Case | After the call |
|---|---|
| A superseded by B, B by C; B and C from truncated messages | A is current |
| the same, B from a kept message | B is current, A stays closed |
| B truncated, but superseded by C from a kept message | C stays current, A and B stay closed |
| forgotten, or superseded by a memory that still counts | stays closed |
| A superseded by B from a truncated message, and B forgotten since | A is current, B stays closed |
| edited by hand (`SOURCE_USER_MANUAL`) | counts as kept |
| a current memory of the scope has the content of the one to open | the current one stays; the closed one points at it (`duplicateMemoryIds`) |

It runs in its own transaction or inside the caller's, which no key violation breaks; a second call changes nothing.
With memory off or without the package's table the result is empty.

Limits, because the store does not record them: `forget` stores no message, so a memory a truncated message made the
agent forget stays closed; `updateMemory` edits in place, the text before is gone; a memory superseded by one that
existed already carries that one's source message; a fact stated in a truncated message and again in a kept one is one row
with the first message as its source, so it is closed. A curation that runs during the truncation may store a memory
afterwards: call again. Standing directives already loaded on a conversation object are read anew with the next object.

## 8. The memory store as the host port

`AgentMemoryStoreService` is the one place that names the memory table: the core's questions, the memory tools, the
curation, the embedding repair (`getEmbeddingRepairTargets()`) and the evaluation purge (`getColumnsNotPurgedByEvalPurge()`,
merged into `AIConversationEvalPurgeService::getColumnsNotPurged()`) all ask it. A contract test keeps every other
class of the package off the memory model.

A host whose memories live in rows of its own puts a same-path subclass of the store under its root namespace and
switches memory on. It answers the port from its rows and fills `AgentMemory` as the carrier: `id` = the host row's
id, `accountId` / `agentSpaceId` the scope, `memoryType`, `content`, `validFrom` / `validTo`. The scope arguments stay
`(int $accountId, ?int $agentSpaceId)`; an empty space means account level, and a read for a space returns the
account-level rows of the account plus every row of that space (whoever stated it).

| Port method | Answers |
|---|---|
| `findCurrentMemoriesForScope()`, `findCurrentDirectivesForScope()` | the current memories / directives of a scope, newest first |
| `findSimilarMemories()` | the nearest (or text-matching) current memories of a scope |
| `findCurrentMemoriesReadByConversation()`, `findCurrentDirectivesReadByConversation()`, `findSimilarMemoriesReadByConversation()` | the same reads for a reading conversation: an open one leaves out the memories of private conversations, a private one adds those of its space (decoded, ranked by shared words); for an open conversation without a codec the reads above |
| `findCurrentDuplicateOfContent()` | the current memory of exactly this scope with the same content, or null |
| `persistMemory()`, `embedMemory()` | the write of a memory (the curation and the `remember` / `updateMemory` tools) |
| `findCurrentDuplicateOfContentFromConversation()`, `persistMemoryFromConversation()`, `isMemoryReadableByConversation()` | the duplicate lookup, the write and the read check for a memory stated in a conversation (a private one: its space, encoded, keyed hash, no embedding) |
| `closeValidityWindow()`, `invalidateMemory()` | close a row for its successor; forget a memory (`forget`) |
| `undoMemoriesOfTruncatedMessages()` | close the memories learned from truncated messages and open the ones they superseded (section 7, "Undo after a truncation"); the default finds nothing without the package's table, so a host store with own rows overrides it when its host offers the undo |
| `find()` | one memory by the host row's id, under the caller's rights |
| `getEmbeddingRepairTargets()` | the tables the embedding repair covers; [] for none |
| `getColumnsNotPurgedByEvalPurge()` | the host table's columns that point at a conversation row and are no purge step; [] for none |

`curateConversationAfterTurn()` and `isConversationCuratable()` stay as they are unless the host curates differently.
The test fixture `tests/Domain/AI/Services/Conversations/Memories/HostBackedAgentMemoryStoreService.php` shows a store
over another entity's rows.
