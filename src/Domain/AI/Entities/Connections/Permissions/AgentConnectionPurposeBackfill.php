<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the optional data step of the permissions release found and wrote
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::backfillPurposesFromOwnership()}): the rows of
 * before without a stored purpose, and how many of them take PERSONAL and AGENT.
 */
class AgentConnectionPurposeBackfill extends ValueObject
{
    /** @var int The connections without a stored purpose */
    public int $foundCount = 0;

    /** @var int The connections whose purpose was stored (0 on a dry run) */
    public int $writtenCount = 0;

    /** @var int Of the found ones: those that take PERSONAL (not agent-owned) */
    public int $personalCount = 0;

    /** @var int Of the found ones: those that take AGENT (agent-owned) */
    public int $agentCount = 0;

    /** The counts per purpose as one line ("PERSONAL: 3, AGENT: 1"); empty when nothing was found */
    public function describeCountsByPurpose(): string
    {
        $parts = [];
        if ($this->personalCount > 0) {
            $parts[] = 'PERSONAL: ' . $this->personalCount;
        }
        if ($this->agentCount > 0) {
            $parts[] = 'AGENT: ' . $this->agentCount;
        }
        return implode(', ', $parts);
    }
}
