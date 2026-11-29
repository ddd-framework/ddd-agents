<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * DEBUG: a skill loaded at a model call, with what it costs in the context and the tools it brought.
 */
class AgentTraceLoadedSkill extends ValueObject
{
    /** @var string The dotted name of the skill */
    public string $name = '';

    /** @var int Tokens the skill's instructions hold in the context */
    public int $residentTokens = 0;

    /** @var bool Whether the skill is always loaded */
    public bool $isAlwaysLoaded = false;

    /** @var string|null Who loaded the skill (`model`, `structural`, `planItem`, `decisionModel`) */
    public ?string $source = null;

    /** @var string|null Why the skill is loaded: one of the CAUSE_* constants of {@see AgentTraceSkillLoadEntry} */
    public ?string $cause = null;

    /** @var bool Whether the skill was not loaded at the model call before */
    public bool $isNew = false;

    /** @var int Tokens of the skill's instructions and its tools together */
    public int $residentTokensWithTools = 0;

    /** @var AgentTraceLoadedSkillTools The loaded tools the skill brought */
    public AgentTraceLoadedSkillTools $tools;

    public function __construct()
    {
        parent::__construct();
        $this->tools = new AgentTraceLoadedSkillTools();
    }
}
