<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The window of a trace read in the list of turns: the first and the last position, from 0; both null when the window
 * is empty.
 */
class AgentTraceTurnWindow extends ValueObject
{
    /** @var int|null The position of the first turn of the window */
    public ?int $firstTurnPosition = null;

    /** @var int|null The position of the last turn of the window */
    public ?int $lastTurnPosition = null;

    /**
     * @param int|null $firstTurnPosition
     * @param int|null $lastTurnPosition
     * @return static
     */
    public static function of(?int $firstTurnPosition, ?int $lastTurnPosition): static
    {
        $agentTraceTurnWindow = new static();
        $agentTraceTurnWindow->firstTurnPosition = $firstTurnPosition;
        $agentTraceTurnWindow->lastTurnPosition = $lastTurnPosition;
        return $agentTraceTurnWindow;
    }

    /** @return bool Whether the window holds no turn */
    public function isEmpty(): bool
    {
        return $this->firstTurnPosition === null || $this->lastTurnPosition === null;
    }
}
