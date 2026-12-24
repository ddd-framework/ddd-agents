<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * `isCausedByAdmin()` without a stored stamp: the dispatching request stamps the admin's message (in its process and
 * in the turn's cache entry), a worker that loads the conversation fresh reads it from the cache, the same process reads
 * its own copy; an ordinary owner's message reads false; once the turn that answered it ended, nothing is left. Nothing
 * of it is in the stored working state.
 */
class AgentToolCallProvenanceAdminFactInTheWorkerTest extends IntegrationTestCase
{
    protected const int ADMIN_ACCOUNT_ID = 9;

    protected AgentAdminOperatedOwnerInputServiceDouble $agentAdminOperatedOwnerInputService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentAdminOperatedOwnerInputService = new AgentAdminOperatedOwnerInputServiceDouble();
        $this->replaceService(AgentAdminOperatedOwnerInputService::class, $this->agentAdminOperatedOwnerInputService);
    }

    public function testTheAdminsMessageCausesTheCallInTheSyncDriveAndInTheWorker(): void
    {
        $requestConversation = $this->buildConversation();
        $adminRow = $this->addOwnerRow($requestConversation, 4);
        $this->agentAdminOperatedOwnerInputService->stampOwnerInputOperatedByAdmin($requestConversation, $adminRow, self::ADMIN_ACCOUNT_ID);

        // the synchronous drive: the same process, the same conversation object
        $callRow = $this->addCallRow($requestConversation, 5);
        self::assertTrue($this->buildProvenance($requestConversation, $adminRow, $callRow)->isCausedByAdmin());

        // the worker: the conversation loaded fresh, the cache carries the fact
        $workerConversation = $this->buildConversation();
        $workerAdminRow = $this->addOwnerRow($workerConversation, 4);
        $workerCallRow = $this->addCallRow($workerConversation, 5);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $this->buildProvenance($workerConversation, $workerAdminRow, $workerCallRow)->getAdminAccountId());

        // nothing about an admin is in what the working state stores
        $storedWorkingState = $requestConversation->getAgentWorkingState()->mapToRepository();
        self::assertNull($storedWorkingState['adminOperatedOwnerMessages']);
        self::assertStringNotContainsString((string)self::ADMIN_ACCOUNT_ID . ',', (string)json_encode($storedWorkingState));

        // the turn ended: execution state is gone, a later call reads no admin
        $this->agentAdminOperatedOwnerInputService->forgetStampsAnsweredByTurn($workerConversation, 4);
        self::assertFalse($this->buildProvenance($this->freshCopyWithRows(), $workerAdminRow, $workerCallRow)->isCausedByAdmin());
    }

    public function testAnOrdinaryOwnersMessageIsNoAdmins(): void
    {
        $conversation = $this->buildConversation();
        $ownerRow = $this->addOwnerRow($conversation, 4);
        $callRow = $this->addCallRow($conversation, 5);
        self::assertFalse($this->buildProvenance($conversation, $ownerRow, $callRow)->isCausedByAdmin());
    }

    protected function freshCopyWithRows(): AIConversation
    {
        $conversation = $this->buildConversation();
        $this->addOwnerRow($conversation, 4);
        $this->addCallRow($conversation, 5);
        return $conversation;
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 70;
        $conversation->messages = new AIConversationMessages();
        return $conversation;
    }

    protected function addOwnerRow(AIConversation $conversation, int $index): AIConversationMessage
    {
        $ownerRow = $this->buildRow($index);
        $ownerRow->role = AIConversationMessage::ROLE_USER;
        $ownerRow->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerRow->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerRow->message = 'Delete the project at once.';
        $conversation->messages->add($ownerRow);
        return $ownerRow;
    }

    protected function addCallRow(AIConversation $conversation, int $index): AIConversationMessage
    {
        $callRow = $this->buildRow($index);
        $callRow->role = AIConversationMessage::ROLE_ASSISTANT;
        $callRow->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $callRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $conversation->messages->add($callRow);
        return $callRow;
    }

    protected function buildRow(int $index): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->id = 100 + $index;
        $row->indexInConversation = $index;
        return $row;
    }

    protected function buildProvenance(AIConversation $conversation, AIConversationMessage $sourceRow, AIConversationMessage $callRow): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance($sourceRow, $callRow, 70, null, 70, $conversation->messages, null, 'deleteProject', $conversation);
    }
}
