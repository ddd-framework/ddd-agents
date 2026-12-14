<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The hits of ONE root of a search over several roots of a connection
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService::searchInsideRootsOfConnection()}): the
 * root's own page, with its own continuation (the one {@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService::searchInsideRoots()}
 * for this root alone reads) and its own deadline cut
 */
class AgentConnectionDriveRootSearch extends ValueObject
{
    /** @var string The provider id of the root */
    public string $rootItemId = '';

    /** The root's hits; `nextPageToken` continues this root alone */
    public AgentConnectionDriveItems $driveItems;

    public function __construct()
    {
        $this->driveItems = AgentConnectionDriveItems::newInstance();
        parent::__construct();
    }

    public static function ofRoot(string $rootItemId): static
    {
        $agentConnectionDriveRootSearch = new static();
        $agentConnectionDriveRootSearch->rootItemId = $rootItemId;
        return $agentConnectionDriveRootSearch;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->rootItemId);
    }
}
