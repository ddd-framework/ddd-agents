# Anchored spaces: the shared space and the personal spaces

**Reader:** host developer

Contents: the pieces · rights · host hooks · start, switch, history · work checks · data flow between kinds · the
personal space beside the host's own spaces (working context) · web · traps.

The package's own standard for "where the agent works" when a host has no entity of its own to anchor spaces on:
ONE shared space of an audience (e.g. the internal admins) and one personal space per account. Opt-in per kind, off by
default. A host whose spaces are anchored on its own entity ([agent-space.md](agent-space.md)) keeps the shared kind
off; it may switch the PERSONAL kind on beside its own spaces with `personal.besideApplicationSpaces` (section "The
personal space beside the host's own spaces").

## The pieces

| Piece | What it is |
|---|---|
| `config/app/AI/agentSpaceAnchors.php` (`AI.agentSpaceAnchors`) | `shared.enabled`, `shared.audienceKey` (default `INTERNAL_ADMINS`), `shared.name`, `shared.icon`; `personal.enabled`, `personal.name`, `personal.icon`, `personal.besideApplicationSpaces` (default false). `icon` is a package icon name of the web client (`AGENTS_ICON_NAMES`) |
| `AgentSpaceAnchorsConfiguration` | the file as a value object (`current()`, `isKindEnabled()`, `isPersonalBesideApplicationSpaces()`; the record kind is never enabled in this release) |
| `AgentSpaceAnchor` (table `AgentSpaceAnchors`, `DBAgentSpaceAnchor`) | one row per anchored space: `agentSpaceId` (unique), `kind` (`SHARED`, `PERSONAL`; `RECORD` reserved), `sharedAudienceKey` (unique), `personalAccountId` (unique), `recordKind` + `recordId` (reserved, unique together). The record columns exist now, so the record spaces of a later release add rows, not a migration |
| `AgentSpaceKey` | the wire key: `shared:<audienceKey>`, `personal`, `record:<kind>:<id>` (reserved). `fromString()` answers null for anything else |
| `AgentSpaceChoice`, `AgentSpaceChoices`, `AgentSpaceChoicesPage` | one listed space (key, kind, label, icon, group, `agentSpaceId`, `isReadByOthers`, `isDefault`, reserved `recordKind` / `recordId`), the set, one page |
| `AgentSpaceAnchorsService` | availability, the host hooks, find-or-create, the work checks, the list |
| `AgentSpaceMovesService` | the switch of a conversation between the owner's spaces |
| `AgentConversationAgentSpacesTrait` | `GET …/agentSpaces`, `POST …/{id}/moveToAgentSpace` |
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
- **Write routes and drives**: every path that writes into a conversation on a caller's behalf resolves it under the
  write rights — `AIConversationsService::findWritableByCustomer()` (404 like a missing conversation),
  `AIConversationsService::findUnderUpdateRights()` / `DBAIConversation::findUnderUpdateRights()` (null) — before any
  model call or side effect: the chat traits' hook `findWritableConversation()` (post, inject signal, retry, stop,
  rename, delete, model change, background job stop, client tool answer, step execute / discard, move), the voice call
  that continues a conversation, and the customer branch of `AIConversationsService::findConversationToDrive()`. A
  member who reads a colleague's shared conversation gets 404 on each; reads stay on `findVisibleConversation()`.
- **Using a space** (`AgentSpacesService::requireAgentSpaceUsableByAccount()`): an anchored space is decided by its
  anchor FIRST — the shared space for a member, a personal space for its owner (and only while the owner may have one);
  a reader of every row gets no exception. Every other space: the rules as before.
- **Anchors** (`DBAgentSpaceAnchor`): the own personal anchor and the shared anchors of the member's audiences; written
  only past the rights by the service.

## Host hooks (`AgentSpaceAnchorsService`, same-path subclass)

| Hook | Default |
|---|---|
| `isAccountMemberOfSharedAudience(Account, audienceKey)` | `AgentAccountRightsService::isAccountReaderOfAllAgentRows()` |
| `isAccountAllowedToUsePersonalSpace(Account)` | a member of the shared audience |
| `findDefaultAgentSpaceKeyOfAccount(Account)` | shared for a member, else personal when allowed, else null (account level); always null with `personal.besideApplicationSpaces` (the host's own start decides) |
| `buildNewSharedAgentSpace()`, `buildNewPersonalAgentSpace()` | a plain `AgentSpace` (personal: `accountId` = owner) |
| `findExistingAgentSpaceToAdoptAsShared()`, `findExistingAgentSpaceToAdoptAsPersonal()` | none (a new space is created) |

`AgentSpaceMovesService::isMoveIntoSharedSpaceAllowed()` (default yes) narrows the sharing of a conversation.
Membership is asked fresh at every check; an exception in a hook counts as "no" and is logged. Only the anchor rows and
the table check are cached, keyed by the database scope (60 s; a missing table is read again after 60 s).

## Start, switch, history

- **Start**: `AIConversationStartInAgentSpacePostRequestDto` (`?agentSpaceKey=`) with
  `AgentConversationControllerHooksTrait::findAnchoredAgentSpaceOfStartRequest()`. A key: that space or a refusal
  (`403`, `400 unknown_agent_space_key`), never account level instead. No key: the account's default, or account level.
- **Switch** (`POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=`): only the caller's own root conversation,
  from one of its anchored spaces into another: shared → own personal; own personal → shared only with
  `confirmSharing=true` (`sharing_not_confirmed` otherwise). A record target answers `403 feature_not_available`.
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
  (`AIConversationAgentSpaceMovePostResponseDto::$workingContextAgentSpaceId`). Nothing moves from the personal space
  into a host space: a move targets only anchored kinds, and the working context moves no content.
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

## Web

`listAgentSpaces` / `moveConversationToAgentSpace` on the conversation client (HTTP binding option
`hasAgentSpacesRoutes`), the hook `useAgentSpaces` and `AgentSpaceChip` (groups, search) in `./chat`
(`ddd-module-agents-widgets-specialist` › chat-window-parts.md).

## Traps

- Switching a kind off with rows present refuses those conversations; it does not hide them.
- The fixture application of the package anchors its spaces on its own entity: the anchors stay off there.
- `personal.besideApplicationSpaces` without `personal.enabled` does nothing; with it, a host start that names no space
  of its own and no key runs at account level as before (the personal space is never the silent default).
- A record row written by hand is refused in this release (unknown kind = deny).
