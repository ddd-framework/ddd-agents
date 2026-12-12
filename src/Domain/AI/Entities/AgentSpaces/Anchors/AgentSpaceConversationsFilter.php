<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The space filter of the conversations list: one space by id, or every space of one anchored kind (and, reserved for
 * the record spaces of a later release, one record kind). Empty = no filter.
 */
class AgentSpaceConversationsFilter extends ValueObject
{
    /** @var int|null Only the conversations of this space */
    public ?int $agentSpaceId = null;

    /** @var string|null Only the conversations of anchored spaces of this kind (SHARED, PERSONAL; RECORD reserved) */
    public ?string $kind = null;

    /** @var string|null RESERVED: with the record kind, only spaces of this record kind */
    public ?string $recordKind = null;

    public function isEmpty(): bool
    {
        return $this->agentSpaceId === null && $this->kind === null;
    }
}
