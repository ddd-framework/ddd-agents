<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A record a tool call names by id in its arguments: the name of the argument (`campaignId`, `worldIds`) and one id.
 * Read from the arguments alone, with no knowledge of the tool; the application maps argument names to its screens.
 */
class AgentTraceEntityReference extends ValueObject
{
    /** @var string The name of the argument the id was read from */
    public string $argumentName = '';

    /** @var int The id */
    public int $id = 0;

    /**
     * @param string $argumentName
     * @param int $id
     * @return static
     */
    public static function of(string $argumentName, int $id): static
    {
        $agentTraceEntityReference = new static();
        $agentTraceEntityReference->argumentName = $argumentName;
        $agentTraceEntityReference->id = $id;
        return $agentTraceEntityReference;
    }
}
