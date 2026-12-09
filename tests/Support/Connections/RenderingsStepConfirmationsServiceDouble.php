<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/** The steps service answering the scripted step of a card. */
class RenderingsStepConfirmationsServiceDouble extends AgentStepConfirmationsService
{
    /** @var array<string, AgentStepConfirmation> */
    public array $stepsByCard = [];

    public function __construct()
    {
    }

    /** @var int How often the newest steps of a conversation were read */
    public int $newestStepsReads = 0;

    public function findNewestStepsOfConversationIgnoringRights(int $aiConversationId): AgentStepConfirmations
    {
        $this->newestStepsReads++;
        return AgentStepConfirmations::newInstance();
    }

    public function findStepOfChatCard(
        int $aiConversationId,
        int $agentConnectionId,
        string $cardMessageId,
        ?AgentStepConfirmations $newestStepsOfConversation = null
    ): ?AgentStepConfirmation {
        return $this->stepsByCard[$cardMessageId] ?? null;
    }
}
