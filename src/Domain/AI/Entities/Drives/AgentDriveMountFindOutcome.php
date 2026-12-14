<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one mount gave a `findFiles` call before the answers are merged in mount order
 * ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService}): its result, or why it has none
 */
class AgentDriveMountFindOutcome extends ValueObject
{
    public ?AgentDriveMount $agentDriveMount = null;

    /** @var string The mount's continuation this call started from ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService::CONTINUATION_START}: its first page) */
    public string $askedContinuation = '';

    /** @var int Hits of the asked page already shown by the previous call (dropped from {@see $agentDriveFindResult}) */
    public int $askedSkipCount = 0;

    /** @var bool The mount was not asked: an earlier answer had no further page here */
    public bool $isDone = false;

    /** @var AgentDriveFindResult|null The mount's answer, the hits already shown left out */
    public ?AgentDriveFindResult $agentDriveFindResult = null;

    /** @var bool The mount's store has no search */
    public bool $isWithoutSearch = false;

    /** @var string|null The store's refusal (a filter it refuses, a place no longer reachable) */
    public ?string $refusalMessage = null;

    /** @var bool The mount's search did not answer within the deadline of a search over several mounts */
    public bool $isTimedOut = false;

    /** @var bool The mount was not asked because the hits of the mounts before it filled the limit (one mount at a time) */
    public bool $isNotAsked = false;
}
