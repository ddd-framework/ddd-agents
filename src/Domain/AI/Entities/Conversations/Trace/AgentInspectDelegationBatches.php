<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The delegation batches of a conversation, oldest first.
 *
 * @property AgentInspectDelegationBatch[] $elements
 * @method AgentInspectDelegationBatch[] getElements()
 * @method AgentInspectDelegationBatch|null first()
 * @method AgentInspectDelegationBatch|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectDelegationBatches extends ObjectSet
{
}
