<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveReferenceResolver;

/**
 * References `external/<id>` of the tests: the items listed lie in the mount `library` of the call (a connected drive
 * the call reaches); any other item lies in no mount of the call.
 */
class LibraryItemsAgentDriveReferenceResolver implements AgentDriveReferenceResolver
{
    /** @var int[] The items that lie in the mount `library` */
    public array $libraryItemIds = [];

    public function getReferencePrefix(): string
    {
        return 'external/';
    }

    public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
    {
        return in_array($itemId, $this->libraryItemIds, true) ? $agentDriveMounts->findByMountName('library') : null;
    }
}
