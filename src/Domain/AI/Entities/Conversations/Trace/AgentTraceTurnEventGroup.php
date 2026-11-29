<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvents;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The turn events of one turn of a trace window, oldest first.
 */
class AgentTraceTurnEventGroup extends ValueObject
{
    /** @var int The position of the turn, from 0 */
    public int $turnPosition = 0;

    /** @var AIConversationTurnEvents The events of the turn, oldest first */
    public AIConversationTurnEvents $turnEvents;

    public function __construct()
    {
        parent::__construct();
        $this->turnEvents = AIConversationTurnEvents::newInstance();
    }

    /**
     * @param int $turnPosition
     * @return string
     */
    public static function buildUniqueKeyOfTurnPosition(int $turnPosition): string
    {
        return static::uniqueKeyStatic('turn' . $turnPosition);
    }

    /** @return string The position of the turn: one group per turn */
    public function uniqueKey(): string
    {
        return static::buildUniqueKeyOfTurnPosition($this->turnPosition);
    }
}
