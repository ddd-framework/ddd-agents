<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Activity;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The live phases of the read turn's running calls.
 *
 * @property AgentReaderLivePhase[] $elements
 * @method AgentReaderLivePhase[] getElements()
 * @method AgentReaderLivePhase|null first()
 * @method AgentReaderLivePhase|null getByUniqueKey(string $uniqueKey)
 */
class AgentReaderLivePhases extends ObjectSet
{
}
