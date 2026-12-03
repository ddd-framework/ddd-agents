<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WorkedSubjects;

use DDD\Domain\AI\Entities\Conversations\AIConversation;

/** @internal a conversation with one loaded package and nothing else to read */
class WorkedSubjectsDatabaseTestConversation extends AIConversation
{
    public function findLoadedPackages(): array
    {
        return [WorkedSubjectsDatabaseTestPackage::class];
    }

    public function refreshAgentSpaceTimezone(): void
    {
    }
}
