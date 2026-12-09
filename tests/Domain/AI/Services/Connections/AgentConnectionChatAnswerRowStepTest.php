<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepApprovalSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The answer row a chat writes for a step (a click on the card's button or a text answer) names the step it answered,
 * so the admin's transcript assigns it by id and never by the time of the row.
 */
class AgentConnectionChatAnswerRowStepTest extends UnitTestCase
{
    public function testTheAnswerRowNamesTheStepItAnswered(): void
    {
        $service = new AnswerRowRecordingCardsService();
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->aiConversationId = 35303;
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 28;
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 7;
        $inbound = new AgentConnectionInbound();
        $inbound->externalUserId = 'U0OWNER';
        $inbound->messageId = '1765249440.000100';
        $inbound->text = 'ja, mach';

        $service->recordAnswer($agentConnection, $agentConnectionThread, $agentStepConfirmation, true, AgentConnectionThreadMessage::DECIDED_BY_TEXT, $inbound, 5);

        self::assertCount(1, $service->threadMessagesService->persisted);
        $answerRow = $service->threadMessagesService->persisted[0];
        self::assertSame(41, $answerRow->stepConfirmationId);
        self::assertSame(AgentConnectionThreadMessage::MARKER_STEP_APPROVED, $answerRow->marker);
        self::assertSame(5, $answerRow->authorAccountId);
    }
}

/** The cards service with the chat schema present and the rows it persists recorded; reads and writes nothing else. */
class AnswerRowRecordingCardsService extends AgentConnectionChatStepCardsService
{
    public AnswerRowRecordingThreadMessagesService $threadMessagesService;

    public function __construct()
    {
        $this->threadMessagesService = new AnswerRowRecordingThreadMessagesService();
    }

    public function recordAnswer(
        AgentConnection $agentConnection,
        AgentConnectionThread $agentConnectionThread,
        AgentStepConfirmation $agentStepConfirmation,
        bool $approves,
        string $decidedBy,
        AgentConnectionInbound $inbound,
        int $accountId
    ): void {
        $this->recordAnswerMessage($agentConnection, $agentConnectionThread, $agentStepConfirmation, $approves, $decidedBy, $inbound, $accountId, new AgentConnectionStepApprovalSettings());
    }

    protected function isChatSchemaComplete(): bool
    {
        return true;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        return $this->threadMessagesService;
    }
}

/** Records the rows instead of writing them. */
class AnswerRowRecordingThreadMessagesService extends AgentConnectionThreadMessagesService
{
    /** @var AgentConnectionThreadMessage[] */
    public array $persisted = [];

    public function __construct()
    {
    }

    public function persistMessage(AgentConnectionThreadMessage $agentConnectionThreadMessage): AgentConnectionThreadMessage
    {
        $this->persisted[] = $agentConnectionThreadMessage;
        return $agentConnectionThreadMessage;
    }
}
