<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsChatMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsOverviewMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionChatPostRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionChatThreadRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsListRequestDto;
use DDD\Tests\Agents\Support\Connections\ChannelNamesChatTestMCPPackage;
use DDD\Tests\Agents\Support\Connections\ChannelNamesOverviewTestMCPPackage;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\RecordingChatAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The released chat channels as name and id: `listConnections` names them (`chatChannels`) behind the gates of the
 * chat tools, and `readChatThread` / `postChatMessage` resolve a released channel's exact name to its id. A name never
 * reaches a channel that is not released; an unknown or ambiguous one is refused with the released channels.
 */
class AgentConnectionChatChannelNamesTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;
    protected const int OWN_CONVERSATION_ID = 600;
    protected const int SHARED_CONVERSATION_ID = 700;
    protected const int AGENT_SPACE_ID = 13;

    public function testAReleasedChannelIdIsReadAsItIsWithoutANote(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $chatPackage->readChatThread($this->buildThreadRequest('C-SALES'), $this->buildCallProvenance('readChatThread', self::OWN_CONVERSATION_ID));

        self::assertSame(['C-SALES'], $operationsService->readChannelIds);
        self::assertNull($responseDto->note);
    }

    public function testAReleasedChannelsDisplayNameIsResolvedToItsIdCaseInsensitiveAndTrimmed(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $chatPackage->readChatThread($this->buildThreadRequest('  sales CHANNEL '), $this->buildCallProvenance('readChatThread', self::OWN_CONVERSATION_ID));

        self::assertSame(['C-SALES'], $operationsService->readChannelIds);
        self::assertStringContainsString('C-SALES', (string)$responseDto->note);
        self::assertStringContainsString('use the id', (string)$responseDto->note);
    }

    public function testAPostByDisplayNameGoesToTheResolvedIdAndSaysSo(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);
        $chatPostRequestDto = new AgentConnectionChatPostRequestDto();
        $chatPostRequestDto->channelId = '#Sales channel';
        $chatPostRequestDto->text = 'Report';

        $responseDto = $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage', self::OWN_CONVERSATION_ID));

        self::assertSame(['C-SALES'], $operationsService->postedChannelIds);
        self::assertStringStartsWith('Posted.', (string)$responseDto->note);
        self::assertStringContainsString('C-SALES', (string)$responseDto->note);
    }

    public function testThePostCardNamesTheChannelAndKeepsTheIdAsTarget(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);
        $chatPostRequestDto = new AgentConnectionChatPostRequestDto();
        $chatPostRequestDto->channelId = 'C-SALES';
        $chatPostRequestDto->text = 'Report';

        $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage', self::OWN_CONVERSATION_ID));

        $postOperation = $operationsService->postedOperations[0];
        self::assertSame('Post into #Sales channel', $postOperation->approvalSummary);
        self::assertSame(['#Sales channel'], $postOperation->recipientLabels);
        self::assertSame(['C-SALES'], $postOperation->recipients);
    }

    /** The owner's order is the consent only for a marked tool; the step stays the tool's own to ask. */
    public function testAPostTakesTheOwnersOrderAndItsStepShowsTheWholeText(): void
    {
        $ownerConfirmationAttributes = (new ReflectionMethod(AgentConnectionsChatMCPPackage::class, 'postChatMessage'))->getAttributes(MCPToolRequiresOwnerConfirmation::class);
        self::assertCount(1, $ownerConfirmationAttributes);
        self::assertTrue($ownerConfirmationAttributes[0]->newInstance()->orderInMessageConsents);

        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);
        $chatPostRequestDto = new AgentConnectionChatPostRequestDto();
        $chatPostRequestDto->channelId = 'C-SALES';
        $chatPostRequestDto->text = "Thanks!\n\nStill open: \"two\" orders – ä";
        $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage', self::OWN_CONVERSATION_ID));

        $stepPreview = $operationsService->postedOperations[0]->stepPreview;
        self::assertSame(AgentStepPreview::KIND_CHAT_POST, $stepPreview?->kind);
        self::assertSame($chatPostRequestDto->text, $stepPreview->data['text']);
        self::assertFalse($stepPreview->data['isTextCut']);
        self::assertSame('#Sales channel', $stepPreview->data['channelLabel']);
        self::assertSame('FAKE', $stepPreview->data['provider']);
        self::assertStringContainsString('Team chat', $stepPreview->data['connectionName']);
    }

    public function testATextTooLongForThePreviewIsCutAndMarkedNeverDropped(): void
    {
        $chatPost = AgentConnectionChatPost::newInstance();
        $chatPost->channelId = 'C-SALES';
        $chatPost->text = str_repeat("ä\"\n", 9000);
        $previewData = $chatPost->buildStepPreviewData('#Sales channel');

        self::assertTrue($previewData['isTextCut']);
        self::assertTrue(mb_check_encoding($previewData['text'], 'UTF-8'));
        self::assertStringStartsWith($previewData['text'], $chatPost->text);
        self::assertGreaterThan(5000, strlen($previewData['text']));
        self::assertSame($previewData, AgentStepPreview::of(AgentStepPreview::KIND_CHAT_POST, $previewData)->data);
    }

    public function testThePostCardTakesTheWorkspaceNameEscapedElseTheId(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, '');
        $connection = $this->buildConnection();
        $connection->provider = AgentConnection::PROVIDER_SLACK;
        $chatPackage = new ChannelNamesChatTestMCPPackage($connection, $operationsService);
        $chatPostRequestDto = new AgentConnectionChatPostRequestDto();
        $chatPostRequestDto->channelId = 'C-BOARD';
        $chatPostRequestDto->text = 'Report';

        $chatPackage->workspaceChannelName = "board\u{202E}gpj";
        $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage', self::OWN_CONVERSATION_ID));
        self::assertSame('Post into #' . UnsafeNameCharacters::escapeUnsafeNameCharacters("board\u{202E}gpj"), $operationsService->postedOperations[0]->approvalSummary);

        $chatPackage->workspaceChannelName = null;
        $chatPackage->postChatMessage($chatPostRequestDto, $this->buildCallProvenance('postChatMessage', self::OWN_CONVERSATION_ID));
        self::assertSame('Post into C-BOARD', $operationsService->postedOperations[1]->approvalSummary);
    }

    public function testANameOfAnUnreleasedChannelNeverReachesItAndTheRefusalListsTheReleasedChannels(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $connection = $this->buildConnection();
        // the release limits the reach to C-SALES and C-SUPPORT; "Board" is an address of the connection, not released
        $connection->scopeBoundaries = $this->buildChannelBoundaries('C-SALES', 'C-SUPPORT');
        $chatPackage = new ChannelNamesChatTestMCPPackage($connection, $operationsService);

        $refusal = $this->catchRefusal(fn () => $chatPackage->readChatThread($this->buildThreadRequest('Board'), $this->buildCallProvenance('readChatThread', self::OWN_CONVERSATION_ID)));

        self::assertSame([], $operationsService->readChannelIds);
        self::assertStringContainsString('is not released', $refusal->getMessage());
        self::assertStringContainsString('"Sales channel" = C-SALES', $refusal->getMessage());
        self::assertStringContainsString('"Support" = C-SUPPORT', $refusal->getMessage());
        self::assertStringNotContainsString('C-BOARD', $refusal->getMessage());
    }

    public function testANameOfSeveralReleasedChannelsIsRefusedAsAmbiguous(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $secondSalesAddress = $this->buildChannelAddress(5, 'C-SALES-2', 'sales channel');
        $operationsService->inMemoryAgentConnectionsService->addresses->add($secondSalesAddress);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);

        $refusal = $this->catchRefusal(fn () => $chatPackage->readChatThread($this->buildThreadRequest('Sales channel'), $this->buildCallProvenance('readChatThread', self::OWN_CONVERSATION_ID)));

        self::assertSame([], $operationsService->readChannelIds);
        self::assertStringContainsString('fits several channels', $refusal->getMessage());
        self::assertStringContainsString('C-SALES-2', $refusal->getMessage());
    }

    public function testARefusedChannelInASharedSpaceNamesNoChannelOnlyTheSpaceRefusal(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $chatPackage = new ChannelNamesChatTestMCPPackage($this->buildConnection(), $operationsService);

        $refusal = $this->catchRefusal(fn () => $chatPackage->readChatThread($this->buildThreadRequest('Sales channel'), $this->buildCallProvenance('readChatThread', self::SHARED_CONVERSATION_ID)));

        self::assertStringContainsString('only for me', $refusal->getMessage());
        self::assertStringNotContainsString('C-SALES', $refusal->getMessage());
    }

    public function testListConnectionsNamesTheReleasedChannelsWithNameIdAndCapabilities(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::OWN_CONVERSATION_ID));

        self::assertSame(
            '"Sales channel" = C-SALES (READ, SEND), "Support" = C-SUPPORT (READ, SEND), "Board" = C-BOARD (READ, SEND)',
            $responseDto->connections[0]->chatChannels
        );
    }

    public function testAChannelNameWithAnUnsafeCharacterIsNamedEscaped(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, "Board\u{202E}gpj.exe");
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::OWN_CONVERSATION_ID));

        $escapedName = UnsafeNameCharacters::escapeUnsafeNameCharacters("Board\u{202E}gpj.exe");
        self::assertNotSame("Board\u{202E}gpj.exe", $escapedName);
        self::assertStringNotContainsString("\u{202E}", (string)$responseDto->connections[0]->chatChannels);
        self::assertStringContainsString('"' . $escapedName . '" = C-BOARD', (string)$responseDto->connections[0]->chatChannels);
    }

    public function testListConnectionsAtReadNamesOnlyTheReleasedChannelsForReading(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_READ);
        $connection = $this->buildConnection();
        $connection->scopeBoundaries = $this->buildChannelBoundaries('C-SUPPORT');
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($connection, $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::OWN_CONVERSATION_ID));

        self::assertSame('"Support" = C-SUPPORT (READ)', $responseDto->connections[0]->chatChannels);
    }

    public function testListConnectionsNamesNoChannelWhereTheConnectionIsNotUsableHere(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::SHARED_CONVERSATION_ID));

        self::assertNull($responseDto->connections[0]->chatChannels);
    }

    public function testListConnectionsNamesNoChannelOfAnExpiredConnection(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $connection = $this->buildConnection();
        $connection->status = AgentConnection::STATUS_EXPIRED;
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($connection, $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::OWN_CONVERSATION_ID));

        self::assertNull($responseDto->connections[0]->chatChannels);
    }

    public function testListConnectionsSaysWhenNoChannelIsReleased(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $operationsService->inMemoryAgentConnectionsService->addresses = new AgentConnectionAddresses();
        $overviewPackage = new ChannelNamesOverviewTestMCPPackage($this->buildConnection(), $operationsService);

        $responseDto = $overviewPackage->listConnections(new AgentConnectionsListRequestDto(), $this->buildCallProvenance('listConnections', self::OWN_CONVERSATION_ID));

        self::assertSame(AgentConnectionsOverviewMCPPackage::CHAT_CHANNELS_NONE_RELEASED, $responseDto->connections[0]->chatChannels);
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

    protected function buildThreadRequest(string $channelId): AgentConnectionChatThreadRequestDto
    {
        $chatThreadRequestDto = new AgentConnectionChatThreadRequestDto();
        $chatThreadRequestDto->channelId = $channelId;
        $chatThreadRequestDto->threadId = '1732700000.123456';
        return $chatThreadRequestDto;
    }

    protected function buildOperationsService(string $chatLevel, string $boardDisplayName = 'Board'): RecordingChatAgentConnectionOperationsService
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::OWNER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $agentConnectionsService->conversationIdsReadByOthers = [self::SHARED_CONVERSATION_ID];
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_CHAT;
        $agentConnectionPermission->level = $chatLevel;
        $agentConnectionsService->permissions->add($agentConnectionPermission);
        foreach (['C-SALES' => 'Sales channel', 'C-SUPPORT' => 'Support', 'C-BOARD' => $boardDisplayName] as $channelId => $displayName) {
            $channelAddress = $this->buildChannelAddress($agentConnectionsService->addresses->count() + 1, $channelId, $displayName);
            $agentConnectionsService->addresses->add($channelAddress);
        }
        return new RecordingChatAgentConnectionOperationsService($agentConnectionsService);
    }

    protected function buildChannelAddress(int $id, string $channelId, string $displayName): AgentConnectionAddress
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->id = $id;
        $agentConnectionAddress->agentConnectionId = 77;
        $agentConnectionAddress->externalAddress = $channelId;
        $agentConnectionAddress->displayName = $displayName;
        return $agentConnectionAddress;
    }

    protected function buildChannelBoundaries(string ...$channelIds): AgentConnectionScopeBoundaries
    {
        $scopeBoundaries = new AgentConnectionScopeBoundaries();
        foreach ($channelIds as $channelId) {
            $channelBoundary = AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_CHANNEL, $channelId);
            $scopeBoundaries->add($channelBoundary);
        }
        return $scopeBoundaries;
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 77;
        $agentConnection->provider = 'FAKE';
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = 'Team chat';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }

    protected function buildCallProvenance(string $toolName, int $conversationId): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        $sourceUserMessage->message = 'Read the sales thread';
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: $conversationId, toolName: $toolName, conversation: AIConversation::newInstance());
        $callProvenance->agentSpaceId = self::AGENT_SPACE_ID;
        $callProvenance->conversationOwnerAccountId = self::OWNER_ACCOUNT_ID;
        return $callProvenance;
    }
}
