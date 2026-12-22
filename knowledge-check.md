# Knowledge check 3.11.0

Version: 3.11.0
Since: v3.10.0

## Changelog entries

- **`Agent.Memory` is no longer chosen for a decision another skill records with its own tool** (a declined topic, a setting): its `decisionCriteria` says so, so the model loads the domain skill instead of `searchMemory` / `remember`. — the model-facing skill file itself (`config/app/AI/Skills/Agent/Memory.md`, `decisionCriteria`); `ddd-module-agents-context-specialist` › references/memories-and-standing-directives.md (Tools paragraph); the criteria rule (at most 200 characters for a root) in `ddd-module-agents-skills-and-purposes-specialist` › references/writing-good-agent-skills.md
- **The search and the recall across spaces no longer lose the reader's hits.** Where a searchable space does not authorize the read (`AI.conversationRecall.agentSpaceAuthorizesReading` false, or the hook `SemanticSearchService::isAgentSpaceAuthorizingConversationReads()` answering false for that space), the reader's conversation read rights (`AgentAccountRightsService::applyConversationReadRightsOfReader()`, the reader passed explicitly) are now part of the queries: the three legs of `searchAcrossConversations()` (message vector, compaction-node, keyword), the recall candidates (`DBAIConversations::findRecallCandidatesOfAccount()`) and the read of a found conversation (`DBAIConversations::findConversationInSearchScope()`). Before, those queries read their top candidates over "own account OR searchable spaces" and the rights only filtered afterwards, so in a space where another account owns most matches the reader's own matches fell out of the candidate lists. The scope condition `DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces()` becomes `own account OR authorizing space OR (other space AND readable by the reader)` while the search's reader rule is open. The 3.9.0 filter on the results stays as a second check; the recall candidates keep their 2× read. — `ddd-module-agents-context-specialist` › references/recall-and-search.md (section on searchable spaces: the rule in the queries, the second check, the 2× factor); SKILL.md routing row; `ddd-module-agents-specialist` › references/agent-space.md, references/override-points.md (`SemanticSearchService` row)
- `SemanticSearchService::openReaderRuleOfSearchScope(Account $readerAccount, array $searchableAgentSpaceIds): bool`, `closeReaderRuleOfSearchScope(bool $readerRuleOpened): void`, `findAgentSpaceIdsNotAuthorizingConversationReads(array $agentSpaceIds, Account $readerAccount): array`; the rule `DDD\Domain\AI\Repo\DB\Conversations\ConversationSearchReaderRule` (process state, forgotten by the worker resetter); `DBAIConversations::buildConditionOfConversationsReadableByReader()`. No signature changed. While every space authorizes the read (the default) no rule is opened and the queries are unchanged. — `ddd-module-agents-context-specialist` › references/recall-and-search.md; `ddd-module-agents-specialist` › references/override-points.md
- A host that put the reader condition into these queries through subclasses (overrides of `DBAIConversations::findRecallCandidatesOfAccount()`, `findConversationInSearchScope()` or `restrictToConversationsOfAccountOrAgentSpaces()`, of `DBAIConversationMessages::buildVectorSearchQueryBuilderForConversationsOfAccount()` / `buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount()`, or of `DBConversationCompactionNodes::buildVectorSearchQueryBuilderForConversationsOfAccount()`) can drop those overrides. A host's own scope query that should hold the rule opens it with `openReaderRuleOfSearchScope()` / `closeReaderRuleOfSearchScope()`. — `ddd-module-agents-context-specialist` › references/recall-and-search.md ("What a host's override … means"); `ddd-module-agents-specialist` › references/override-points.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ConversationSearchReaderRule` | src/Domain/AI/Repo/DB/Conversations/ConversationSearchReaderRule.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `DBAIConversations::buildConditionOfConversationsReadableByReader()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `SemanticSearchService::closeReaderRuleOfSearchScope()` | src/Domain/AI/Services/Conversations/SemanticSearchService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `SemanticSearchService::findAgentSpaceIdsNotAuthorizingConversationReads()` | src/Domain/AI/Services/Conversations/SemanticSearchService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `SemanticSearchService::openReaderRuleOfSearchScope()` | src/Domain/AI/Services/Conversations/SemanticSearchService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-context-specialist`: the
  description already routes "search … finds another account's chats" and "recall and search (other accounts' chats
  under the reader's rights)" (1,009 of 1,024 characters, no room); the SKILL.md routing row now also names the
  reader's own hits missing in a shared space and `SemanticSearchService::openReaderRuleOfSearchScope()`.
- References and READMEs updated: `ddd-module-agents-context-specialist` › references/recall-and-search.md (with the
  change), references/memories-and-standing-directives.md (Agent.Memory `decisionCriteria`, this pass);
  `ddd-module-agents-specialist` › references/agent-space.md, references/override-points.md (with the change).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): `grep -R` over
  `.claude/skills` for the 3.9.0 wording (`findIdsOfConversationsReadableInSearchScope`, `RECALL_CANDIDATES_OVERFETCH_FACTOR`,
  "kept only when", over-fetch, `agentSpaceAuthorizesReading`): the change already rewrote recall-and-search.md (the
  filter is now the second check, the 2× factor only room for a host's override), agent-space.md and override-points.md;
  config-map.md and the SKILL.md row still hold. No symbol renamed or removed, no signature changed.
- Standards (`ddd-standards`): no token, link, secret or setting added; the setting `AI.conversationRecall.agentSpaceAuthorizesReading`
  is read with `Config::getSetting()` as before.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "In a space shared with the main account, the sub-account's search for its own chat finds nothing — the main
    account's chats crowd it out. Why?" → `ddd-module-agents-context-specialist` (recall-and-search.md).
  - "The agent calls searchMemory when the owner declines a topic instead of the tool of the topic's skill." →
    `ddd-module-agents-skills-and-purposes-specialist` (decisionCriteria) and `ddd-module-agents-context-specialist`
    (memories-and-standing-directives.md).
