<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The records a tool call names by id ({@see AgentTraceStep::$entityReferences}), in the order of the arguments.
 *
 * @property AgentTraceEntityReference[] $elements
 * @method AgentTraceEntityReference[] getElements()
 * @method AgentTraceEntityReference|null first()
 * @method AgentTraceEntityReference|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceEntityReferences extends ObjectSet
{
}
