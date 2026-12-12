<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;

/** The fork-join service in a project directory of the test's choice (no kernel container in a unit test). */
class AgentToolCallForkJoinServiceInProjectDouble extends AgentToolCallForkJoinService
{
    public function __construct(protected ?string $projectDirectoryOfTheTest)
    {
    }

    public function findProjectDirectory(): ?string
    {
        return $this->projectDirectoryOfTheTest;
    }
}
