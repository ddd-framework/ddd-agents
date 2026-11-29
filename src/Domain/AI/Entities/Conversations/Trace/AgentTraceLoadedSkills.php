<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The skills loaded at a model call, each with its tools ({@see AgentTraceStep::$loadedSkills}).
 *
 * @property AgentTraceLoadedSkill[] $elements
 * @method AgentTraceLoadedSkill[] getElements()
 * @method AgentTraceLoadedSkill|null first()
 * @method AgentTraceLoadedSkill|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceLoadedSkills extends ObjectSet
{
}
