<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Each skill or tool of one load ({@see AgentTraceSkillLoad::$skills}), in the order they were asked for.
 *
 * @property AgentTraceSkillLoadEntry[] $elements
 * @method AgentTraceSkillLoadEntry[] getElements()
 * @method AgentTraceSkillLoadEntry|null first()
 * @method AgentTraceSkillLoadEntry|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceSkillLoadEntries extends ObjectSet
{
}
