<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunRelease;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The turn end deletes the admin stamps of the rows the turn answered — and only those: a release that re-fires for an
 * owner input that arrived during the turn, and a turn that waits for its sub-agents, keep every stamp for the turn
 * that answers it.
 */
class AdminStampsAtTheTurnEndTest extends IntegrationTestCase
{
    protected AgentAdminOperatedOwnerInputServiceDouble $agentAdminOperatedOwnerInputService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentAdminOperatedOwnerInputService = new AgentAdminOperatedOwnerInputServiceDouble();
        $this->replaceService(AgentAdminOperatedOwnerInputService::class, $this->agentAdminOperatedOwnerInputService);
    }

    public function testAnAnsweredTurnDeletesTheStampsOfItsRows(): void
    {
        $conversation = $this->buildConversationWithAdminRowsAt(2);
        $this->forgetAtTheTurnEnd($conversation, $this->buildRelease(AIConversationTurnEvent::OUTCOME_ANSWERED));
        self::assertNull($this->agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($this->freshCopy(), 2, 102));
    }

    public function testARowThatArrivedDuringTheTurnKeepsItsStampForTheReFiredTurn(): void
    {
        // the admin typed again at index 4 while the turn of index 2 ran: the release re-fires for it
        $conversation = $this->buildConversationWithAdminRowsAt(2, 4);
        $runRelease = $this->buildRelease(AIConversationTurnEvent::OUTCOME_ANSWERED);
        $runRelease->reFiresAfterRelease = true;
        $this->forgetAtTheTurnEnd($conversation, $runRelease);
        self::assertSame(9, $this->agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($this->freshCopy(), 4, 104));
    }

    public function testATurnThatWaitsForItsSubAgentsKeepsTheStamp(): void
    {
        $conversation = $this->buildConversationWithAdminRowsAt(2);
        $this->forgetAtTheTurnEnd($conversation, $this->buildRelease(AIConversationTurnEvent::OUTCOME_WAITING_FOR_SUB_AGENTS));
        self::assertSame(9, $this->agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($this->freshCopy(), 2, 102));
    }

    protected function forgetAtTheTurnEnd(AIConversation $conversation, AgentRunRelease $runRelease): void
    {
        $aIConversationAgentService = new class extends AIConversationAgentService {
            public function forgetAtTheTurnEnd(AIConversation $conversation, AgentRunRelease $runRelease): void
            {
                $this->forgetAdminStampsAnsweredByTurn($conversation, $runRelease);
            }
        };
        $aIConversationAgentService->forgetAtTheTurnEnd($conversation, $runRelease);
    }

    protected function buildRelease(string $turnEndOutcome): AgentRunRelease
    {
        $runRelease = new AgentRunRelease();
        $runRelease->turnEndOutcome = $turnEndOutcome;
        return $runRelease;
    }

    protected function buildConversationWithAdminRowsAt(int ...$messageIndexes): AIConversation
    {
        $conversation = $this->freshCopy();
        foreach ($messageIndexes as $messageIndex) {
            $ownerRow = AIConversationMessage::newInstance();
            $ownerRow->indexInConversation = $messageIndex;
            $ownerRow->id = 100 + $messageIndex;
            $ownerRow->role = AIConversationMessage::ROLE_USER;
            $ownerRow->authorType = AIConversationMessage::AUTHOR_USER;
            $ownerRow->messageType = AIConversationMessage::MESSAGE_TEXT;
            $ownerRow->message = 'Delete it.';
            $conversation->messages->add($ownerRow);
            $this->agentAdminOperatedOwnerInputService->stampOwnerInputOperatedByAdmin($conversation, $ownerRow, 9);
        }
        return $conversation;
    }

    protected function freshCopy(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 70;
        $conversation->messages = new AIConversationMessages();
        return $conversation;
    }
}
