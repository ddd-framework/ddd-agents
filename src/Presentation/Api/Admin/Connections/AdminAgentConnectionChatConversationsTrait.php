<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationFilter;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummaries;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationMetrics;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatChannelConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationsGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use Throwable;

/**
 * The chat conversations of a connection: the list with filters and head numbers, the conversations of
 * one channel, one conversation with a marker per message and a trace per turn. Mounted beside
 * {@see AdminAgentConnectionsTrait} (its access checks): the rights are those of the connection's detail.
 *
 * Privacy: the text of a DIRECT conversation's messages is shown to its own person only; the space of a conversation
 * to those who may manage the connection.
 *
 * Before the DDL of 0.33 ({@see AgentConnectionChatSchemaService}) the lists answer empty with
 * `schemaMissingNote`, one conversation answers 404 `chat_schema_not_applied`: no conversation of the colleague mode
 * exists before its tables.
 */
trait AdminAgentConnectionChatConversationsTrait
{
    /** The chat conversations of a connection with filters (channel, scope, state, person, model, time range) and head numbers. */
    #[Get('/connections/{connectionId}/chatConversations', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversations')]
    public function listAgentConnectionChatConversations(AdminAgentConnectionChatConversationsGetRequestDto $requestDto): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $filter = new AgentConnectionChatConversationFilter();
        $filter->channelId = $requestDto->channelId;
        $filter->scope = $requestDto->scope;
        $filter->state = $requestDto->state;
        $filter->accountId = $requestDto->accountId;
        $filter->aiModelName = $requestDto->aiModelName;
        $filter->from = $this->parseChatConversationsTime($requestDto->from, 'from');
        $filter->to = $this->parseChatConversationsTime($requestDto->to, 'to');
        $filter->limit = $requestDto->limit;
        return $this->buildChatConversationsResponse($account, $agentConnection, $filter);
    }

    /** The chat conversations of one channel: its own conversation and its threads, newest first. */
    #[Get('/connections/{connectionId}/chatChannels/{channelId}/conversations', requirements: ['connectionId' => '\d+', 'channelId' => '[A-Za-z0-9]{1,64}'])]
    #[Summary('AgentConnection Chat Channel Conversations')]
    public function listAgentConnectionChatChannelConversations(AdminAgentConnectionChatChannelConversationsGetRequestDto $requestDto): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $filter = new AgentConnectionChatConversationFilter();
        $filter->channelId = $requestDto->channelId;
        $filter->limit = $requestDto->limit;
        return $this->buildChatConversationsResponse($account, $agentConnection, $filter);
    }

    /** One chat conversation: its messages with their markers and a trace per turn. */
    #[Get('/connections/{connectionId}/chatConversations/{conversationId}', requirements: ['connectionId' => '\d+', 'conversationId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversation Details')]
    public function getAgentConnectionChatConversation(AdminAgentConnectionChatConversationGetRequestDto $requestDto): AdminAgentConnectionChatConversationGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        if ($this->findChatConversationsSchemaMissingReason() !== null) {
            throw new NotFoundException('chat_schema_not_applied');
        }
        $agentConnectionChatConversationsService = $this->getChatConversationsServiceOfEndpoints();
        $agentConnectionThread = $agentConnectionChatConversationsService->findThreadOfConnection($agentConnection, $requestDto->conversationId);
        if (!$agentConnectionThread instanceof AgentConnectionThread) {
            throw new NotFoundException('conversation_not_found');
        }
        $responseDto = new AdminAgentConnectionChatConversationGetResponseDto();
        $responseDto->conversation = $agentConnectionChatConversationsService->buildSummaryOfThread($agentConnection, $agentConnectionThread);
        $responseDto->messages = $agentConnectionChatConversationsService->findMessagesOfThread($agentConnectionThread);
        $responseDto->turns = $agentConnectionChatConversationsService->buildTurnTraces($agentConnectionThread, $responseDto->messages);
        if (!$this->mayManageConnection($account, $agentConnection)) {
            $responseDto->conversation->agentSpaceId = null;
        }
        $isPersonal = $agentConnectionThread->getEffectiveScope() === AgentConnectionThread::SCOPE_DIRECT;
        if ($isPersonal && (int)$agentConnectionThread->openedByAccountId !== (int)$account->id) {
            foreach ($responseDto->messages->getElements() as $agentConnectionThreadMessage) {
                $agentConnectionThreadMessage->addPropertiesToHide('text', 'files', 'permalink');
            }
            foreach ($responseDto->turns->getElements() as $turnTrace) {
                $turnTrace->permalink = null;
            }
            $responseDto->conversation->title = null;
        }
        return $responseDto;
    }

    protected function buildChatConversationsResponse(Account $account, AgentConnection $agentConnection, AgentConnectionChatConversationFilter $filter): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $chatSchemaMissingReason = $this->findChatConversationsSchemaMissingReason();
        if ($chatSchemaMissingReason !== null) {
            $responseDto = new AdminAgentConnectionChatConversationsGetResponseDto();
            $responseDto->conversations = new AgentConnectionChatConversationSummaries();
            $responseDto->metrics = new AgentConnectionChatConversationMetrics();
            $responseDto->schemaMissingNote = 'The chat conversations need the database changes of this version: ' . $chatSchemaMissingReason;
            return $responseDto;
        }
        $agentConnectionChatConversationsService = $this->getChatConversationsServiceOfEndpoints();
        $summaries = $agentConnectionChatConversationsService->findConversations($agentConnection, $filter);
        if (!$this->mayManageConnection($account, $agentConnection)) {
            $this->hideChatConversationSpaces($summaries);
        }
        $this->hideTitlesOfOthersDirectConversations($account, $summaries);
        $responseDto = new AdminAgentConnectionChatConversationsGetResponseDto();
        $responseDto->conversations = $summaries;
        $responseDto->metrics = $agentConnectionChatConversationsService->buildMetrics($summaries, $agentConnection);
        return $responseDto;
    }

    protected function hideChatConversationSpaces(AgentConnectionChatConversationSummaries $summaries): void
    {
        foreach ($summaries->getElements() as $summary) {
            $summary->agentSpaceId = null;
        }
    }

    /** The text of a DIRECT conversation is its own person's only: its title too */
    protected function hideTitlesOfOthersDirectConversations(Account $account, AgentConnectionChatConversationSummaries $summaries): void
    {
        foreach ($summaries->getElements() as $summary) {
            if ($summary->scope === AgentConnectionThread::SCOPE_DIRECT && (int)$summary->accountId !== (int)$account->id) {
                $summary->title = null;
            }
        }
    }

    /** @throws BadRequestException a time that does not parse */
    protected function parseChatConversationsTime(?string $time, string $parameterName): ?DateTime
    {
        if ($time === null || trim($time) === '') {
            return null;
        }
        try {
            return new DateTime(trim($time));
        } catch (Throwable $parseFailure) {
            throw new BadRequestException(sprintf('%s is no time (ISO 8601).', $parameterName), previous: $parseFailure);
        }
    }

    /** Null when the database holds the chat conversations' schema; else what is missing */
    protected function findChatConversationsSchemaMissingReason(): ?string
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService->findChatSchemaMissingReason();
    }

    protected function getChatConversationsServiceOfEndpoints(): AgentConnectionChatConversationsService
    {
        /** @var AgentConnectionChatConversationsService $agentConnectionChatConversationsService */
        $agentConnectionChatConversationsService = DDDService::instance()->getService(AgentConnectionChatConversationsService::class);
        return $agentConnectionChatConversationsService;
    }
}
