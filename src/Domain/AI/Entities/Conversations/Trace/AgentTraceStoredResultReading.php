<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A stored answer of a run in its readable form ({@see AgentTraceSubAgentRun::readResultOfStoredText()}).
 */
class AgentTraceStoredResultReading extends ValueObject
{
    /** @var string The readable text */
    public string $text = '';

    /** @var bool Whether the stored text is the serialized response of a tool */
    public bool $isToolResponse = false;

    /** @var bool Whether that response is an error */
    public bool $isError = false;

    /**
     * @param string $text
     * @param bool $isToolResponse
     * @param bool $isError
     * @return static
     */
    public static function of(string $text, bool $isToolResponse, bool $isError): static
    {
        $agentTraceStoredResultReading = new static();
        $agentTraceStoredResultReading->text = $text;
        $agentTraceStoredResultReading->isToolResponse = $isToolResponse;
        $agentTraceStoredResultReading->isError = $isError;
        return $agentTraceStoredResultReading;
    }
}
