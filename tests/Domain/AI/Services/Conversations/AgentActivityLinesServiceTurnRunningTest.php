<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLines;
use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Whether the turn is still in flight: an active helper or a step of the parent's own keeps it open; a helper's step
 * left queued after every helper ended (a helper that failed mid-call) does not.
 */
class AgentActivityLinesServiceTurnRunningTest extends UnitTestCase
{
    protected function service(string ...$childRunStates): AgentActivityLinesService
    {
        $children = new AIConversations();
        foreach ($childRunStates as $childRunState) {
            $child = new AIConversation();
            $child->runState = $childRunState;
            $children->add($child);
        }
        return new class ($children) extends AgentActivityLinesService {
            public function __construct(AIConversations $children)
            {
                $this->lastDelegationChildren = $children;
            }
        };
    }

    protected function idleConversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function elements(string $state, ?int $helperIndex): AgentActivityLines
    {
        $elements = new AgentActivityLines();
        $element = new AgentActivityLine();
        $element->toolCallMessageId = 7001;
        $element->state = $state;
        $element->helperIndex = $helperIndex;
        $elements->add($element);
        return $elements;
    }

    public function testAQueuedStepOfAFailedHelperNoLongerKeepsTheTurnOpen(): void
    {
        $service = $this->service(AIConversationRunState::FAILED);
        self::assertFalse($service->isTurnRunning($this->idleConversation(), $this->elements(AgentActivityLine::STATE_QUEUED, 1)));
    }

    public function testAnActiveHelperKeepsTheTurnOpen(): void
    {
        $service = $this->service(AIConversationRunState::RUNNING);
        self::assertTrue($service->isTurnRunning($this->idleConversation(), $this->elements(AgentActivityLine::STATE_FINISHED, 1)));
    }

    public function testAQueuedStepOfTheParentKeepsTheTurnOpen(): void
    {
        $service = $this->service(AIConversationRunState::FAILED);
        self::assertTrue($service->isTurnRunning($this->idleConversation(), $this->elements(AgentActivityLine::STATE_QUEUED, null)));
    }
}
