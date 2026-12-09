<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContinueInPersonalSpaceConversationWidget;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarRangeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionChatPostRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionChatThreadRequestDto;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\SkippedDrivesAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\SpaceCheckFirstCalendarTestMCPPackage;
use DDD\Tests\Agents\Support\Connections\SpaceCheckFirstChatTestMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A tool that checks a boundary of the release (a channel, a calendar) before its read runs the space check first:
 * in a conversation others read, the owner's connection set "only for me" is refused by the audience gate with the
 * button to continue in the personal space, never with "not released" from the boundary.
 */
class AgentConnectionSpaceCheckBeforeBoundaryTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;
    protected const int SHARED_CONVERSATION_ID = 700;
    protected const int AGENT_SPACE_ID = 13;

    public function testReadChatThreadInASharedSpaceIsRefusedByTheSpaceCheckWithTheContinueButton(): void
    {
        $operationsService = $this->buildOperationsService();
        $chatPackage = new SpaceCheckFirstChatTestMCPPackage($this->buildConnection(), $operationsService);
        $chatThreadRequestDto = new AgentConnectionChatThreadRequestDto();
        $chatThreadRequestDto->channelId = 'C0123456';
        $chatThreadRequestDto->threadId = '1732700000.123456';

        $refusal = $this->catchRefusal(fn () => $chatPackage->readChatThread($chatThreadRequestDto, $this->buildCallProvenance('readChatThread')));

        self::assertStringContainsString('only for me', $refusal->getMessage());
        self::assertStringNotContainsString('is not released for', $refusal->getMessage());
        self::assertCount(1, $operationsService->appendedWidgets);
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0]);
    }

    public function testPostChatMessageInASharedSpaceIsRefusedByTheSpaceCheckWithTheContinueButton(): void
    {
        $operationsService = $this->buildOperationsService();
        $chatPackage = new SpaceCheckFirstChatTestMCPPackage($this->buildConnection(), $operationsService);
        $chatPostRequestDto = new AgentConnectionChatPostRequestDto();
        $chatPostRequestDto->channelId = 'C0123456';
        $chatPostRequestDto->text = 'Report';

        $refusal = $this->catchRefusal(fn () => $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage')));

        self::assertStringContainsString('only for me', $refusal->getMessage());
        self::assertStringNotContainsString('is not released for', $refusal->getMessage());
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0] ?? null);
    }

    public function testACalendarReadInASharedSpaceIsRefusedByTheSpaceCheckNotByTheCalendarBoundary(): void
    {
        $operationsService = $this->buildOperationsService();
        $calendarPackage = new SpaceCheckFirstCalendarTestMCPPackage($this->buildConnection(), $operationsService);
        $calendarRangeRequestDto = new AgentConnectionCalendarRangeRequestDto();
        $calendarRangeRequestDto->calendarId = 'primary';

        $refusal = $this->catchRefusal(fn () => $calendarPackage->listCalendarEvents($calendarRangeRequestDto, $this->buildCallProvenance('listCalendarEvents')));

        self::assertStringContainsString('only for me', $refusal->getMessage());
        self::assertStringNotContainsString('is outside what', $refusal->getMessage());
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0] ?? null);
    }

    public function testARefusedReadShowsThePermissionRefusalAndKeepsTheContinueButtonAsOneMoreWayOut(): void
    {
        $operationsService = $this->buildOperationsService();
        $operationsService->showsPermissionRefusal = true;
        $calendarPackage = new SpaceCheckFirstCalendarTestMCPPackage($this->buildConnection(), $operationsService);
        $calendarRangeRequestDto = new AgentConnectionCalendarRangeRequestDto();
        $calendarRangeRequestDto->calendarId = 'primary';

        $refusal = $this->catchRefusal(fn () => $calendarPackage->listCalendarEvents($calendarRangeRequestDto, $this->buildCallProvenance('listCalendarEvents')));

        self::assertCount(1, $operationsService->shownRefusalOperations, 'the refusal with its limits and ways out, a read too');
        self::assertNotContains($operationsService->shownRefusalOperations[0]->operation, AgentConnectionAccess::OWNER_REQUEST_OPERATIONS, 'a reading step (the calendar search)');
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0] ?? null, 'the continue button stays');
        self::assertStringContainsString('shown below as a widget', $refusal->getMessage());
        self::assertStringContainsString('continues the request in the owner\'s personal space', $refusal->getMessage());
    }

    protected function catchRefusal(callable $toolCall): AgentConnectionRefusedException
    {
        try {
            $toolCall();
        } catch (AgentConnectionRefusedException $refusal) {
            return $refusal;
        }
        self::fail('The tool was expected to refuse.');
    }

    protected function buildOperationsService(): SkippedDrivesAgentConnectionOperationsService
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::OWNER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $agentConnectionsService->conversationIdsReadByOthers = [self::SHARED_CONVERSATION_ID];
        $levelsByCapability = [
            AgentConnectionPermission::CAPABILITY_CHAT => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ,
        ];
        foreach ($levelsByCapability as $capability => $level) {
            $agentConnectionPermission = AgentConnectionPermission::newInstance();
            $agentConnectionPermission->id = $agentConnectionsService->permissions->count() + 1;
            $agentConnectionPermission->capability = $capability;
            $agentConnectionPermission->level = $level;
            $agentConnectionsService->permissions->add($agentConnectionPermission);
        }
        return new SkippedDrivesAgentConnectionOperationsService($agentConnectionsService);
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 77;
        $agentConnection->provider = 'FAKE';
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = 'Anna (Workspace)';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }

    protected function buildCallProvenance(string $toolName): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        $sourceUserMessage->message = 'Read the release thread';
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: self::SHARED_CONVERSATION_ID, toolName: $toolName, conversation: AIConversation::newInstance());
        $callProvenance->agentSpaceId = self::AGENT_SPACE_ID;
        $callProvenance->conversationOwnerAccountId = self::OWNER_ACCOUNT_ID;
        return $callProvenance;
    }
}
