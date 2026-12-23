# Anchored spaces: the shared space and the personal spaces

**Reader:** host developer

Contents: what an anchor is · the pieces · rights · host hooks · start, switch, history · work checks · data flow
between kinds · the personal space beside the host's own spaces (working context) · team spaces (several shared spaces)
· shared spaces beside the host's own spaces · moves in every direction · the move preview · the personal space off
per account · a host whose space has required columns · web · traps.

## What an anchor is

An `AgentSpaceAnchor` says what a space is FOR: it ties one `AgentSpace` to an account (`PERSONAL`: that account's
personal space), to an audience key (`SHARED`: the shared space of an audience — the internal admins, or the team of
one customer, `customer-42`) or, reserved, to one record of the host (`RECORD`). A space without an anchor is a space
of the application (the host's own spaces, [agent-space.md](agent-space.md)). The anchors are a table of their own
(`AgentSpaceAnchors`), so the host's space table stays unchanged; the name a host sees carries its own
`Base.Database.tablePrefix` (e.g. EntityAgentSpaceAnchors with the prefix Entity). It is not called "owner" on purpose: only a personal
space has an owner, a shared space belongs to its whole audience and a record space to its record.

The package's own standard for "where the agent works" when a host has no entity of its own to anchor spaces on:
a shared space of an audience (e.g. the internal admins; a host may name several audience keys per account — team
spaces, one per customer, section "Team spaces") and one personal space per account. Opt-in per kind, off by
default. A host whose spaces are anchored on its own entity ([agent-space.md](agent-space.md)) keeps the shared kind
off; it may switch the PERSONAL kind on beside its own spaces with `personal.besideApplicationSpaces` (section "The
personal space beside the host's own spaces").

## The pieces

| Piece | What it is |
|---|---|
| `config/app/AI/agentSpaceAnchors.php` (`AI.agentSpaceAnchors`) | `shared.enabled`, `shared.audienceKey` (default `INTERNAL_ADMINS`), `shared.name`, `shared.icon`, `shared.besideApplicationSpaces` (default false); `personal.enabled`, `personal.name`, `personal.icon`, `personal.besideApplicationSpaces` (default false). `icon` is a package icon name of the web client (`AGENTS_ICON_NAMES`) |
| `AgentSpaceAnchorsConfiguration` | the file as a value object (`current()`, `isKindEnabled()`, `isPersonalBesideApplicationSpaces()`, `isSharedBesideApplicationSpaces()`, `isKindBesideApplicationSpaces()`, `isAnyKindBesideApplicationSpaces()`, `isValidSharedAudienceKey()`; the record kind is never enabled in this release) |
| `AgentSpaceDescription` | how one shared space is named for one account: `label`, `icon`, `groupLabel` (the answer of `describeSharedAgentSpaceOfAccount()`) |
| `AgentSpaceMovePreview`, `AgentSpaceMovePreviewsService` | what a move would leave behind, read before it (section "The move preview") |
| `AgentSpaceAnchor` (table `AgentSpaceAnchors`, `DBAgentSpaceAnchor`) | one row per anchored space: `agentSpaceId` (unique), `kind` (`SHARED`, `PERSONAL`; `RECORD` reserved), `sharedAudienceKey` (unique), `personalAccountId` (unique), `recordKind` + `recordId` (reserved, unique together). The record columns exist now, so the record spaces of a later release add rows, not a migration |
| `AgentSpaceKey` | the wire key: `shared:<audienceKey>`, `personal`, `record:<kind>:<id>` (reserved). `fromString()` answers null for anything else |
| `AgentSpaceChoice`, `AgentSpaceChoices`, `AgentSpaceChoicesPage` | one listed space (key, kind, label, icon, group, `agentSpaceId`, `isReadByOthers`, `isDefault`, reserved `recordKind` / `recordId`), the set, one page |
| `AgentSpaceAnchorsService` | availability, the host hooks, find-or-create, the work checks, the list |
| `AgentSpaceMovesService` | the switch of a conversation between the owner's spaces (section "Moves in every direction") |
| `AgentConversationAgentSpacesTrait` | `GET …/agentSpaces`, `POST …/{id}/moveToAgentSpace`, `POST …/{id}/moveToApplicationAgentSpace`, `GET …/{id}/moveToAgentSpacePreview`, `POST …/{id}/workingContext` |
| `app:agent:space-anchors:ensure` (`--accountId`), `app:agent:space-anchors:list` (`--format=json`) | create the shared (and a personal) space; list the anchors |

The table: `app:entity:show-sql AgentSpaceAnchor` or the schema diff; the package ships `DBAgentSpaceAnchorModel`.

## Rights

- **Spaces** (`DBAgentSpace`): a member of the audience reads the shared space
  (`DBAgentSpace::findSharedAgentSpaceIdsReadableByAccount()`), never changes it (`applyUpdateRightsQuery()` leaves the
  shared spaces out). A personal space carries its owner as `accountId`: the existing account rule.
- **Conversations and their messages** (`DBAIConversation`, `DBAIConversationMessage`): the read rule is
  `AgentAccountRightsService::applyConversationReadRights()` — the owner rule, OR the conversation works in a shared
  space the account is a member of. Update and delete stay the owner rule in every kind. A host whose
  `applyNonAdminAccountCondition()` joins tables gets the owner rule alone (fail closed) and adds the shared spaces in
  an override of `AgentAccountRightsService::applyConversationReadRightsOfReader()` (the reader explicit;
  `applyConversationReadRights()` delegates to it with the authenticated account, so the rule also holds on the reader
  path of the search and the recall across spaces).
- **Personal spaces of other accounts** (every configuration, with or without `personal.besideApplicationSpaces`):
  the conversations of ANOTHER account's personal space (a `PERSONAL` anchor whose `personalAccountId` is not the
  reader) are never read, found or recalled — only by their owner and a reader of every row
  (`isAccountReaderOfAllAgentRows()`). The package applies it where no host hook can widen it:
  `AgentAccountRightsService::applyPersonalAgentSpacesOfOtherAccountsExclusion()` is part of
  `applyConversationReadRightsOfReader()` and applied again after it by `applyConversationReadRights()` and the reader
  paths of `DBAIConversations` (a host override of the rule keeps it; a second call adds nothing); the scope of the
  search and the recall across spaces drops such spaces from whatever `findSearchableAgentSpaceIds()` returns
  (`DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts()` inside `restrictToConversationsOfAccountOrAgentSpaces()`,
  `AgentSpaceAnchorsService::findPersonalAgentSpaceIdsOfOtherAccountsAmong()`), and
  `SemanticSearchService::findIdsOfConversationsReadableInSearchScope()` never lets one authorize a read, whatever
  `AI.conversationRecall.agentSpaceAuthorizesReading` says. The reader's own personal space stays searchable. Nothing
  while the anchor table is missing (no personal space exists).
- **Shared spaces of other audiences** (team spaces of other customers): at the same choke point a shared space counts
  as searchable only for its members — `AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()`
  (the personal spaces of others plus the shared spaces whose audience key is not among the reader's keys, asked
  fresh; with the shared kind off every shared space) is what `DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts()`
  and the reader's filter of the search leave out. On the read path
  `AgentAccountRightsService::applySharedAgentSpacesOfNonMembersExclusion()` keeps a non-member out whatever the host's
  owner rule adds (the own account and a reader of every row keep reading; section "Team spaces").
- **Write routes and drives**: every path that writes into a conversation on a caller's behalf resolves it under the
  write rights — `AIConversationsService::findWritableByCustomer()` (404 like a missing conversation),
  `AIConversationsService::findUnderUpdateRights()` / `DBAIConversation::findUnderUpdateRights()` (null) — before any
  model call or side effect: the chat traits' hook `findWritableConversation()` (post, inject signal, retry, stop,
  rename, delete, model change, background job stop, client tool answer, step execute / discard, move), the voice call
  that continues a conversation, and the customer branch of `AIConversationsService::findConversationToDrive()`. A
  member who reads a colleague's shared conversation gets 404 on each; reads stay on `findVisibleConversation()`.
  The conversation read (`GET /{aiConversationId}`) tells the reader with `isWritableByReader` (false for such a
  member; hook `isConversationWritableByReader()`, decided by `findWritableConversation()`), and the web chat then
  renders read-only (`AgentChatController` `isReadOnlyForReader`, web/README). A host with its own conversation client
  takes `isWritableByReader` from the conversation read and, when it is false, leaves `clientId` and `uiStateJson` out
  of its run-state polls.
- **Using a space** (`AgentSpacesService::requireAgentSpaceUsableByAccount()`): an anchored space is decided by its
  anchor FIRST — the shared space for a member, a personal space for its owner (and only while the owner may have one);
  a reader of every row gets no exception. Every other space: the rules as before.
- **Anchors** (`DBAgentSpaceAnchor`): the own personal anchor and the shared anchors of the member's audiences; written
  only past the rights by the service.
- **Memories** (`DBAgentMemory` → `AgentAccountRightsService::applyAgentMemoryReadRights()`): a memory of a space
  follows the space, not its author — whoever may read the space reads its memories (the read rights of the space
  repository as a subquery; a rule without a condition opens every space only to a reader of every space, anyone
  else then reads its own and its audiences' shared spaces); never one of another account's personal space, never one of a shared space whose audience
  the reader does not belong to, the author included once it left. Account-level memories stay their account's.

## Host hooks (`AgentSpaceAnchorsService`, same-path subclass)

| Hook | Default |
|---|---|
| `isAccountMemberOfSharedAudience(Account, audienceKey)` | `AgentAccountRightsService::isAccountReaderOfAllAgentRows()` |
| `findSharedAudienceKeysOfAccount(Account): string[]` | the configured `shared.audienceKey` when `isAccountMemberOfSharedAudience()` says yes, else none — a host with one shared space is unchanged. Every place that knew only the configured key asks it: membership (`isMemberOfSharedAudienceOrDenied()`, `findSharedAudienceKeysOfMember()`), the default key, the space choices, `isAnchorUsableByAccount()`, the read rights of anchors, spaces and conversations, the search scope. Guarded by `findSharedAudienceKeysOfAccountOrDenied()`: valid keys only, each once, at most `MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT`, an exception = no key |
| `describeSharedAgentSpaceOfAccount(Account, audienceKey): AgentSpaceDescription` | the configured `shared.name` / `shared.icon` (guarded by `describeSharedAgentSpaceOfAccountOrDefault()`: an exception or an empty label keeps the default) |
| `isAccountAllowedToUsePersonalSpace(Account)` | a member of the shared audience; independent of the shared spaces (section "The personal space off per account") |
| `findDefaultAgentSpaceKeyOfAccount(Account)` | the first audience key of the account, else personal when allowed, else null (account level); always null with `personal.besideApplicationSpaces` or `shared.besideApplicationSpaces` (the host's own start decides) |
| `buildNewSharedAgentSpace()`, `buildNewPersonalAgentSpace()` | a plain `AgentSpace` (personal: `accountId` = owner); a host whose space has required columns fills them here (section "A host whose space has required columns") |
| `findExistingAgentSpaceToAdoptAsShared()`, `findExistingAgentSpaceToAdoptAsPersonal()` | none (a new space is created) |

`AgentSpaceMovesService::isMoveIntoSharedSpaceAllowed()` (default yes) narrows the sharing of a conversation,
`AgentSpaceMovesService::isMoveIntoApplicationAgentSpaceAllowed()` (default yes) a move into a host space.
Membership is asked fresh at every check; an exception in a hook counts as "no" and is logged. Only the anchor rows,
the space id per audience key and the table check are cached, keyed by the database scope (60 s; a missing table is read
again after 60 s).

## Start, switch, history

- **Start**: `AIConversationStartInAgentSpacePostRequestDto` (`?agentSpaceKey=`) with
  `AgentConversationControllerHooksTrait::findAnchoredAgentSpaceOfStartRequest()`. A key: that space or a refusal
  (`403`, `400 unknown_agent_space_key`), never account level instead. No key: the account's default, or account level.
- **Switch** (`POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=`): only the caller's own root conversation,
  from one of its anchored spaces into another: shared → own personal; own personal → shared only with
  `confirmSharing=true` (`sharing_not_confirmed` otherwise); every direction: section "Moves in every direction". A
  record target answers `403 feature_not_available`.
  Refused with `409` while a turn runs or is owed, a sub-agent runs, background work that wakes the conversation waits,
  or a step waits for the owner's click — checked before and again under the move's own run claim; the column is
  written with a guarded update (`WHERE agentSpaceId = <from>`). Then one turn is driven with the switch's note.
- **History**: the conversations list (`listAllConversations`) lists ROOT conversations unless
  `includeDelegatedConversations=true`, and no eval-run conversation (`runSettings.evalRun`, a seeded eval history
  included) unless `includeEvalRunConversations=true` — the same for `totalCount`, `countsByAgentSpace`
  (`AIConversationsService::countVisibleToCustomerByAgentSpaceWithEvalRuns()`), `countsByAgentSpaceKind`
  (`AIConversationsService::countVisibleToCustomerByAgentSpaceKindWithEvalRuns()`) and the search of a history filter (`GET …/search` takes
  the flag too; `AgentSpaceConversationsFilter::$includeEvalRunConversations`,
  `DBAIConversations::restrictToConversationsThatAreNoEvalRun()`). It takes `agentSpaceId`, `agentSpaceKind`, the reserved `recordKind`,
  `includeCountsByAgentSpace` (`countsByAgentSpace`) and `includeCountsByAgentSpaceKind` (`countsByAgentSpaceKind`);
  every answer carries `totalCount` (the rows of the filter before `top` / `skip`, the request's `filters` included).
  `countsByAgentSpace` follows the request's `filters` too (since 2.9.0): counts per space of the whole history come
  from a read without a space filter (`useConversationHistory()` makes that second read itself).
  The history kinds (`AgentSpaceConversationsFilter::HISTORY_KINDS`, the chips of the history):
  - `SHARED`: the conversations of the shared spaces whose audience the caller belongs to (every member's);
  - `PERSONAL`: the caller's OWN conversations in its personal space and without a space — never another account's,
    also for a reader of every row;
  - `ALL` (`AgentSpaceConversationsFilter::KIND_ALL`): both. "All spaces" includes the old conversations without a
    space. It is not the list without a kind: that one is every conversation the caller may read (a reader of every
    row reads everyone's; own conversations of spaces without an anchor are in it too);
  - `RECORD`: reserved.
  Without anchored spaces in use (no kind switched on, or the anchor table missing:
  `AgentSpaceAnchorsService::areAnchorsUsable()`) a kind finds nothing; such a host filters by `agentSpaceId`.
  The chip counts (`AgentSpaceKindConversationCounts`: `shared`, `personal`, `all`) and the counts per space are root
  conversations under the read rights AND the request's own `filters` (a host filter such as
  `delegationBatchId eq 'NULL'`), each chip count with exactly the condition of its kind: a chip's count is the
  `totalCount` of the list of its kind. The per-space row without a space counts the caller's own conversations only.
  `…/listSubjectsOfConversations` takes the same history filter as the list.
  The search over all conversations (`GET …/search`) takes `agentSpaceId` / `agentSpaceKind` too: every leg (vector,
  keyword, compaction nodes) applies the filter inside its query
  (`DBAIConversations::restrictConversationAliasToAgentSpaces()`; the `…WithHistoryFilter()` twins of the search
  methods carry the filter: `SemanticSearchService::searchAcrossConversationsGroupedWithHistoryFilter()`,
  `SemanticSearchService::searchAcrossConversationsWithHistoryFilter()`, the protected legs,
  `DBAIConversationMessages::findSimilarAcrossConversationsByEmbeddingWithHistoryFilter()`,
  `DBAIConversationMessages::findByKeywordAcrossConversationsWithHistoryFilter()`,
  `DBConversationCompactionNodes::findSimilarAcrossConversationsByEmbeddingWithHistoryFilter()`; without a filter they
  call the earlier methods, whose signatures stay, so a host's override of them keeps working), so a page of hits
  stays full; `SHARED` / `ALL` (or a shared space by id) add the caller's shared spaces to
  the search scope, so the colleagues' conversations there are searched like the list shows them.
  Each row's space:
  `expand=agentSpace(expand=agentSpaceChoice)` (`AgentSpace::$agentSpaceChoice`, loaded by
  `AgentSpace::loadAgentSpaceChoice()` when the route expands its list; also on `…/listConversationsOfSubject`).
  The space is the conversation's parent relation: the host allows the expand of parent relations
  (`Base.QueryOptions.expandOnParentElements` `true`), else the framework answers 400 for `agentSpace`.
  Service side: `AIConversationsService::findAllVisibleToCustomerInAgentSpaces()` and
  `AIConversationsService::countVisibleToCustomerInAgentSpaces()` with an `AgentSpaceConversationsFilter`
  (`agentSpaceId`, `kind`, reserved `recordKind`, `AgentSpaceConversationsFilter::$includeDelegatedConversations`;
  `isEmpty()` = every readable row,
  sub-conversations included), `AIConversationsService::countVisibleToCustomerByAgentSpaceKind()` and
  `AIConversationsService::countVisibleToCustomerByAgentSpace()` (`AgentSpaceConversationCounts` of
  `AgentSpaceConversationCount`: `agentSpaceId` — null for account level —, `agentSpaceKey`, `kind`, `count`).
  The web side: `useConversationHistory()` (the filter, the counts, "show older" with `loadOlder()` / `hasOlder`),
  `useConversationsSearch(enabled, { agentSpaceKey, agentSpaceKind })` and `listConversationsPage` (web README).

## Work checks (fresh at execution, fail closed)

`AgentSpaceAnchorsService::findReasonAgainstWorkInConversation()` / `findReasonAgainstToolCall()` with the STORED space
and the conversation's owner:

- the drive of an existing conversation (`AIConversationsService::findConversationToDrive()`, 403);
- every turn start after the run claim (`AIConversationAgentService::releaseRunOfUnusableAgentSpace()`, before any
  support override);
- every tool body (`MCPToolExecutorService::runToolBodyWithGatePass()`: inline, parallel child, background worker,
  evaluation, stored step) — also refused when the conversation moved after the call was admitted
  (`SPACE_CHANGED_MESSAGE`); a call without a conversation is judged for the authenticated account;
- every schedule firing (`AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_AGENT_SPACE_NOT_USABLE`, the
  recurring occurrence is refunded).

The stored space and owner are read raw, past every cache: `AIConversationsService::findAgentSpaceIdOfConversationId()`,
`AIConversationsService::findAccountIdOfConversationId()`.

With the table present, a space whose kind is switched off is refused (its conversations never fall back to account
level). Without the table and with a kind switched on, an explicit key is refused and a shared space falls under the
space rules (it has no owner). Nothing is checked when no kind is on and the table is missing.

`app:agent:check-installation` (`missingTables`) requires the table `AgentSpaceAnchors` only while a kind is switched
on (`AgentFeatureTableConditionProviderService::AGENT_SPACE_ANCHORS_FEATURE_DESCRIPTION`): with every kind off a missing table is not named, with a kind on it is
BLOCKING. Create the table before switching a kind on.

## Data flow between kinds

A conversation others read receives nothing only its owner may read:

- **memories** (`AgentMemoriesService::keepOnlyMemoriesFitForConversationSpaceId()`, also the memory tools): in a shared
  space only the memories of that space; account-level memories stay out. A personal conversation reads its owner's.
- **recall** (`AgentConversationRecallService::isConversationReadByOthers()`): a shared conversation receives text only
  from its own space.
- **connections** (`AgentConnectionsService::isConversationReadByOthers()`, `isAccountMemberOfAgentSpace()`,
  `describeAgentSpace()`): a personal conversation is read by its owner alone; a release to the shared space counts
  for its members.
- **generated images** (`AgentImageGenerationService::buildSinkContext()`): stored for the conversation's space (the
  sink context's `agentSpaceId`), so an image made in a personal space stays in that space's files; the tool body is
  refused like every tool body when the space is no longer usable or the conversation moved after the call.

## The personal space beside the host's own spaces (working context)

A host whose spaces are anchored on its own entity (projects, locations) switches the personal kind on beside them:

```php
// config/app/AI/agentSpaceAnchors.php of the host (replaces the package's file whole)
return [
    'shared' => ['enabled' => false],
    'personal' => ['enabled' => true, 'name' => 'Personal space', 'icon' => 'user', 'besideApplicationSpaces' => true],
];
```

What changes with `personal.besideApplicationSpaces` (`AgentSpaceAnchorsConfiguration::isPersonalBesideApplicationSpaces()`):

- **Start.** A start without a key stays in the host's own space: `findDefaultAgentSpaceKeyOfAccount()` answers null,
  so `findAnchoredAgentSpaceOfStartRequest()` falls back to the host's `findAgentSpaceOfStartRequest()`. The personal
  space only by its key (`agentSpaceKey=personal`). Who has one: `isAccountAllowedToUsePersonalSpace()` (a host
  overrides it, e.g. every account). A host whose space carries required columns of its own fills them in
  `buildNewPersonalAgentSpace()`.
- **Working context.** A conversation of the personal space may name ONE of the host's spaces as its working
  context: `AIConversation::$workingContextAgentSpaceId` (nullable column `workingContextAgentSpaceId` of
  `AIConversations`, no index, no foreign key). Set at the start (`workingContextAgentSpaceId` of
  `AIConversationStartWithMessagePostRequestDto`, query), by `POST …/{id}/workingContext?workingContextAgentSpaceId=`
  (`AgentConversationAgentSpacesTrait::changeAIConversationWorkingContext()`, without the id: cleared;
  `AIConversationWorkingContextPostResponseDto`: `aiConversationId`, `workingContextAgentSpaceId`,
  `isWorkingContextAvailable`) and by a move from a host space (below). Never by an entity write (the column keeps its
  stored value on `update()`). Refusals: 403 `feature_not_available` (switch off, personal kind not usable), 409 the
  column is missing, 400 not the caller's own root conversation of its personal space, or a shared / personal space
  named as context, 403 a space the caller may not use.
- **Checked at every use, fail closed** (`AgentWorkingContextsService::findWorkingContextOfConversationId()`, an
  `AgentWorkingContext` with `status` `NONE` / `AVAILABLE` / `UNAVAILABLE`): the stored id, the conversation's space
  and owner are read raw (a sub-conversation reads its tree root's); the conversation must still be in its owner's
  personal space; the context space must exist, carry no anchor and pass the host's space-access hook
  `AgentSpacesService::requireAgentSpaceUsableByAccount()` for the owner. Any "no" (or an exception, logged) is
  `UNAVAILABLE`. Nothing is cached.
- **What follows the context:** the tools whose request declares the space argument default to it
  (`AgentWorkingContextsService::findAgentSpaceFillingToolArgumentsOfCall()`, asked by the executor before
  `AgentSpacesService::applyAgentSpaceDefaultsToToolArgumentsOfCall()`); the call is then checked like any call that
  names a space (`findAgentSpaceOfToolCall()`: read rights, then the host's hook; the gates run on that space). The
  package's own tools (memories, schedules, tasks, goals, mandates) keep the personal space
  (`isToolArgumentDefaultKeptOnConversationAgentSpace()`). An unavailable context fills nothing (the personal space
  fills the argument as without a context).
- **What stays personal:** the conversation's `agentSpaceId`, its read rights, memories, recall, files, connections,
  the work checks. Only the owner and readers of every row read a personal conversation: with the switch on,
  `AgentAccountRightsService::applyConversationReadRights()` also leaves out the conversations of other accounts'
  personal spaces, whatever the host's `applyNonAdminAccountCondition()` adds (an account hierarchy). The search and
  the recall across spaces leave them out too, even when the host's
  `AgentConversationRecallService::findSearchableAgentSpaceIds()` lists them (an account-hierarchy rule on
  `AgentSpace` does: a personal space's `accountId` is its owner) — section "Rights", in every configuration.
- **The model** reads one tail line before the client context, at every call (`AgentModelInputTailEntry::KIND_WORKING_CONTEXT`,
  `[SIGNAL:working-context]`, `AgentWorkingContextsService::buildWorkingContextTailText()`): available — "the owner is
  looking at the <agentSpaceName> <label>" with `describeWorkingContextAgentSpaceForTheModel()` (default
  `AgentSpacesService::buildAgentSpaceLabelForTheModel()`); unavailable — "not available to the owner now", without
  its name. Never in the cached prefix.
- **Moves.** A conversation of a host space the owner may still use moves into the personal space
  (`POST …/{id}/moveToAgentSpace` with the key `personal`); the space it came from becomes its working context
  (`AIConversationAgentSpaceMovePostResponseDto::$workingContextAgentSpaceId`). Back into a host space only through
  `POST …/{id}/moveToApplicationAgentSpace` with `confirmSharing` (section "Moves in every direction"); the working
  context itself moves no content.
- **Continue in the personal space.** In a host space a conversation is read by others (`isConversationReadByOthers()`
  answers true for a space without an anchor), so an owner-only connection offers `ContinueInPersonalSpace`; the block
  carries `workingContextAgentSpaceId` (the host space) and the web hook `startConversationInPersonalSpace(ownerText,
  { workingContextAgentSpaceId })` passes it to the start.
- **Before the DDL** (`AgentWorkingContextSchemaService`, one probe per process, the code-before-schema base of the
  connections): reads select the other columns, writes leave it out, every conversation has no working context, a write
  of one answers 409. The schema diff shows `AIConversations.workingContextAgentSpaceId` (INT, NULL).

Could a host do it with the hooks of 3.11? Partly: its `AgentSpacesService` override of
`applyAgentSpaceDefaultsToToolArgumentsOfCall()` could fill its tools from a context kept in its own place (its derived
conversation's column, the client context), and `AgentModelInput::getLocalSituationTailHint()` or the client context
could tell the model. It would have to repeat the access check itself, keep the package's tools on the personal space
and the read rule of personal conversations, which the package path now does.

## Team spaces (several shared spaces)

A host with one team space per customer answers several audience keys: `findSharedAudienceKeysOfAccount()` names the
keys of the account (e.g. `customer-42` for every account of customer 42), `describeSharedAgentSpaceOfAccount()` names
the space (the customer's name, an icon, a group heading). Every key is one shared space, created on its first use
(`findOrCreateSharedAgentSpace()`, the unique `sharedAudienceKey` decides a race) — no DDL beyond the anchors table.

- **Usable only for a member, fresh at every use:** `isAnchorUsableByAccount()` answers yes for a SHARED anchor only when
  its key is among the account's keys now; a revoked membership stops the next turn, tool call, schedule firing and
  search. A key that is no key of the account answers `403` on a start (`This space does not exist here.`; the
  configured key of a non-member: `not a member`).
- **Keyed lookups:** `findSharedAgentSpaceIdsOfMember()` and the choices read the spaces of the account's keys with one
  `IN` over those keys (`findSharedAgentSpaceIdsOfAudienceKeys()`), never every shared space; each answer (a missing
  space too) is kept 60 s per scope, at most `MAX_CACHED_SHARED_AUDIENCE_KEYS` keys. The protected
  `findSharedAgentSpaceIdsByAudienceKey()` (every shared anchor) stays for a host's code, the package no longer calls it.
- **The list** (`GET …/agentSpaces`) offers one choice per key in the hook's order, labelled by the description; the
  first key is the default of a start without a key (unless a kind runs beside the host's spaces).
- **Read rights:** the members of an audience read its conversations (`applyConversationReadRights()`), never those of
  another customer's team space; search and recall: section "Rights". A conversation of a team space is read only by
  the members of its audience, its own account and a reader of every row (`isAccountReaderOfAllAgentRows()`):
  `AgentAccountRightsService::applySharedAgentSpacesOfNonMembersExclusion()` — the counterpart of the personal
  exclusion, applied in the same places (part of `applyConversationReadRightsOfReader()`, again after it in
  `applyConversationReadRights()` and on the reader paths of `DBAIConversations`), so a host whose
  `applyNonAdminAccountCondition()` widens the owner rule (an account hierarchy) never reads a team conversation of a
  space it is no member of, by id or as a message. The reader's audience keys are asked fresh through
  `findSharedAudienceKeysOfMember()` (the shared kind off or a throwing hook: a member of none, fail closed); the
  own-account exception compares the row's account with the reader's id itself, never through the host's condition.
  The owner of a conversation still reads it by id after losing the membership (no work, search or recall there).
  Nothing changes for a host with one shared space: its members read as before.
- **Memories:** the BUSINESS memories of a team space are the space's: every member lists, searches, finds as a
  duplicate, supersedes and forgets the memories any member stated (the row's `accountId` records the author only and
  may be empty); two members stating the same sentence leave one row. USER memories stay per account and never enter a
  team conversation (section "Data flow between kinds"). A member who leaves the audience stops reading them, its own
  included. Details: the context skill's memory reference, "Space memories are shared".

## Shared spaces beside the host's own spaces

`shared.besideApplicationSpaces` (`AgentSpaceAnchorsConfiguration::isSharedBesideApplicationSpaces()`) does for the
shared kind what `personal.besideApplicationSpaces` does for the personal one:

- **Start:** a start without a key stays in the host's own space (`findDefaultAgentSpaceKeyOfAccount()` answers null);
  a team space only by its key (`agentSpaceKey=shared:customer-42`).
- **Working context:** a conversation of a shared space may name one of the host's spaces as its working context, set
  at the start, by `POST …/{id}/workingContext` (the owner's own root conversation) or by a move from a host space. It
  is checked at every use for the WRITING member, not the conversation's owner
  (`AgentWorkingContextsService::findWritingAccountOfSharedConversation()`, override point: the authenticated account,
  else the owner): that member must still be in the audience and pass `requireAgentSpaceUsableByAccount()` for the
  context space; else the context is `UNAVAILABLE`, no tool defaults to it and the model reads "not available" without
  its name. The model's line says "works in a shared space". A shared conversation without the switch carries none
  (`NOT_IN_PERSONAL_OR_SHARED_SPACE_MESSAGE` names both kinds while the shared kind runs beside).
- **Moves:** section "Moves in every direction".

## Moves in every direction

Only the conversation's owner moves its own root conversation, never while work runs (409), each target checked fresh.
Nothing moves silently: wherever others read the target, `confirmSharing=true` is required.

| From → to | Route | Condition |
|---|---|---|
| shared → own personal | `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (key `personal`) | the owner has a personal space |
| own personal → shared | `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (key `shared:<key>`, confirmed) | the key is one of the owner's (`SHARING_NOT_CONFIRMED_MESSAGE` without the confirmation) |
| shared → another shared space | `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (key `shared:<key>`, confirmed) | the target key is one of the owner's (`SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE`) |
| host space → own personal | `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (key `personal`) | `personal.besideApplicationSpaces`, the owner may still use the host space; it becomes the working context |
| host space → shared | `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (key `shared:<key>`, confirmed) | `shared.besideApplicationSpaces`, the host space still usable, the key one of the owner's; the host space becomes the working context |
| own personal or shared → host space | `POST …/{id}/moveToApplicationAgentSpace?targetAgentSpaceId=&confirmSharing=` (confirmed) | the source kind runs beside the host's spaces; the target exists, carries no anchor and passes `requireAgentSpaceUsableByAccount()` for the owner (`APPLICATION_SPACE_NOT_USABLE_MESSAGE`); `SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE` without the confirmation; the working context is cleared |

Host space → host space is no move of the package (`NOT_IN_OWN_ANCHORED_SPACE_MESSAGE`). Service side:
`AgentSpaceMovesService::findReasonAgainstMove()` / `moveConversationToAgentSpace()` and
`AgentSpaceMovesService::findReasonAgainstMoveToApplicationAgentSpace()` / `moveConversationToApplicationAgentSpace()`;
host hooks `isMoveIntoSharedSpaceAllowed()` and `isMoveIntoApplicationAgentSpaceAllowed()`. A moved conversation gets
one turn with the move's signal; a tool call admitted before the move is refused after it (`SPACE_CHANGED_MESSAGE`).

**The timeline line of a move.** Every move (also one without a driven turn) writes, before the signal, a line the
person reads in the chat and after a reload: a `TOOL_MESSAGE` row (role ASSISTANT, author TOOL — never on the model's
wire, never owed work) labelled `platform:AGENT_SPACE_MOVED` (`AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON`),
text `AgentSpaceMovesService::MOVED_TIMELINE_LINE_TEXT`: `Conversation moved from "<old space>" to "<new space>".`, each name a JSON string, the
names as the signal names them (`findNameOfAgentSpaceForMove()`). Written by
`AIConversationMessagesService::appendPlatformTimelineLineAsInboundWriter()` (index lock, no run claim, realtime tick);
a failure is logged and never stops the move. The web chat renders it as a centered marker "Moved from %fromSpace% to
%toSpace%" (`ConversationSpaceMoveMarker`, `AGENT_SPACE_MOVED_ROW_LABEL`, `parseSpaceMoveLine()`); the move's signal
stays model-only. Override point: `buildMovedTimelineLineText()` (keep the shape, or the marker shows "Moved to another
space"). A host that moves conversations without `AgentSpaceMovesService` writes this line itself
(`appendPlatformTimelineLineAsInboundWriter()` with the text and the `AgentSpaceMoveLine` data block).

*The spaces of the line.* After the readable line the text carries, on a line of its own, a data block of both spaces
(`AgentSpaceMoveLine`, `AgentSpaceMoveLineSpace`): an HTML comment `<!-- agentSpaceMove {"from":{…},"to":{…}} -->`
(`AgentSpaceMoveLine::DATA_BLOCK_PREFIX`) whose sides hold `kind` (`SHARED`, `PERSONAL`, `RECORD`, or
`AgentSpaceMoveLineSpace::KIND_APPLICATION` for a space without an anchor; null without a space), `id`, `key`
(`AgentSpace::getWidgetSelfHydrationKey()`) and `name` (the mover's name). No column of its own (the message row has
none for it, no DDL); the JSON escapes `<`, `>`, `&` — in the block and in the names of the readable line — so a name
never ends the comment nor writes a block of its own (`AgentSpaceMoveLine::DATA_BLOCK_PATTERN` matches a one-line JSON
object without `<` / `>`; the last block counts). Read it with `AgentSpaceMoveLine::fromTimelineLineText()` (null for
a line written before the block existed), `AgentSpaceMoveLine::removeDataBlockFromTimelineLineText()` for the readable
line (a text without a block comes back unchanged). The block never reaches a reader that is no markdown renderer:
search excerpts, reranker input and the web results list (`AIConversationMessage::toSearchableText()`) and the
compaction input (`AIConversation::buildLeafCompactionInput()`) drop it; other HTML comments stay. Writer:
`buildMovedTimelineLineTextWithSpaces()`; override point `buildMovedTimelineLine()` (the sides,
`buildMovedTimelineLineSpace()`); a failure to build the block writes the readable line alone. The web marker names
each space in the reader's language today: first through `AgentsEnvironment.readSpaceMoveLineSpaceName(space)`, which
receives the whole side (`SpaceMoveLineSpace`: kind, id, key, name) and so names a side without a key (a personal or
shared space whose key is null), then through `AgentsEnvironment.readAgentSpaceName(key)` (the one the header of a
widget of another space reads) when the side has a key. A hook that answers no name or fails hands on to the next
step; the stored name stays without either hook, for a space no hook names, and for an older line without the block
(its names come from the readable line).

**Memories never move.** The memories of a space (BUSINESS scope) stay with the source space; the owner's own memories
(USER scope) hold everywhere they held. The preview says so (`sourceSpaceMemoriesStayBehind`).

## The move preview

`GET …/{id}/moveToAgentSpacePreview?agentSpaceKey=` (an anchored target) or `?targetAgentSpaceId=` (a host space) —
exactly one (`AgentSpaceMovePreviewsService::ONE_TARGET_REQUIRED_MESSAGE`, 400). Read-only, the conversation under the
caller's write rights (404 for a colleague), no space created. The answer
(`AIConversationAgentSpaceMovePreviewGetResponseDto`, from `AgentSpaceMovePreview`):

| Field | Meaning |
|---|---|
| `aiConversationId`, `targetAgentSpaceKey`, `targetAgentSpaceId` | the conversation and the target (the id null while an anchored target is not created yet) |
| `reasonAgainstMove` | the move's own refusal text; null = possible |
| `isSharingConfirmationRequired` | the move needs `confirmSharing` |
| `isTargetReadByOthers` | others read the conversation in the target |
| `fileReferencesStayingBehindCount`, `isFileCountComplete` | the files the conversation names (`AttachedFiles` blocks, `DriveFiles` widgets) that the owner reads in the source space and the target does not show, per drive store with each space's widget hydration key (`findFileCardsUnlessTheStoreFails()`); a failing store counts its files and sets `isFileCountComplete` false |
| `connectionNamesNotUsableInTarget` | the connections the conversation can use in the source space (released to it, or the owner's own where nobody else reads) that the target does not reach |
| `sourceSpaceMemoriesStayBehind` | true whenever the conversation works in a space (memories never move) |

A refused move gets no counts (nothing of the target is read). Override points: `findFileReferencesOfConversation()`,
`findReadableFileReferencesInAgentSpace()`, `isConnectionUsableInTargetAgentSpace()`.

## The personal space off per account

`isAccountAllowedToUsePersonalSpace()` and the audience keys are independent: an account whose answer is no has no
personal space (no choice, a `personal` key answers `403`, its personal space is refused for work) and keeps every
shared space of its keys. A host with team spaces and personal spaces for some accounts overrides both hooks.

## A host whose space has required columns

The package creates personal and shared spaces itself (`buildNewPersonalAgentSpace()`, `buildNewSharedAgentSpace()`).
A host whose space table carries a required column of its own (e.g. a location id `NOT NULL`, which a personal or team
space does not have) either makes that column nullable, or fills it in its same-path override of the two builder hooks
(`AgentSpace::newInstance()` gives its subclass). Otherwise the first start in such a space fails on the insert. The
`AgentSpaceAnchors` table itself needs nothing from the host's space table.

## Code names of the team spaces, moves and preview

- Hooks and guards: `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount()`,
  `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccountOrDenied()` (at most
  `AgentSpaceAnchorsService::MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT` keys),
  `AgentSpaceAnchorsService::describeSharedAgentSpaceOfAccount()`,
  `AgentSpaceAnchorsService::describeSharedAgentSpaceOfAccountOrDefault()`.
- Lookups: `AgentSpaceAnchorsService::findSharedAgentSpaceIdsOfAudienceKeys()` (cache bounded by
  `AgentSpaceAnchorsService::MAX_CACHED_SHARED_AUDIENCE_KEYS`),
  `AgentSpaceAnchorsService::findSharedAudienceKeysOfAgentSpaceIdsAmong()`,
  `AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()`.
- Configuration: `AgentSpaceAnchorsConfiguration::isKindBesideApplicationSpaces()`,
  `AgentSpaceAnchorsConfiguration::isAnyKindBesideApplicationSpaces()`,
  `AgentSpaceAnchorsConfiguration::isValidSharedAudienceKey()`.
- Working context: `AgentWorkingContextsService::findKindsWithWorkingContext()` (the kinds beside the host's spaces whose
  conversations carry one), `AgentWorkingContextsService::NOT_IN_PERSONAL_OR_SHARED_SPACE_MESSAGE`.
- Moves: `AgentSpaceMovesService::moveConversationToApplicationAgentSpace()`; refusals
  `AgentSpaceMovesService::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE`,
  `AgentSpaceMovesService::SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE`,
  `AgentSpaceMovesService::APPLICATION_SPACE_NOT_USABLE_MESSAGE`,
  `AgentSpaceMovesService::MOVE_INTO_APPLICATION_SPACE_NOT_ALLOWED_MESSAGE`.
- Routes: `AgentConversationAgentSpacesTrait::moveAIConversationToApplicationAgentSpace()`,
  `AgentConversationAgentSpacesTrait::previewAIConversationAgentSpaceMove()`; the preview asks every drive store
  (`AgentDriveStoresService::findDriveStoreNames()`) for the references of `AttachedFiles` blocks.

## Web

`listAgentSpaces` / `moveConversationToAgentSpace` / `moveConversationToApplicationAgentSpace` /
`previewConversationAgentSpaceMove` on the conversation client (HTTP binding option `hasAgentSpacesRoutes`), the hook
`useAgentSpaces` (`moveConversation`, `moveConversationToApplicationSpace`, `previewMove`) and `AgentSpaceChip`
(groups, search, `truncatesLabelWhenNarrow`) in `./chat` (`ddd-module-agents-widgets-specialist` ›
chat-window-parts.md).

## Traps

- Switching a kind off with rows present refuses those conversations; it does not hide them.
- The fixture application of the package anchors its spaces on its own entity: the anchors stay off there.
- `personal.besideApplicationSpaces` without `personal.enabled` does nothing; with it, a host start that names no space
  of its own and no key runs at account level as before (the personal space is never the silent default). The same
  for `shared.besideApplicationSpaces`.
- A team-space host that leaves `isAccountMemberOfSharedAudience()` unchanged keeps the default personal rule (a
  member of the CONFIGURED audience): override `isAccountAllowedToUsePersonalSpace()` too.
- A record row written by hand is refused in this release (unknown kind = deny).
