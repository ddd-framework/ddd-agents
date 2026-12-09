<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsBaseMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A step on the owner's explicit request: the reach carries the request only when the call named the connection, the
 * step creates or sends something new and the turn's message is the acting account's own text (or the owner clicked the
 * stored step); a confirmation of such a step waits as a direct message card for its owner.
 */
class AgentConnectionOwnerRequestStepTest extends UnitTestCase
{
    public function testTheReachCarriesTheRequestOnlyForANamedConnectionAnOwnTextAndACreatingOrSendingStep(): void
    {
        $sendOperation = $this->buildOperation(AgentConnectionAction::OPERATION_SEND, AIConversationMessage::AUTHOR_USER);
        self::assertNull($sendOperation->getReach()->ownerRequestedConnectionId, 'the call did not name the connection');
        $sendOperation->isConnectionNamedByCall = true;
        self::assertSame(3, $sendOperation->getReach()->ownerRequestedConnectionId);
        self::assertSame(AgentConnectionAction::OPERATION_SEND, $sendOperation->getReach()->ownerRequestedOperation);

        $readOperation = $this->buildOperation('READ', AIConversationMessage::AUTHOR_USER);
        $readOperation->isConnectionNamedByCall = true;
        self::assertNull($readOperation->getReach()->ownerRequestedConnectionId, 'never a read');

        $platformOperation = $this->buildOperation(AgentConnectionAction::OPERATION_SEND, 'PLATFORM');
        $platformOperation->isConnectionNamedByCall = true;
        self::assertNull($platformOperation->getReach()->ownerRequestedConnectionId, 'a message the owner did not write is no request');

        $clickProvenance = new AgentToolCallProvenance(conversationId: 50);
        $clickProvenance->conversationOwnerAccountId = 7;
        $clickProvenance->stepConfirmationId = 12;
        $clickedStepOperation = AgentConnectionOperation::create($this->buildConnection(), AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 7, $clickProvenance);
        $clickedStepOperation->isConnectionNamedByCall = true;
        self::assertSame(3, $clickedStepOperation->getReach()->ownerRequestedConnectionId, 'the owner\'s click on the stored step');
    }

    public function testADirectMessageCardWaitsWithoutAMessageIdAndKeepsItsMarkOncePosted(): void
    {
        $pendingCard = AgentStepChatCard::fromStoredValue(AgentStepChatCard::pendingDirectMessage()->toStoredValue());
        self::assertNotNull($pendingCard);
        self::assertTrue($pendingCard->isDirectMessage);
        self::assertFalse($pendingCard->isPosted());

        $postedCard = AgentStepChatCard::pendingDirectMessage();
        $postedCard->messageId = '1712.0001';
        $postedCard->token = str_repeat('a', 32);
        $postedCard->channelId = 'D123';
        $readCard = AgentStepChatCard::fromStoredValue($postedCard->toStoredValue());
        self::assertTrue($readCard->isDirectMessage);
        self::assertTrue($readCard->isPosted());
        self::assertNull(AgentStepChatCard::fromStoredValue(['messageId' => '', 'token' => str_repeat('a', 32)]), 'a card of before without a message id stays unread');
    }

    /**
     * The space check a tool runs before a boundary of the release checks the same reach as the step: a connection the
     * call named reaches its owner's request there too (before, the check ran without the mark and refused the request
     * in a space others read with "only for me").
     */
    public function testTheSpaceCheckBeforeABoundaryCarriesTheNameOfTheCall(): void
    {
        $recordingOperationsService = new class extends AgentConnectionOperationsService {
            /** @var AgentConnectionOperation[] */
            public array $checkedOperations = [];

            public function requireConnectionUsableHere(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): void
            {
                $this->checkedOperations[] = $agentConnectionOperation;
            }
        };
        $connectionPackage = new class ($recordingOperationsService) extends AgentConnectionsBaseMCPPackage {
            public const string CAPABILITY = AgentConnectionPermission::CAPABILITY_MAIL;

            public function __construct(public AgentConnectionOperationsService $testOperationsService)
            {
            }

            public function checkGatesOfCall(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, ?int $namedConnectionId): void
            {
                $this->namedConnectionIdsOfCalls = [spl_object_id($callProvenance) => $namedConnectionId];
                $this->requireConnectionGatesBeforeBoundary($agentConnection, $callProvenance);
            }

            protected function getOperationsService(): AgentConnectionOperationsService
            {
                return $this->testOperationsService;
            }
        };
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->role = AIConversationMessage::ROLE_USER;
        $sourceUserMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $sourceUserMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 50);
        $callProvenance->conversationOwnerAccountId = 7;

        $connectionPackage->checkGatesOfCall($this->buildConnection(), $callProvenance, 3);
        self::assertTrue($recordingOperationsService->checkedOperations[0]->isConnectionNamedByCall, 'the call named the connection');

        $connectionPackage->checkGatesOfCall($this->buildConnection(), $callProvenance, null);
        self::assertFalse($recordingOperationsService->checkedOperations[1]->isConnectionNamedByCall, 'the call named no connection');
    }

    protected function buildOperation(string $operation, string $authorType): AgentConnectionOperation
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->role = AIConversationMessage::ROLE_USER;
        $sourceUserMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $sourceUserMessage->authorType = $authorType;
        return AgentConnectionOperation::create($this->buildConnection(), AgentConnectionPermission::CAPABILITY_MAIL, $operation, 'sendMail', 7,
            new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 50));
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 7;
        return $agentConnection;
    }
}
