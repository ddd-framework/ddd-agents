<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;

/** The states service with the host switch set by the test instead of the configuration. */
class AgentConversationFileStatesServiceWithSwitch extends AgentConversationFileStatesService
{
    public bool $isSwitchedOn = self::DEFAULT_SCAN_STATE_FOR_EVERY_READER;

    public function isScanStateShownToEveryReader(): bool
    {
        return $this->isSwitchedOn;
    }
}
