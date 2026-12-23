<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One side of a move's timeline line ({@see AgentSpaceMoveLine}): which space, so that a reader's client names it in
 * the reader's language today, and the name it had for the mover, the fallback. Pure; stored inside the line's text
 * ({@see AgentSpaceMoveLine::buildDataBlock()}).
 *
 * @phpstan-consistent-constructor
 */
class AgentSpaceMoveLineSpace extends ValueObject
{
    /** @var string A space of the application (no anchor) */
    public const string KIND_APPLICATION = 'APPLICATION';

    /**
     * @var string|null The kind of the space: {@see AgentSpaceAnchor::KIND_SHARED}, {@see AgentSpaceAnchor::KIND_PERSONAL},
     * {@see AgentSpaceAnchor::KIND_RECORD} or {@see self::KIND_APPLICATION}; null when the conversation had no space
     */
    public ?string $kind = null;

    /** @var int|null The id of the space; null when the conversation had no space */
    public ?int $agentSpaceId = null;

    /**
     * @var int|null The key a client knows the space by ({@see AgentSpace::getWidgetSelfHydrationKey()}), what the web's
     * `readAgentSpaceName` takes; null when the space gives none
     */
    public ?int $agentSpaceKey = null;

    /** @var string The name of the space when the move was made, in the mover's language */
    public string $name = '';
}
