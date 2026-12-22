<?php

declare(strict_types=1);

/**
 * The search and the recall across the conversations of other accounts — the spaces a host names in
 * `AgentConversationRecallService::findSearchableAgentSpaceIds()` and the shared spaces of the history filter of the
 * chat search. Read per key with `Config::getSetting('AI.conversationRecall.<key>')` by
 * {@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::isAgentSpaceAuthorizingConversationReads()}; an
 * application's file at this path (and its stage file) replaces a key it names, a key it leaves out keeps this default.
 *
 * - `agentSpaceAuthorizesReading`: true (default) = the space is the authorization: every conversation of a searchable
 *   space is found and read, whose account it is (the row rights of the conversation tables are lifted for the scope).
 *   false = the space only widens the scope: a conversation of another account in it is found and read only when the
 *   ACTING account (the owner of the conversation the call runs in, else the signed-in account) may read it under its
 *   conversation read rights (`AgentAccountRightsService::applyConversationReadRightsOfReader()` with that account as the
 *   reader; the host's account hierarchy applies). A host that decides per space overrides the hook instead.
 * - `logSearchTimings`: true = every search across conversations (the `searchConversations` tool, the grouped search
 *   of the chat) logs where its time went at level info, one line with its stages
 *   ({@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::logTimingsOfSearchAcrossConversations()}).
 *   Default false; the stages of a `searchConversations` call are kept with the call either way.
 */
return [
    'agentSpaceAuthorizesReading' => true,
    'logSearchTimings' => false,
];
