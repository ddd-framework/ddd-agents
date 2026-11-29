<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * DEBUG: a tool loaded at a model call, below the skill that brought it.
 */
class AgentTraceLoadedSkillTool extends ValueObject
{
    /** @var string The name of the tool */
    public string $name = '';

    /** @var int Tokens the tool's schema holds in the context */
    public int $residentTokens = 0;

    /** @var int How often the tool was called since it was loaded */
    public int $usageCount = 0;

    /** @var bool Whether the tool was not loaded at the model call before */
    public bool $isNew = false;
}
