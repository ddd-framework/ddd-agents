<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The loaded tools a skill brought.
 *
 * @property AgentTraceLoadedSkillTool[] $elements
 * @method AgentTraceLoadedSkillTool[] getElements()
 * @method AgentTraceLoadedSkillTool|null first()
 * @method AgentTraceLoadedSkillTool|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceLoadedSkillTools extends ObjectSet
{
}
