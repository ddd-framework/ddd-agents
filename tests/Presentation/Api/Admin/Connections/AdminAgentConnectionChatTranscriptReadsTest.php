<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatActivityGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatStepConfirmationGetRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;
use Throwable;

/**
 * The reads of a chat conversation's read-only transcript (a stored step, the running turn's activity, the realtime
 * grant): the host's access hook first, before the conversation is looked up; another person's direct messages answer
 * 404; the realtime grant is refused until the application provides its transport.
 */
class AdminAgentConnectionChatTranscriptReadsTest extends UnitTestCase
{
    public function testEveryReadAsksTheAccessHookBeforeItLooksUpTheConversation(): void
    {
        $controller = $this->buildController(AgentConnectionThread::SCOPE_THREAD, 5);
        $controller->accessAllowed = false;

        foreach ($this->buildReads($controller) as $readName => $read) {
            try {
                $read();
                self::fail("$readName answered without the access hook");
            } catch (ForbiddenException) {
            }
        }

        self::assertSame(3, $controller->accessHookCalls);
        self::assertSame(0, $controller->chatConversationsService->threadReads, 'refused before the conversation is looked up');
    }

    public function testTheDirectMessagesOfAnotherPersonAnswerNotFound(): void
    {
        $controller = $this->buildController(AgentConnectionThread::SCOPE_DIRECT, 6);

        foreach ($this->buildReads($controller) as $readName => $read) {
            try {
                $read();
                self::fail("$readName answered for another person's direct messages");
            } catch (NotFoundException $notFoundException) {
                self::assertSame('conversation_not_found', $notFoundException->getMessage(), $readName);
            }
        }
    }

    public function testAConversationWithoutItsAgentConversationAnswersNotFound(): void
    {
        $controller = $this->buildController(AgentConnectionThread::SCOPE_THREAD, 5);
        $controller->chatConversationsService->agentConnectionThread->aiConversationId = null;

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('conversation_not_found');
        $controller->getAgentConnectionChatConversationRealtimeToken($this->buildConversationRequest());
    }

    public function testWithoutTheApplicationsTransportThereIsNoRealtimeGrant(): void
    {
        $controller = $this->buildController(AgentConnectionThread::SCOPE_DIRECT, 5);

        try {
            $controller->getAgentConnectionChatConversationRealtimeToken($this->buildConversationRequest());
            self::fail('the package grants no realtime signal');
        } catch (NotFoundException $notFoundException) {
            self::assertSame('The application has no realtime signal for chat conversations.', $notFoundException->getMessage());
        }
        self::assertSame(1, $controller->chatConversationsService->threadReads, 'the own direct messages are readable');
    }

    protected function buildController(string $scope, int $openedByAccountId): AdminAgentConnectionChatTranscriptReadsFixtureController
    {
        $signedInAccount = new Account();
        $signedInAccount->id = 5;
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        $controller = new AdminAgentConnectionChatTranscriptReadsFixtureController($signedInAccount, $agentConnection);
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 11;
        $agentConnectionThread->agentConnectionId = 3;
        $agentConnectionThread->scope = $scope;
        $agentConnectionThread->openedByAccountId = $openedByAccountId;
        $agentConnectionThread->aiConversationId = 7;
        $controller->chatConversationsService->agentConnectionThread = $agentConnectionThread;
        return $controller;
    }

    /** @return array<string, callable(): mixed> the three reads of the transcript, each on conversation 11 */
    protected function buildReads(AdminAgentConnectionChatTranscriptReadsFixtureController $controller): array
    {
        $stepRequest = new AdminAgentConnectionChatStepConfirmationGetRequestDto();
        $stepRequest->connectionId = 3;
        $stepRequest->conversationId = 11;
        $stepRequest->stepConfirmationId = 41;
        $activityRequest = new AdminAgentConnectionChatActivityGetRequestDto();
        $activityRequest->connectionId = 3;
        $activityRequest->conversationId = 11;
        $conversationRequest = $this->buildConversationRequest();
        return [
            'stepConfirmation' => fn (): mixed => $controller->getAgentConnectionChatConversationStepConfirmation($stepRequest),
            'activity' => fn (): mixed => $controller->getAgentConnectionChatConversationActivity($activityRequest),
            'realtimeToken' => fn (): mixed => $controller->getAgentConnectionChatConversationRealtimeToken($conversationRequest),
        ];
    }

    protected function buildConversationRequest(): AdminAgentConnectionChatConversationGetRequestDto
    {
        $conversationRequest = new AdminAgentConnectionChatConversationGetRequestDto();
        $conversationRequest->connectionId = 3;
        $conversationRequest->conversationId = 11;
        return $conversationRequest;
    }
}
