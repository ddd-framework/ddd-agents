<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Recall;

use DDD\Domain\Base\Entities\ValueObject;

/** The result of the agent's search over the owner's earlier conversations */
class AgentConversationRecallResult extends ValueObject
{
    /** @var string The query searched for; empty = the most recent conversations */
    public string $query = '';

    /** @var AgentConversationRecallRows The conversations found, best first */
    public AgentConversationRecallRows $rows;

    /** @var int Conversations found but left out because their readers are narrower than this conversation's */
    public int $leftOutForAudienceCount = 0;

    /** @var bool Whether others read the current conversation (a shared space) */
    public bool $currentConversationIsShared = false;

    /**
     * @var string|null Where the time of the search went, `stage;dur=<ms>[;n=<count>]` joined by `, `
     *     ({@see ConversationSearchTimings}): `scope`, `search` with the stages of the search across conversations as
     *     `search-…` details, `candidates`, `rows` (with `rows-conversationReads`), and from the `searchConversations`
     *     tool `output` and `total`. Kept with the call; logged with the setting `AI.conversationRecall.logSearchTimings`
     */
    public ?string $searchTimings = null;

    public function __construct()
    {
        parent::__construct();
        $this->rows = new AgentConversationRecallRows();
    }
}
