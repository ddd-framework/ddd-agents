# Knowledge check 3.9.0

Version: 3.9.0
Since: v3.8.0

## Changelog entries

- **The search and the recall across spaces can keep to the reader's rights** (`AI.conversationRecall.agentSpaceAuthorizesReading`, `config/app/AI/conversationRecall.php`, read per key with `Config::getSetting()`): true (default, today's behaviour) = a searchable space authorizes finding and reading every conversation in it, whose account it is; false = a conversation of another account found in such a space is kept only when the ACTING account (the owner of the conversation the tool call runs in, else the signed-in account) reads it under its conversation read rights. Before, the search over `findSearchableAgentSpaceIds()` and the recall lifted the row rights for the scope, so in a space a main account shares with its sub-accounts a sub-account found the main account's chats. Covers `SemanticSearchService::searchAcrossConversations()` (also the history-filter search of the chat) and `AgentConversationRecallService::findRecallCandidatesInScope()` / `findConversationOfSearch()` (search, read by id, read around a message). Per space: the protected hook `SemanticSearchService::isAgentSpaceAuthorizingConversationReads(int $agentSpaceId, Account $readerAccount): bool`. The filter: `SemanticSearchService::findIdsOfConversationsReadableInSearchScope(array $conversationIds, ?Account $readerAccount): array` (fail closed: no reader, nothing), with `DBAIConversations::findIdsOfConversationsReadableByAccountAmong()`, `findIdsOfConversationsInAgentSpacesAmong()`, `findAgentSpaceIdsOfConversations()`; the recall reads `AgentConversationRecallService::RECALL_CANDIDATES_OVERFETCH_FACTOR` (2) × the limit and cuts back to it. — `ddd-module-agents-context-specialist` › references/recall-and-search.md (setting, hook, filter, legs, recall overfetch, the acting reader, fail closed); `ddd-module-agents-specialist` › references/config-map.md (`conversationRecall.php`), override-points.md (`SemanticSearchService` row); config docblock `config/app/AI/conversationRecall.php`
- **An explicit reader for the conversation read rights:** `AgentAccountRightsService::applyConversationReadRightsOfReader(DoctrineQueryBuilder &$queryBuilder, string $baseModelAlias, Account $readerAccount, ?string $conversationRelation = null)` and `applyAccountReadRightsOfReader(DoctrineQueryBuilder &$queryBuilder, string $baseModelAlias, Account $readerAccount, ?string $conversationRelation = null, string $accountIdProperty = 'accountId')`, so a worker without a request applies the rights of the account it acts for. `applyConversationReadRights()` and `applyAccountReadRights()` keep their signatures and behaviour and delegate to them with the authenticated account. — `ddd-module-agents-specialist` › references/agent-space.md, agent-space-anchors.md ("Rights"), override-points.md (`AgentAccountRightsService` row: override the `…OfReader` methods); `ddd-module-agents-context-specialist` › references/recall-and-search.md
- A host that wants the reader's rights in a shared space sets `'agentSpaceAuthorizesReading' => false` in its `config/app/AI/conversationRecall.php` (or decides per space in a same-path subclass of `SemanticSearchService`). Same-path subclasses that filtered the search and the recall themselves can be removed. — `ddd-module-agents-specialist` › references/config-map.md, override-points.md; `ddd-module-agents-context-specialist` › references/recall-and-search.md
- A host that customised the conversation read rights by overriding `applyConversationReadRights()` or `applyAccountReadRights()` now overrides `applyConversationReadRightsOfReader()` / `applyAccountReadRightsOfReader()`, so its rule also applies on the reader path of the search and the recall. An override of the old methods keeps working for the authenticated paths; a rule in `applyNonAdminAccountCondition()` already applies on both. — `ddd-module-agents-specialist` › references/agent-space.md, agent-space-anchors.md ("Rights"), override-points.md (override `applyConversationReadRightsOfReader()`; an old-method override holds for the authenticated paths only)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentAccountRightsService::applyAccountReadRightsOfReader()` | src/Domain/AI/Services/Conversations/Rights/AgentAccountRightsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space.md |
| `AgentAccountRightsService::applyConversationReadRightsOfReader()` | src/Domain/AI/Services/Conversations/Rights/AgentAccountRightsService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `AgentConversationRecallService::RECALL_CANDIDATES_OVERFETCH_FACTOR` | src/Domain/AI/Services/Conversations/AgentConversationRecallService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `DBAIConversations::findAgentSpaceIdsOfConversations()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAIConversations::findIdsOfConversationsInAgentSpacesAmong()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAIConversations::findIdsOfConversationsReadableByAccountAmong()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING` | src/Domain/AI/Services/Conversations/SemanticSearchService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `SemanticSearchService::findIdsOfConversationsReadableInSearchScope()` | src/Domain/AI/Services/Conversations/SemanticSearchService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-context-specialist`
  description now names "recall and search (other accounts' chats under the reader's rights)" and the trigger
  "search … finds another account's chats" (1,009 chars, YAML-validated); a routing row for the case and the setting
  added to its body table. `ddd-module-agents-specialist` description names "agent spaces (…, who reads whose chats)"
  (1,006 chars, validated); its routing row to the context skill names "whose conversations a reader finds across
  spaces".
- References and READMEs updated: context › recall-and-search.md (with the change; this pass added that the spaces'
  conversations of other accounts are found "by default every one, with the setting only those the reader's rights
  admit"); main › config-map.md, override-points.md, agent-space.md, agent-space-anchors.md, source-ownership.tsv. The
  docs were checked against the code: setting key and constant, hook signature (protected), filter order (own → authorizing
  spaces → reader's read rights in a scalar query), filter before the rerank, recall overfetch 2× then cut newest-first,
  `findConversationOfSearch()` covering the read by id and around a message, acting account resolution
  (`$conversation->account`, else the signed-in account), fail closed without a reader. No README change needed (the
  README lists no config files per key).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): agent-space.md and
  agent-space-anchors.md told a host with joining `applyNonAdminAccountCondition()` to add the shared spaces in an
  override of `applyConversationReadRights()`; that override would miss the reader path of the search and the recall,
  so both now point to `applyConversationReadRightsOfReader()` (the old override: authenticated paths only).
  recall-and-search.md said the scope alone answers other accounts' conversations; qualified by the setting. No symbol
  renamed or removed. Standards (`ddd-standards`): the switch is a setting in `config/app/AI/conversationRecall.php`
  read with `Config::getSetting()`, no env variable; no own token or secret format.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A sub-account finds the main account's conversations in the agent's search — how do I keep it to its rights?" →
    `ddd-module-agents-context-specialist` (description: "finds another account's chats", "under the reader's
    rights") → recall-and-search.md; the main skill routes there too ("who reads whose chats").
  - "Our host overrides the conversation read rights to add an account hierarchy; does the cross-space recall honour
    it?" → `ddd-module-agents-specialist` (agent spaces, same-path overrides) → override-points.md / agent-space.md:
    override `applyConversationReadRightsOfReader()` or put the rule in `applyNonAdminAccountCondition()`.
