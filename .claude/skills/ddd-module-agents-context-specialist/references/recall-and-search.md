# Recall and search

**Reader:** host developer and package maintainer

Contents: 1. The one primitive · 2. The pipeline · 3. Scope · 4. Embeddings · 5. Endpoints and recall tools ·
6. Cost · 7. Symptoms

## 1. The one primitive

`SemanticSearchService` serves every recall surface: the in-conversation search box, the "search all my chats"
search, and a host's recall tools for the agent. They differ in what they search, the excerpt size and the output
shape; retrieval, fusion, rerank and excerpting are shared.

| Method | Searches |
|---|---|
| `searchWithinConversation()` | one conversation, optionally a turn range (`RecallTurnRange::resolveFromPhrasing()` turns "at the beginning" into an index window — a filter, not a boost) |
| `searchAcrossConversations()` | every conversation of one account, at most `MAX_HITS_PER_CONVERSATION` (2) hits per conversation |
| `searchAcrossConversationsGrouped()` | the same, grouped per conversation with its stored summary as title (`AIConversationSearchGroup`) |
| `searchMemory()` | the host's memories through `AgentMemoriesService::findSimilarMemories()` (none by default); takes no conversation: for a private conversation call `AgentMemoriesService::findSimilarMemoriesReadByConversation()` (private-conversations.md, section "Memories") |

The unit of a hit is always a MESSAGE (`SemanticSearchHit`); a compaction summary is never returned.

A private conversation (private-conversations.md) is never searched: `searchWithinConversation()` answers empty for
it (no query embedding, no rerank call), and the searches across conversations drop its messages after the fusion,
also those a host's own legs bring (fail-closed: a failed lookup returns nothing). Its messages and compaction nodes
get no embedding, and the keyword legs cannot match its encoded texts.

## 2. The pipeline

1. Embed the query (`AITextEmbeddingsService`); no vector = the vector legs find nothing, the keyword leg still runs.
2. Four candidate rankings, each over-fetched (`OVERFETCH_FACTOR` 8 × limit — wide on purpose: a recall question
   such as "what did we discuss about X" is a question about the conversation, so the message that answers it often
   ranks far down by raw vector distance; the wide window keeps it in reach of the rerank, which can only order what
   it receives). Each leg reads at most `SemanticSearchService::MAX_CANDIDATES_PER_LEG` (80, twice the rerank window
   of 40) and never fewer than the limit (`SemanticSearchService::calculateCandidatesPerLeg()`); a host widens or
   narrows the bound with the setting `AI.conversationRecall.maxCandidatesPerLeg`
   (`SemanticSearchService::MAX_CANDIDATES_PER_LEG_SETTING`). A larger window only added rows no one ranked: the
   `searchConversations` tool asks for 4 × its limit, so a leg read 192 rows for a rerank of 40. The reader's rule is
   part of the legs' queries, so the bounded window holds no rows the reader may not see:
   - dense: cosine distance over the message embedding rows;
   - node expansion: compaction nodes nearest to the query, each resolved to its best `MESSAGES_PER_NODE` (2) messages
     in its covered range — recalls a compacted topic no raw message matches. The nodes are resolved together: one
     range query per `SemanticSearchService::COMPACTION_NODES_PER_RANGE_QUERY` (100) nodes
     (`DBAIConversationMessages::iterateMessageSearchPositionsInCompactionNodeRanges()`: `AIConversationMessageSearchPosition`s
     — id, conversation, index, type, role, no text — nearest first)
     and one load of the kept messages (`DBAIConversationMessages::findWithSearchHitColumnsByIds()`), the same messages
     one vector query per node kept (`SemanticSearchService::findBestMessagesOfCompactionNodes()`);
   - keyword: full-text match over the message text (needs no embedding, covers un-embedded rows), read through the
     scope of the search (section 6);
   - recency: newest first over the union.
   Equal distances and equal keyword scores are ordered by the higher message id, so the cut at the over-fetch limit
   is the same on every call.
3. Reciprocal rank fusion (`k` = 60) over the four lists; equal scores by the higher id, the recency list's equal
   times by the higher id.
4. Across conversations, the search answers from the owner's dialogue only. The three queries of step 2 leave out,
   inside the query (`DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()`), so those
   rows are never read for a distance, ranked or given an over-fetch place:
   - every sub-agent's conversation (`delegatedFromMessageId` set) — a child of an eval run carries no eval mark of its
     own; what a sub-agent found reached its parent as a notification;
   - eval runs without seeded history (`runSettings.evalRun` / `evalSeededHistory`;
     `DBAIConversations::restrictToConversationsThatAreNoEvalRunExceptSeededHistory()`). The search of a history filter
     (`agentSpaceId` / `agentSpaceKind`) leaves out every eval run, a seeded history too, as the list; with
     `includeEvalRunConversations` it searches them all (`restrictToConversationsTheSearchAcrossConversationsAnswersFromIncludingEvalRuns()`);
   - conversations whose own or root purpose is in `AIConversationPurpose::getPurposeNamesLeftOutOfTheSearchAcrossConversations()`
     (the customer-hidden purposes and `Schedule.Run`; the application extends
     `PURPOSE_NAMES_LEFT_OUT_OF_THE_SEARCH_ACROSS_CONVERSATIONS` on its purpose class);
   - conversations whose own or root initiator type is in `AIConversation::getInitiatorTypesLeftOutOfTheSearchAcrossConversations()`
     (`SCHEDULE`; the application extends `INITIATOR_TYPES_LEFT_OUT_OF_THE_SEARCH_ACROSS_CONVERSATIONS` on its
     conversation class) — a scheduled run's report to the owner is not searchable.
   The conversation list (`AIConversationsService::buildConversationsWithSummariesSinceQueryBuilder()`, the summary
   reads behind the session list) applies the same restriction.
   Deleted by the owner: a conversation with `deletedAt` and every conversation whose root has it are left out by
   `DBAIConversations::restrictToConversationsNotDeletedByOwner()` (called inside
   `restrictToCustomerVisibleConversations()` and `restrictToConversationsTheSearchAcrossConversationsAnswersFrom()`,
   each with its own root alias, so both may sit in one statement). A host statement that reads owner-facing
   conversations without those two calls adds it itself. The reopen and reuse reads (entry point, purpose, newest open
   customer chat, subject binding) never land in a deleted conversation either.
   After the fusion the eval-run and customer-hidden checks run once more over the candidates (fail-closed for hidden).
5. Rerank (`rerankTextIndices()` delegates to ddd-ai's `AIPassageRerankService::rerankPassageIndices()`, op `ArgusPassageRerank`, a cheap fast model, prompt `AI.Search.Rerank`): at most
   `MAX_RERANK_CANDIDATES` (40) candidates, each cut to `RERANK_CANDIDATE_CHARS` (400) around the query. Across
   conversations the window holds at most `SemanticSearchService::MAX_RERANK_CANDIDATES_PER_CONVERSATION` (4) candidates of one conversation
   (`spreadCandidatesOverConversations()`; the others move behind), so one long chat that repeats the searched word
   does not fill it. A parseable verdict is honoured exactly — omitted candidates are dropped, an empty verdict is an
   empty result — except across conversations, where every candidate holding EVERY word of the query (three characters
   or more) follows the verdict (`withMessagesHoldingEveryQueryWordAppended()`): a search for a word answers up to the
   limit of conversations that hold it. Only a failed or unparseable call falls back to the fused order. The model's
   verdict is not reproducible call by call: a parseable verdict is cached for `AIPassageRerankService::RERANK_VERDICT_CACHE_TTL_SECONDS` (600)
   under a hash of the query and the candidate texts (key prefix `AIPassageRerankService::RERANK_VERDICT_CACHE_KEY_PREFIX`, the default
   cache), so the same search repeated answers the same hits. There is no recall floor beyond that: a verdict that
   rejects every candidate gives 0 hits (correct for an off-topic query), and `app:agent:conversation-search-inspect`
   says so when the rerank kept fewer than half the candidates.
   **Remaining nondeterminism** (a weak query's hit count can differ between identical searches, e.g. 2 vs 0): the
   rerank runs at temperature 0 (`ArgusPassageRerank`), but ddd-ai's `ArgusLanguageModel` sends no `seed`, the call is
   routed to the fastest provider of the model (each host of gpt-oss-120b may answer a borderline candidate
   differently, reasoning effort `low` included), and the verdict cache is the default cache group (`Cache::instance()`,
   APCu by default): it is per process, and off on the CLI with `apc.enable_cli=0` — two runs of the inspect command
   never share a verdict, two PHP-FPM workers neither. The query embedding is reused only inside the process
   (`QUERY_EMBEDDING_REUSE_SECONDS`), so a new process may embed the query a little differently, the vector leg's order
   shifts, the sent texts differ and the cache key with them. The cache key itself is stable for equal texts (a hash of
   the trimmed query and the sent texts in order). Making it reproducible across processes needs ddd-ai: a shared
   cache group for the verdict, a `seed` where the provider supports one, and a pinned provider order.
6. Trim to the limit (the grouped search: `limit` × `MAX_HITS_PER_CONVERSATION` hits, at most 2 per conversation,
   then at most `limit` groups) and window each excerpt around the first query term (`windowExcerpt()`; `DEFAULT_EXCERPT_CHARS`
   200, 0 = the full text).

A failing vector query (a bad row) is logged and the search continues on the other legs.

The rerank is declared with `enforceBudget: false`: the account's AI budget never caps it, its usage is still logged.
Without an active AI usage envelope the call is not attributed to one. The default gate of `mgamadeus/ddd-ai`
(`AIModelCallGateService::refuseModelCallWithoutUsageScopeOrEnvelope()`) refuses nothing; a host gate that requires an
envelope refuses the call, the rerank then falls back to the fused order, and a query for a word that is nowhere
returns everything.

## 3. Scope

Every cross-conversation query filters on the conversation's account inside the repository method
(`DBAIConversationMessages`); the read rights apply on top. Read rights alone are no scope: an account with the admin
role reads everything by its rights.

A vector search inside a scope orders by the exact distance plus zero, which keeps a vector index out: an index
returns the globally nearest rows and the scope filter applied afterwards can leave none. The cost grows with the size
of the scope, not of the table.

Trap: the message context window (section 5) loads the anchor message by id under the read rights alone
(`DBAIConversationMessages::findContentMessageById()`), without an account filter; an admin caller can open any id.

## 4. Embeddings

- **Message embeddings** (`AIConversationMessageEmbedding`, one row per message): only for a recall unit — a persisted
  TEXT message with text (`AIConversationMessageEmbeddingsService::isEmbeddable()`) of a conversation that is not
  private. The loop embeds the owner
  messages and the messages it publishes through `AIConversationMessagesService::embedMessage()`: asynchronously when
  the turn options say so (one `AIConversationMessageEmbeddingMessage` per message on the embedding transport), else
  inline; the row is upserted. No vector = no row, never a zero vector.
  A message deleted while its embedding is generated writes no row: the refused write (foreign key) is a skip, not an
  error (`AIConversationMessageEmbeddingsService::createEmbeddingForMessage()` returns false; the workers' side:
  ddd-module-agents-specialist › references/transports-and-workers.md).
- **Compaction node embeddings**: written at node creation; a failure stores the zero vector, which the node search
  excludes until repaired.
- **The provider**: `AITextEmbeddingsService::generateEmbeddingForText()` throws `TextEmbeddingNotGeneratedException`
  in the package. A host with a provider puts a same-path subclass under its root namespace; every caller absorbs the
  exception and logs it through `logEmbeddingFailure()`.
- **Repair** (`AIConversationEmbeddingsRepairService::repairZeroEmbeddings()` with `AIConversationEmbeddingsRepairSettings`):
  re-embeds zero vectors of message rows, compaction nodes and the host's memory tables
  (`AgentMemoriesService::getEmbeddingRepairTargets()`), in bounded id windows with pauses, a dry run by default.
  The package's command `app:agent:repair-zero-embeddings` runs it (dry run unless `--apply`); on a schedule
  it needs a cron line of the host that ends inside the cron ticker's limit, for example
  `--apply --newestRowsOnly=50000 --limit=200 --maxSeconds=200`. Messages that have no embedding row at all are
  embedded by `app:agent:backfill-message-embeddings`.

## 5. Endpoints and recall tools

The chat controller trait `AgentConversationReadsTrait` exposes three routes; the two search routes open a usage envelope when
none is open (so the rerank is attributed and a host gate that requires one does not refuse it), the context route makes no
model call:

| Route | DTOs |
|---|---|
| `GET /{aiConversationId}/messages/search` | `AIConversationMessageSearchGetRequestDto` / `AIConversationMessageSearchGetResponseDto` |
| `GET /messages/{messageId}/context` | `AIConversationMessageContextGetRequestDto` / `AIConversationMessageContextGetResponseDto` |
| `GET /search` | `AIConversationSearchGetRequestDto` / `AIConversationSearchGetResponseDto` |

The context window (`AIConversationMessagesService::loadMessageContext()` → `MessageContextWindow`) shows the anchor
and the owner and agent prose around it under three token caps (default `MESSAGE_CONTEXT_DEFAULT_CAP_TOKENS` 2000 for
the anchor); every line carries its message id so the caller can walk further.

The agent's recall tools are the package's: `AgentConversationsMCPPackage` (package id `agent.conversations`, skill
`Agent.Conversations`) over `AgentConversationRecallService`. A host binds the package to the skill and changes it
through a same-path subclass of the service; it builds no recall tool of its own.

| Tool | What it reads |
|---|---|
| `searchThisConversation(query, limit?)` | the conversation the owner talks in (the root of a delegation tree), messages and compaction regions, through `searchWithinConversation()`; each match with its message number |
| `searchConversations(query?, onlySpaceId?, fromDate?, toDate?, limit?)` | the acting account's earlier conversations in every space (plus other accounts' in the host's readable spaces), through `searchAcrossConversations()` and a title search; without a query the newest or those of a period (up to 25); never the current conversation or its tree root; hands its groups to the `ConversationSearchResults` widget (`groupsFromToolCallId`) |
| `readConversation(conversationId?, fromIndex?, aroundIndex?, aroundMessageId?, limit?)` | one conversation page by page, around a match's number, or around a message named by its id (a signal, a link) |

- `onlySpaceId` is the number of a space label in a result: `AgentSpacesService::findAgentSpaceIdOfLabelNumber()`
  inverts `buildAgentSpaceLabelForTheModel()`; a host whose label names its own entity's id overrides both.
- A read by id keeps to the acting account (`isConversationOfActingAccount()`), as the search does; the conversation
  the call runs in and its tree root are read under the read rights alone (`findOwnConversation()`).
- Readable spaces of other accounts: `findSearchableAgentSpaceIds(Account)` (default `[]` = own conversations only).
  A host answers it with `findAgentSpaceIdsReadableUnderTheRights()` (the AgentSpace read rights of the signed-in
  account; `[]` when another account is signed in or the rights are lifted). The search, the candidates and the read by
  id or around a message then also answer from those spaces' conversations of other accounts (by default every one
  of them; with the setting below only those the acting account's read rights admit)
  (`accountId = :acting OR agentSpaceId IN (:spaces)`, row rights lifted for those queries, every search filter kept,
  only the dialogue messages of other accounts, no owner-only connection thread). Such a row names its owner
  (`describeOwnerOfConversation()`, `of: …`) and is no widget group. A host that opens a space this way answers
  `isConversationReadByOthers()` true for it. A personal space of ANOTHER account is never one of those spaces, whatever
  the hook returns (`DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts()`; a reader of every row excepted,
  reference `agent-space-anchors.md` of `ddd-module-agents-specialist`, "Rights"), and a shared space (a team space of
  another customer) is one only for the members of its audience (`AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()`,
  the same choke point).
- Whether the space authorizes that read is the host's choice: the setting
  `AI.conversationRecall.agentSpaceAuthorizesReading` (`config/app/AI/conversationRecall.php`, read per key with
  `Config::getSetting()`; `SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING`), default true = the space
  is the authorization (every conversation in it, whose account it is). Per space: override the protected hook
  `SemanticSearchService::isAgentSpaceAuthorizingConversationReads(int $agentSpaceId, Account $readerAccount)`. Where
  it answers false, a conversation of another account in that space is in scope only when the reader reads it under
  `AgentAccountRightsService::applyConversationReadRightsOfReader()` with the reader passed explicitly (the host's account
  hierarchy applies; a main account sharing a space with its sub-accounts keeps its chats from them).
- That rule is part of the QUERIES, not only a filter after them. Around the queries of a search the service opens the
  reader's rule (`SemanticSearchService::openReaderRuleOfSearchScope(Account $readerAccount, int[] $searchableAgentSpaceIds): bool`,
  closed with `SemanticSearchService::closeReaderRuleOfSearchScope()` in `finally`; a `ConversationSearchReaderRule`, a stack of process
  state the worker resetter forgets). It is opened only when a space does not authorize the read
  (`SemanticSearchService::findAgentSpaceIdsNotAuthorizingConversationReads()`: int[] of the given spaces, asking
  the hook per space). While it is open, the scope condition `DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces()`
  of every query whose account is the reader becomes `accountId = :reader OR agentSpaceId IN (:authorizing spaces) OR
  (agentSpaceId IN (:other spaces) AND id IN (SELECT … WHERE <the reader's conversation read rights>))`
  (`DBAIConversations::buildConditionOfConversationsReadableByReader()`: plain DQL, its parameters renamed into the
  outer query, correct with the row rights lifted, the reader passed explicitly (never taken from the authenticated account), so it holds in a worker;
  a reader of every conversation adds no subquery). That covers the three legs of `searchAcrossConversations()`
  (message vector, compaction-node, keyword; also with the history filter of the chat), the candidates of
  `AgentConversationRecallService::findRecallCandidatesInScope()` (`findRecallCandidatesOfAccount()`) and
  `findConversationOfSearch()` (`findConversationInSearchScope()`: the read by id and around a message). So a space
  where another account owns many more matches than a leg reads (8 × the limit, at most 80) or the candidate query reads no longer
  pushes the reader's own hits out. While every space authorizes the read (the default) no rule is opened and the
  queries are exactly those without it.
- The 3.9.0 filter stays as a second check on the results:
  `SemanticSearchService::findIdsOfConversationsReadableInSearchScope(int[] $conversationIds, ?Account $readerAccount)`
  (own conversations, then those of authorizing spaces, then `DBAIConversations::findIdsOfConversationsReadableByAccountAmong()`)
  on the fused candidates of the search, the recall candidates and the read of a found conversation. The candidate
  query still reads `AgentConversationRecallService::RECALL_CANDIDATES_OVERFETCH_FACTOR` (2) × the limit and cuts back
  to it, newest first: with the rule in the query nothing is dropped there, the factor only keeps room for a host's
  override of the candidate query that does not use the module's scope condition.
- What a host's override of `isAgentSpaceAuthorizingConversationReads()` means: its answer decides both the query (the
  spaces it answers false for get the reader's rights in the scope condition) and the second check. A host that put
  the reader condition into the queries itself through subclasses (of `findRecallCandidatesOfAccount()`,
  `findConversationInSearchScope()`, the legs `buildVectorSearchQueryBuilderForConversationsOfAccount()` /
  `buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount()` of `DBAIConversationMessages`, the node leg's
  `DBConversationCompactionNodes::buildVectorSearchQueryBuilderForConversationsOfAccount()`, or of
  `restrictToConversationsOfAccountOrAgentSpaces()`) can drop those overrides. A host that runs its own scope query
  calls `openReaderRuleOfSearchScope()` / `closeReaderRuleOfSearchScope()` around it; a scope of another account than
  the rule's reader is never narrowed.
- The reader is the ACTING account — the account passed to the search: the owner of the conversation the tool call
  runs in (`AgentConversationsMCPPackage` resolves `$conversation->account`), else the signed-in account (an MCP
  client, the chat search route). Never only the authenticated account: a worker runs without a request, and its
  authenticated account need not be the reader. The reader's rights apply in a subquery of the scope and in a scalar
  query of the second check, whether the row rights are lifted or not. Fail closed: without a reader (null, or no id)
  nothing is kept and no rule is opened.
- Hooks of the service: `isConversationReadByOthers()` (the audience rule), `describeAgentSpace()`,
  `findSearchableAgentSpaceIds()`, `describeOwnerOfConversation()`, `findIdsOfConversationsTheReaderMaySee()`,
  `findRecallCandidates()`, `findReadableConversation()`, `findOwnConversation()`, `findMessageToReadAround()`,
  `buildRow()`, `buildRecallMessage()`.

The episodic history segment points the model at `readConversation` by `#conversationId`
([memories-and-standing-directives.md](memories-and-standing-directives.md)). A host endpoint or tool that searches runs inside a usage envelope, so the rerank is attributed.

## 6. Cost

One cross-conversation search is two model calls (query embedding, rerank) plus a fixed number of queries: the message
vector query, the node vector query, one range query for the matched nodes' messages (one per 100 nodes) and one load
of the kept messages, and the keyword query (ids ranked first, rows loaded in a second query). The legs run one after
another; none of them grows with the number of matched nodes or hit conversations.

What keeps the reads small:

- Each leg reads at most `MAX_CANDIDATES_PER_LEG` (80) rows (section 2), so the node leg matches at most 80 nodes.
- The query embedding of the same text is reused in the process for `SemanticSearchService::QUERY_EMBEDDING_REUSE_SECONDS`
  (300; at most `SemanticSearchService::MAX_REUSED_QUERY_EMBEDDINGS`, 32 texts, keyed by the active database scope;
  `SemanticSearchService::forgetReusableQueryEmbeddings()`): a repeated search saves the embedding call. A failed
  embedding is never kept.
- `searchConversations` reads the conversations of hits that are no candidate together:
  `AgentConversationRecallService::findConversationsOfSearchAmong()` — one read (under the read rights and visible to a
  customer, or through the scope of the search with `DBAIConversations::findConversationsInSearchScope()`) and one
  readable check for all of them. The grouped search reads the conversations of its groups in one query
  (`SemanticSearchService::loadConversationsForGroups()`, `DBAIConversations::findConversationsByIds()`). A host that
  overrides the per-item reads (`findConversationOfSearch()`, `findReadableConversation()`,
  `loadConversationForGroup()`) keeps them: the batch then goes through them, one by one.

- A message hit is loaded with the partial select `AIConversationMessage::SEARCH_HIT_LOAD_COLUMNS`, a node with
  `DBConversationCompactionNodes::SEARCH_HIT_LOAD_COLUMNS` (id, conversation, covered range): a node row also carries
  its summary, its preserved facts and a vector of 1536 floats, none of which the search reads.
- The keyword leg ranks message ids only, then loads those rows in a second query: a full-text query with many
  matches sorts every matching row, and with the message text in the row that sort moves a large volume.
- The keyword leg reads through its scope, not through the full-text index (MariaDB). A `MATCH … AGAINST` in the
  WHERE part makes MariaDB read through the full-text index every row of the WHOLE table that holds any word of the
  query, look each up, join it to its conversation and sort them, before the scope keeps the account's rows: the cost
  follows how often the words occur in the table (a frequent word such as "website" or "google": most of the table),
  not the hits, and on cold pages it was tens of seconds. The score is therefore a hidden select column kept above
  zero in the HAVING part (`DBAIConversationMessages::KEYWORD_SCORE_ALIAS`): the query reads the conversations of the
  scope, their messages, and scores each of them — the same score, the same hits in the same order. A scope of more
  than `DBAIConversationMessages::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES` (50 000) messages — the setting
  `AI.conversationRecall.keywordSearchScopeScanMaxMessages`
  (`DBAIConversationMessages::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING`,
  `DBAIConversationMessages::getKeywordSearchScopeScanMaxMessages()`) — gets the WHERE condition back and reads
  through the index as before (`DBAIConversationMessages::switchKeywordSearchToFulltextIndexWhenScopeIsLarge()`, called
  by every keyword search of the repository before its query runs; the size is probed with one id query that reads at
  most that many scope rows, `DBAIConversationMessages::isKeywordSearchScopeLargerThan()`). So the rows read are at
  most the scope's messages, or the table's matches for a very large scope. A host query that keeps its own `MATCH`
  in the WHERE part is left as it is. The search within one conversation reads that conversation. PostgreSQL's
  planner chooses between the word index and the scope by its statistics; its query is unchanged. No index is needed
  for it.
- That second query sets `setMaxResults()` to the number of ranked ids: a query without its own limit is cut by the
  default page size of the query options (50).
- A result group takes the conversation's title from `AIConversation::getSummaryWithoutGenerating()`: reading the
  summary property of a conversation that has none starts the summary generator, a model call per result. Such a
  group has no title.
- When measuring a search, a repeated identical query may be answered by the database's query cache: measure the
  first run of a query, or vary it.

**Where the time of a search goes.** Every search across conversations records its parts in a
`ConversationSearchTimings` (stage;dur=<ms>[;n=<count>] entries joined by commas, the format of the `findFiles` timings;
`ConversationSearchTimings::getStageNames()`, `getStageMilliseconds()`), read right after the search with
`SemanticSearchService::getTimingsOfLastSearchAcrossConversations()` (a caller clears the previous one with
`SemanticSearchService::forgetTimingsOfLastSearchAcrossConversations()` first; null when a host's override skipped the package's search). The
parts: `embedQuery`, `readerRule`, `messageVectorLeg`, `nodeLeg` (with the details `nodeLeg-vectorQuery`, n = the
matched nodes, and `nodeLeg-messageQueries`, n = the message queries: the range queries and the load, 2 for up to 100
nodes; `SemanticSearchService::getMessageQueryCountOfLastNodeResolution()`), `keywordLeg`, `fusion`,
`postFilter` (the eval-run, customer-hidden and reader checks), `rerank` (n = the candidates sent; a cached verdict
makes it fast), `hits`, `total`; the grouped search adds `groups` (n = the groups; their conversations in one read). A
`searchConversations` call keeps its own parts on the stored result, `AgentConversationRecallResult::$searchTimings`:
`scope`, `search` with the parts above as `search-…`, `candidates`, `rows` (with `rows-conversationReads`, the
conversations of hits that are no candidate, read together; n = their count), `output`, `total`. With the setting
`AI.conversationRecall.logSearchTimings` (`SemanticSearchService::LOG_SEARCH_TIMINGS_SETTING`, default false) both
surfaces log one info line with them (`SemanticSearchService::logTimingsOfSearchAcrossConversations()`), and
`app:agent:conversation-search-inspect` prints them for its two full searches. A recorded run leaves the key
`searchTimings` out of its comparison.

## 7. Symptoms

| Symptom | Cause |
|---|---|
| Search returns nothing | no embedding provider and no keyword match; the rerank judged nothing relevant; zero-vector rows not repaired |
| Search returns everything | the rerank threw (for example the host gate refused a call without an envelope) and the fused order was returned unfiltered |
| A compacted topic is not found | node embeddings are zero vectors (provider outage at creation): run the repair |
| Another account's conversation appears | a host query that relied on the read rights instead of an account filter |
| The keyword leg takes seconds (tens on cold pages) on MariaDB, mostly for frequent words | a `MATCH … AGAINST` in the WHERE part (a host override of `buildKeywordSearchMessageIdsQueryBuilder()`, or a scope above `AI.conversationRecall.keywordSearchScopeScanMaxMessages`) reads every matching row of the table: section 6 |
| The hit count of a weak query differs between identical searches (2 vs 0) | the rerank verdict is not reproducible across processes: section 2, "Remaining nondeterminism" |

`app:agent:conversation-search-inspect <conversationId> <query>` prints the hit count at each stage (embedding rows of the
conversation, the vector query with the rights lifted and with the account's rights, the fused and reranked result,
the grouped result) inside the search envelope, so a rights problem, missing embeddings and a reranker that drops
everything look different. It is read-only unless `--embed` embeds the conversation's missing messages first.
