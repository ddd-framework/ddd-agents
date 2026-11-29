<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A stored value as capped JSON ({@see AgentTraceDecision::encodeCapped()}): the text and whether it was cut; both
 * null for no value.
 */
class AgentTraceCappedJson extends ValueObject
{
    /** @var string|null The JSON, credentials shortened and cut; null for no value */
    public ?string $json = null;

    /** @var bool|null Whether {@see $json} was cut; null for no value */
    public ?bool $isCut = null;

    /**
     * @param string|null $json
     * @param bool|null $isCut
     * @return static
     */
    public static function of(?string $json, ?bool $isCut): static
    {
        $agentTraceCappedJson = new static();
        $agentTraceCappedJson->json = $json;
        $agentTraceCappedJson->isCut = $isCut;
        return $agentTraceCappedJson;
    }
}
