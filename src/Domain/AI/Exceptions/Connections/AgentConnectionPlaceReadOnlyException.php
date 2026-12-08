<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\ForbiddenException;

/**
 * A person's write (an upload, a new folder, a copy, a rename, a move, a trash) into a place of a connected drive set
 * to READ (`AgentConnectionDriveRoot::$filesLevel`), refused with 403 by
 * `AgentConnectionOperationsService::runPersonStep()` before the provider is called. The message names the place and
 * the connection; `reasonCode` is {@see REASON_CODE}, the code a screen decides by, and `agentConnectionDriveRootId`
 * names the root that is the place. The agent's write into such a place is refused by the outward gate with
 * `AgentConnectionRefusedException` instead.
 *
 * @phpstan-consistent-constructor
 */
class AgentConnectionPlaceReadOnlyException extends ForbiddenException
{
    /** @var string The reason code of a write refused because its place is read only */
    public const string REASON_CODE = 'PLACE_READ_ONLY';

    /** @var string The code a screen decides by: {@see REASON_CODE} */
    public string $reasonCode = self::REASON_CODE;

    /** @var int|null The root (the place) whose level refused the write */
    public ?int $agentConnectionDriveRootId = null;

    /** The refusal with its message and the root that is the place */
    public static function forPlace(string $message, int $agentConnectionDriveRootId): static
    {
        $placeReadOnlyException = new static($message);
        $placeReadOnlyException->agentConnectionDriveRootId = $agentConnectionDriveRootId;
        return $placeReadOnlyException;
    }
}
