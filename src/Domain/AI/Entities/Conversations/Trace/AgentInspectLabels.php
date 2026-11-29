<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The labels an application gives the accounts or the agent spaces of a list page.
 *
 * @property AgentInspectLabel[] $elements
 * @method AgentInspectLabel[] getElements()
 * @method AgentInspectLabel|null first()
 * @method AgentInspectLabel|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectLabels extends ObjectSet
{
}
