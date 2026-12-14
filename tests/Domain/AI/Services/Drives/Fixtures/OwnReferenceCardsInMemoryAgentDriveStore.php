<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;

/**
 * The in-memory drive store whose card read answers only its own references (`drive/<id>`), as a drive store does
 * whose connected drives are served beside it: a connected drive's item (`external/<id>`) is read through the mounts
 * of a call ({@see findDriveFiles()}), never by the card read.
 */
class OwnReferenceCardsInMemoryAgentDriveStore extends InMemoryAgentDriveStore
{
    public function findFileCards(array $references, ?int $widgetSelfHydrationKey): AgentDriveFiles
    {
        $ownReferences = array_values(array_filter($references, static fn (string $reference): bool => str_starts_with($reference, 'drive/')));
        return parent::findFileCards($ownReferences, $widgetSelfHydrationKey);
    }
}
