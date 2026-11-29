<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentUIScreen;
use DDD\Domain\AI\Entities\ClientTools\AgentUIState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentUIScreenCatalogService;

/** An application's screen catalog that describes every UI state as the given screen */
class FixedScreenCatalogServiceDouble extends AgentUIScreenCatalogService
{
    public AgentUIScreen $fixedScreen;

    public function __construct(AgentUIScreen $fixedScreen)
    {
        $this->fixedScreen = $fixedScreen;
    }

    public function describeScreen(AgentUIState $agentUIState, AIConversation $conversation): ?AgentUIScreen
    {
        return $this->fixedScreen;
    }
}
