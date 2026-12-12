<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LocalSituation;

use DDD\Domain\AI\Entities\Conversations\AIConversation;

/** A stored conversation whose activity stamp writes nothing. */
class ActivityStampWithoutDatabaseConversation extends AIConversation
{
    public function updatePartialIgnoringRights(string ...$propertyNames): static
    {
        return $this;
    }
}
