<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Records of the decision log of a conversation, oldest first.
 *
 * @property AgentDecisionRecord[] $elements
 * @method AgentDecisionRecord[] getElements()
 * @method AgentDecisionRecord|null first()
 * @method AgentDecisionRecord|null getByUniqueKey(string $uniqueKey)
 */
class AgentDecisionRecords extends ObjectSet
{
}
